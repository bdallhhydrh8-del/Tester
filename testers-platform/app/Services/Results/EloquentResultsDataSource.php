<?php

namespace App\Services\Results;

use App\Models\Card;
use App\Models\Issue;
use App\Models\Project;
use App\Models\ProjectAccess;
use App\Models\StoredFile;
use App\Models\TaskResponse;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentResultsDataSource implements ResultsDataSource
{
    public function projectHeader(int $project): ?array
    {
        $p = Project::find($project);

        return $p ? ['id' => $p->id, 'name' => $p->name, 'type' => $p->type->value, 'status' => $p->status->value] : null;
    }

    public function cards(int $project): array
    {
        return Card::withTrashed()->where('project_id', $project)->orderBy('position')->orderBy('id')->get()
            ->map(fn (Card $c) => [
                'card_id' => $c->id, 'position' => $c->position, 'title' => $c->title,
                'instructions' => $c->instructions, 'removed' => $c->trashed(),
            ])->all();
    }

    public function accesses(int $project, array $filters = []): array
    {
        return $this->accessRows($project)
            ->when(isset($filters['device_type']), fn ($c) => $c->where('device_type', $filters['device_type']))
            ->when(isset($filters['tester_status']), fn ($c) => $c->where('status', $filters['tester_status']))
            ->when(isset($filters['invitation_id']), fn ($c) => $c->where('invitation_id', (int) $filters['invitation_id']))
            ->values()->all();
    }

    public function answers(int $project, array $filters = []): array
    {
        return $this->answerRows($project, $this->accesses($project, $filters));
    }

    public function testerAnswers(int $project, int $number, ?int $accessId = null): ?array
    {
        $mine = $this->accessRows($project)->where('tester_number', $number);
        $access = $accessId ? $mine->firstWhere('access_id', $accessId) : $mine->sortByDesc('attempt')->first();

        if (! $access) {
            return null;
        }

        $rows = collect($this->answerRows($project, [$access]));
        $files = $this->fileIds($rows);

        return [
            'access' => $access,
            'answers' => $rows->map(fn ($r) => $r + ['file_ids' => $files[$r['id']] ?? []])->all(),
        ];
    }

    public function issues(int $project): array
    {
        $accesses = $this->accessRows($project)->keyBy('access_id');

        return Issue::query()->where('project_id', $project)->with('card')->orderBy('id')->get()
            ->map(fn (Issue $i) => [
                'id' => $i->id,
                'tester_number' => $accesses->get($i->project_access_id)['tester_number'] ?? null,
                'attempt' => $accesses->get($i->project_access_id)['attempt'] ?? null,
                'card_position' => $i->card?->position,
                'card_title' => $i->card?->title,
                'reason' => $i->reason,
                'description' => $i->description,
                'status' => $i->status,
                'merged_into_id' => $i->merged_into_id,
                'created_at' => $i->created_at?->toIso8601ZuluString(),
            ])->all();
    }

    public function overviewCounts(): array
    {
        $status = Project::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $type = Project::query()->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type');

        return [
            'live' => (int) ($status['live'] ?? 0), 'disabled' => (int) ($status['disabled'] ?? 0), 'done' => (int) ($status['done'] ?? 0),
            'website' => (int) ($type['website'] ?? 0), 'app' => (int) ($type['app'] ?? 0),
        ];
    }

    public function testerCount(): int
    {
        return User::where('role', 'tester')->count();
    }

    public function recentProjects(int $limit): array
    {
        $projects = Project::query()->orderByDesc('id')->limit($limit)->get();
        $testers = DB::table('project_accesses')->whereIn('project_id', $projects->pluck('id'))
            ->selectRaw('project_id, count(distinct tester_id) as n')->groupBy('project_id')->pluck('n', 'project_id');

        return $projects->map(fn (Project $p) => [
            'id' => $p->id, 'name' => $p->name, 'type' => $p->type->value, 'status' => $p->status->value,
            'testers' => (int) ($testers[$p->id] ?? 0),
        ])->all();
    }

    public function idleCapSeconds(): int
    {
        return max(1, (int) config('tester.idle_cap_minutes', 30)) * 60;
    }

    /** All attempts of a project with attempt numbers (per tester, in grant order). Never selects name or phone. */
    private function accessRows(int $project): Collection
    {
        $attempts = [];

        return ProjectAccess::query()
            ->where('project_id', $project)
            ->with(['invitation:id,name', 'tester' => fn ($q) => $q->withTrashed()->select('id', 'tester_number')])
            ->orderBy('id')->get()
            ->map(function (ProjectAccess $a) use (&$attempts) {
                $attempts[$a->tester_id] = ($attempts[$a->tester_id] ?? 0) + 1;

                return [
                    'access_id' => $a->id,
                    'tester_number' => $a->tester?->tester_number,
                    'attempt' => $attempts[$a->tester_id],
                    'link_name' => $a->invitation?->name,
                    'invitation_id' => $a->invitation_id,
                    'status' => $a->status,
                    'device_type' => $a->device_type,
                    'browser' => $a->browser,
                    'os' => $a->os,
                    'started_at' => $a->started_at?->toIso8601ZuluString(),
                    'finished_at' => $a->finished_at?->toIso8601ZuluString(),
                ];
            });
    }

    private function answerRows(int $project, array $accesses): array
    {
        $byAccess = collect($accesses)->keyBy('access_id');

        if ($byAccess->isEmpty()) {
            return [];
        }

        $cards = collect($this->cards($project))->keyBy('card_id');
        $issues = Issue::query()->whereIn('project_access_id', $byAccess->keys())->get()
            ->keyBy(fn (Issue $i) => $i->project_access_id.'-'.$i->card_id);

        return TaskResponse::query()->whereIn('project_access_id', $byAccess->keys())->orderBy('id')->get()
            ->map(function (TaskResponse $r) use ($byAccess, $cards, $issues) {
                $a = $byAccess->get($r->project_access_id);
                $snap = $r->card_snapshot ?? [];          // FR-P11: the card as the tester saw it
                $card = $cards->get($r->card_id) ?? [];
                $issue = $issues->get($r->project_access_id.'-'.$r->card_id);

                return [
                    'id' => $r->id,
                    'access_id' => $r->project_access_id,
                    'tester_number' => $a['tester_number'],
                    'attempt' => $a['attempt'],
                    'link_name' => $a['link_name'],
                    'card_id' => $r->card_id,
                    'card_position' => (int) ($snap['position'] ?? $card['position'] ?? 0),
                    'card_title' => $snap['title'] ?? $card['title'] ?? null,
                    'instructions' => (string) ($snap['instructions'] ?? $card['instructions'] ?? ''),
                    'questions' => $snap['custom_questions'] ?? [],
                    'submitted' => $r->isSubmitted(),
                    'duration_seconds' => $r->duration_seconds,
                    'success' => $r->success,
                    'ease' => $r->ease,
                    'notes' => $r->notes,
                    'custom_answers' => $r->custom_answers ?? [],
                    'problem_reason' => $issue?->reason,
                    'problem_description' => $issue?->description,
                    'issue_id' => $issue?->id,
                ];
            })->all();
    }

    /** response row id => file ids (the response's own files plus its issue's files) */
    private function fileIds(Collection $rows): array
    {
        $responseType = (new TaskResponse)->getMorphClass();
        $issueType = (new Issue)->getMorphClass();
        $issueToRow = $rows->filter(fn ($r) => $r['issue_id'])->mapWithKeys(fn ($r) => [$r['issue_id'] => $r['id']]);

        $files = StoredFile::query()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('fileable_type', $responseType)->whereIn('fileable_id', $rows->pluck('id')))
                ->orWhere(fn ($q) => $q->where('fileable_type', $issueType)->whereIn('fileable_id', $issueToRow->keys())))
            ->orderBy('id')->get(['id', 'fileable_type', 'fileable_id']);

        $byRow = [];
        foreach ($files as $f) {
            $rowId = $f->fileable_type === $responseType ? $f->fileable_id : $issueToRow->get($f->fileable_id);
            if ($rowId !== null) {
                $byRow[$rowId][] = $f->id;
            }
        }

        return $byRow;
    }
}
