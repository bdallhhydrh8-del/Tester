<?php

namespace App\Services\Results;

use Illuminate\Support\Arr;

class ResultsService
{
    public function __construct(
        private ResultsDataSource $data,
        private StatsCalculator $stats,
        private DashboardBuilder $dashboards,
    ) {}

    /** Throws 404 for an unknown project. Every public method starts here. */
    public function header(int $project): array
    {
        return $this->data->projectHeader($project) ?? abort(404);
    }

    /** FR-R2, FR-R7, FR-R9, FR-R13: one row per card. */
    public function taskStats(int $project, array $filters = []): array
    {
        $this->header($project);
        $cap = $this->data->idleCapSeconds();
        $byCard = collect($this->data->answers($project, $filters))->groupBy('card_id');

        return collect($this->data->cards($project))->map(function ($card) use ($byCard, $cap) {
            $rows = $byCard->get($card['card_id'], collect());

            if ($card['removed'] && $rows->isEmpty()) {
                return null; // a removed card nobody answered is hidden (FR-P10)
            }

            return $card
                + ['reached' => $rows->pluck('tester_number')->unique()->count()]
                + $this->stats->taskStats($rows->where('submitted', true)->values()->all(), $cap);
        })->filter()->values()->all();
    }

    /** FR-R1, FR-R12. Whitelisted fields only, so a name or phone can never leak into this list. */
    public function testers(int $project, array $filters = []): array
    {
        $this->header($project);
        $tasks = collect($this->data->cards($project))->where('removed', false)->count();

        return collect($this->accessesWithTotals($project, $filters))->map(fn ($a) => Arr::only($a, [
            'access_id',
            'tester_number',
            'attempt',
            'link_name',
            'status',
            'device_type',
            'browser',
            'os',
            'started_at',
            'finished_at',
            'total_seconds',
        ]) + [
            'answered_count' => $a['answered_count'],
            'tasks_total' => $tasks,
            'possibly_idle' => $a['has_idle'],
        ])->values()->all();
    }

    public function testerDetail(int $project, int $number, ?int $accessId = null): array
    {
        $this->header($project);
        $found = $this->data->testerAnswers($project, $number, $accessId) ?? abort(404);
        $cap = $this->data->idleCapSeconds();
        $a = $found['access'];

        return [
            'access_id' => $a['access_id'],
            'tester_number' => $a['tester_number'],
            'attempt' => $a['attempt'],
            'link_name' => $a['link_name'],
            'status' => $a['status'],
            'device_type' => $a['device_type'],
            'browser' => $a['browser'],
            'os' => $a['os'],
            'started_at' => $a['started_at'],
            'finished_at' => $a['finished_at'],
            'answers' => collect($found['answers'])->where('submitted', true)->sortBy('card_position')->values()
                ->map(fn ($r) => [
                    'position' => $r['card_position'],
                    'title' => $r['card_title'],
                    'instructions' => $r['instructions'],
                    'duration_seconds' => $r['duration_seconds'],
                    'idle' => $r['duration_seconds'] !== null && $r['duration_seconds'] > $cap,
                    'success' => $r['success'],
                    'ease' => $r['ease'],
                    'notes' => $r['notes'],
                    'custom_answers' => $this->customAnswerList($r['questions'], $r['custom_answers']),
                    'problem_reason' => $r['problem_reason'],
                    'problem_description' => $r['problem_description'],
                    'file_ids' => $r['file_ids'] ?? [],
                ])->all(),
        ];
    }

    /** FR-R3 */
    public function dashboard(int $project): array
    {
        $header = $this->header($project);

        return ['project' => $header]
            + $this->dashboards->build($this->accessesWithTotals($project), $this->taskStats($project));
    }

    /** FR-R11: each attempt's total time, with the average and the longest (idle attempts excluded from both). */
    public function times(int $project): array
    {
        $this->header($project);
        $rows = collect($this->accessesWithTotals($project))->where('total_seconds', '>', 0)->values();
        $longest = $rows->where('has_idle', false)->sortByDesc('total_seconds')->first();

        return [
            'testers' => $rows->map(fn ($a) => [
                'access_id' => $a['access_id'],
                'tester_number' => $a['tester_number'],
                'attempt' => $a['attempt'],
                'status' => $a['status'],
                'total_seconds' => $a['total_seconds'],
                'possibly_idle' => $a['has_idle'],
            ])->all(),
            'average_seconds' => $this->dashboards->averageTotalSeconds($rows->all()),
            'longest_seconds' => $longest['total_seconds'] ?? null,
            'longest_tester_number' => $longest['tester_number'] ?? null,
        ];
    }

    /**
     * FR-R4: notes and problem descriptions in one list. The id is the response id the front end
     * sends back as selected_ids. An empty $ids list means everything.
     */
    public function notes(int $project, array $ids = []): array
    {
        $this->header($project);

        return collect($this->data->answers($project))
            ->where('submitted', true)
            ->when($ids, fn ($c) => $c->whereIn('id', $ids))
            ->map(function ($a) {
                $note = trim((string) ($a['notes'] ?? ''));
                $problem = trim((string) ($a['problem_description'] ?? ''));
                $text = $note !== '' ? $note : $problem;

                return $text === '' ? null : [
                    'id' => $a['id'],
                    'tester_number' => $a['tester_number'],
                    'attempt' => $a['attempt'],
                    'card_position' => $a['card_position'],
                    'card_title' => $a['card_title'],
                    'kind' => $note !== '' ? 'note' : 'problem',
                    'problem_reason' => $a['problem_reason'],
                    'notes' => $text,
                ];
            })->filter()->values()->all();
    }

    /** Rows shaped for ExportRowBuilder. An empty $ids list means the whole project. */
    public function exportAnswers(int $project, array $ids = []): array
    {
        $this->header($project);

        return collect($this->data->answers($project))
            ->where('submitted', true)
            ->when($ids, fn ($c) => $c->whereIn('id', $ids))
            ->map(fn ($a) => Arr::only($a, [
                'tester_number',
                'attempt',
                'link_name',
                'card_position',
                'card_title',
                'duration_seconds',
                'success',
                'ease',
                'problem_reason',
                'problem_description',
                'notes',
                'custom_answers',
                'questions',
            ]))->values()->all();
    }

    public function exportIssues(int $project): array
    {
        $this->header($project);

        return $this->data->issues($project);
    }

    /** FR-R8 */
    public function overview(): array
    {
        $c = $this->data->overviewCounts();

        return [
            'live_projects' => $c['live'],
            'registered_testers' => $this->data->testerCount(),
            'disabled_projects' => $c['disabled'],
            'done_projects' => $c['done'],
            'projects_by_type' => [['type' => 'website', 'count' => $c['website']], ['type' => 'app', 'count' => $c['app']]],
            'recent_projects' => $this->data->recentProjects(5),
        ];
    }

    private function accessesWithTotals(int $project, array $filters = []): array
    {
        $totals = $this->attemptTotals($this->data->answers($project, $filters));

        return collect($this->data->accesses($project, $filters))->map(fn ($a) => $a + [
            'total_seconds' => $totals[$a['access_id']]['seconds'] ?? 0,
            'has_idle' => $totals[$a['access_id']]['idle'] ?? false,
            'answered_count' => $totals[$a['access_id']]['answered'] ?? 0,
        ])->all();
    }

    private function attemptTotals(array $answers): array
    {
        $cap = $this->data->idleCapSeconds();

        return collect($answers)->where('submitted', true)->groupBy('access_id')->map(fn ($rows) => [
            'answered' => $rows->count(),
            'seconds' => (int) $rows->sum('duration_seconds'),
            'idle' => $rows->contains(fn ($r) => ($r['duration_seconds'] ?? 0) > $cap),
        ])->all();
    }

    private function customAnswerList(array $questions, array $answers): array
    {
        $byId = collect($questions)->keyBy(fn ($q) => (string) ($q['id'] ?? ''));

        return collect($answers)->map(fn ($answer, $id) => [
            'id' => (string) $id,
            'label' => $byId->get((string) $id)['label'] ?? (string) $id,
            'type' => $byId->get((string) $id)['type'] ?? null,
            'answer' => $answer,
        ])->values()->all();
    }
}
