<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\Card;
use App\Models\Invitation;
use App\Models\Issue;
use App\Models\Project;
use App\Models\ProjectAccess;
use App\Models\StoredFile;
use App\Models\TaskResponse;
use App\Models\User;
use Illuminate\Support\Str;

trait BuildsProjectData
{
    private static int $testerCounter = 0;

    protected function admin(): User
    {
        return User::create([
            'role' => Role::Admin, 'status' => 'active', 'name' => 'Admin',
            'username' => 'admin-'.Str::random(8), 'password' => 'secret-pass',
        ]);
    }

    protected function tester(?int $number = null): User
    {
        $number ??= 1000 + ++self::$testerCounter;

        return User::create([
            'role' => Role::Tester, 'status' => 'active', 'name' => "Private Name $number",
            'phone' => '+1555'.str_pad((string) $number, 7, '0', STR_PAD_LEFT), 'tester_number' => $number,
        ]);
    }

    private static int $projectCounter = 0;

    protected function project(array $o = []): Project
    {
        return Project::create($o + [
            'name' => 'Shop app '.++self::$projectCounter, 'type' => 'website', 'link' => 'https://example.com',
            'note' => 'note', 'status' => 'live', 'created_by' => $this->admin()->id,
        ]);
    }

    protected function card(Project $project, int $position, array $o = []): Card
    {
        return Card::create($o + [
            'project_id' => $project->id, 'position' => $position, 'title' => "Task $position",
            'instructions' => "Step one\nStep two", 'ask_ease' => true, 'ask_notes' => true,
            'ask_file' => false, 'required' => true,
        ]);
    }

    protected function invitation(string $name = 'Link A'): Invitation
    {
        return Invitation::create(['name' => $name, 'token' => Str::random(40), 'created_by' => $this->admin()->id]);
    }

    protected function access(User $tester, Project $project, Invitation $link, string $status = 'in_progress', array $o = []): ProjectAccess
    {
        return ProjectAccess::create($o + [
            'tester_id' => $tester->id, 'project_id' => $project->id, 'invitation_id' => $link->id,
            'status' => $status, 'started_at' => now()->subHour(), 'last_opened_at' => now(),
            'browser' => 'Chrome', 'os' => 'Android', 'device_type' => 'phone',
        ]);
    }

    /** A submitted, successful response with its card snapshot. Override any column through $o. */
    protected function response(ProjectAccess $access, Card $card, array $o = []): TaskResponse
    {
        return TaskResponse::create($o + [
            'project_access_id' => $access->id, 'card_id' => $card->id, 'card_snapshot' => $card->toSnapshot(),
            'task_started_at' => now()->subMinutes(2), 'task_ended_at' => now()->subMinute(),
            'duration_seconds' => 60, 'success' => true, 'ease' => 4, 'notes' => null, 'submitted_at' => now(),
        ]);
    }

    protected function file(User $uploader, ?object $owner = null): StoredFile
    {
        return StoredFile::create([
            'uploaded_by' => $uploader->id, 'path' => 'images/'.Str::random(10).'.png',
            'mime' => 'image/png', 'size' => 1,
        ] + ($owner ? ['fileable_type' => $owner->getMorphClass(), 'fileable_id' => $owner->getKey()] : []));
    }

    protected function issue(ProjectAccess $access, Card $card, array $o = []): Issue
    {
        return Issue::create($o + [
            'project_id' => $access->project_id, 'card_id' => $card->id, 'tester_id' => $access->tester_id,
            'project_access_id' => $access->id, 'status' => 'open', 'reason' => 'slow_connection',
        ]);
    }

    /**
     * One project, 3 cards, 3 testers, 4 attempts:
     *  a1  tester 1, Link A, finished (card 3 has a scale question answered "4")
     *  a1b tester 1, Link B, in progress (attempt 2)
     *  a2  tester 2, ended early: card 2 failed ("other", with a file on the issue)
     *  a3  tester 3, in progress, one idle answer (4000 s)
     */
    protected function resultsScenario(): array
    {
        $project = $this->project();
        $c1 = $this->card($project, 1);
        $c2 = $this->card($project, 2);
        $c3 = $this->card($project, 3, ['custom_questions' => [[
            'id' => 'q1', 'type' => 'radio', 'display' => 'scale', 'label' => 'How clear?',
            'options' => ['1', '2', '3', '4', '5'], 'scale_labels' => ['bad', 'good'], 'required' => true,
        ]]]);
        [$linkA, $linkB] = [$this->invitation('Link A'), $this->invitation('Link B')];
        [$t1, $t2, $t3] = [$this->tester(1), $this->tester(2), $this->tester(3)];

        $a1 = $this->access($t1, $project, $linkA, 'finished', ['finished_at' => now()]);
        $this->response($a1, $c1, ['ease' => 5, 'notes' => 'ممتاز']);
        $this->response($a1, $c2, ['ease' => 4]);
        $this->response($a1, $c3, ['ease' => 3, 'custom_answers' => ['q1' => '4']]);

        $a1b = $this->access($t1, $project, $linkB);
        $this->response($a1b, $c1, ['duration_seconds' => 120, 'ease' => 3]);

        $a2 = $this->access($t2, $project, $linkA, 'ended_early', ['device_type' => 'desktop']);
        $this->response($a2, $c1, ['duration_seconds' => 30, 'ease' => 4]);
        $this->response($a2, $c2, ['duration_seconds' => 90, 'success' => false, 'ease' => null]);
        $issue = $this->issue($a2, $c2, ['reason' => 'other', 'description' => 'الزر لا يعمل']);
        $file = $this->file($t2, $issue);

        $a3 = $this->access($t3, $project, $linkA);
        $this->response($a3, $c1, ['duration_seconds' => 4000, 'ease' => 2, 'notes' => 'slow']);

        return compact('project', 'c1', 'c2', 'c3', 'a1', 'a1b', 'a2', 'a3', 't1', 't2', 't3', 'issue', 'file');
    }
}
