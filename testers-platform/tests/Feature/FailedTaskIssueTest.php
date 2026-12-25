<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\Issue;
use App\Models\Project;
use App\Models\ProjectAccess;
use App\Models\TaskResponse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class FailedTaskIssueTest extends TestCase
{
    use BuildsProjectData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake(); // the finish event schedules an AI summary
    }

    /** @return array{0:User,1:Project,2:Card,3:ProjectAccess,4:string} */
    private function failedTask(): array
    {
        $tester = $this->tester();
        $project = $this->project();
        $card = $this->card($project, 1);
        $this->card($project, 2);
        $access = $this->access($tester, $project, $this->invitation());
        $base = "/api/tester/projects/{$project->id}/cards/{$card->id}";

        $this->actingAs($tester, 'sanctum');
        $this->postJson("$base/starttask")->assertOk();
        $this->postJson("$base/answer", ['success' => false])->assertOk();

        return [$tester, $project, $card, $access, $base];
    }

    public function test_problem_page_creates_the_issue_and_attaches_the_files(): void
    {
        [$tester, $project, $card, $access, $base] = $this->failedTask();
        $file = $this->file($tester);

        $this->postJson("$base/problem", [
            'reason' => 'other', 'description' => 'الزر لا يعمل', 'file_ids' => [$file->id], 'action' => 'continue',
        ])->assertOk();

        $issue = Issue::sole();
        $this->assertSame($project->id, $issue->project_id);
        $this->assertSame($card->id, $issue->card_id);
        $this->assertSame($tester->id, $issue->tester_id);
        $this->assertSame($access->id, $issue->project_access_id);
        $this->assertSame('open', $issue->status);
        $this->assertSame('other', $issue->reason);
        $this->assertSame('الزر لا يعمل', $issue->description);

        $file->refresh();
        $this->assertSame('issue', $file->fileable_type);
        $this->assertEquals($issue->id, $file->fileable_id);
        $this->assertNotNull(TaskResponse::where('card_id', $card->id)->value('submitted_at'));
    }

    public function test_end_test_still_creates_the_issue_and_ends_the_attempt(): void
    {
        [, , , $access, $base] = $this->failedTask();

        $this->postJson("$base/problem", ['reason' => 'slow_connection', 'action' => 'end'])->assertOk();

        $this->assertSame(1, Issue::count());
        $this->assertSame(ProjectAccess::ENDED_EARLY, $access->fresh()->status);
    }

    public function test_a_bad_file_id_rolls_everything_back(): void
    {
        [, , $card, $access, $base] = $this->failedTask();

        $this->postJson("$base/problem", ['reason' => 'slow_connection', 'file_ids' => [999999], 'action' => 'continue'])
            ->assertStatus(422);

        $this->assertSame(0, Issue::count());
        $this->assertNull(TaskResponse::where('card_id', $card->id)->value('submitted_at'));
        $this->assertSame(ProjectAccess::IN_PROGRESS, $access->fresh()->status);
    }

    public function test_another_testers_file_is_refused(): void
    {
        [, , , , $base] = $this->failedTask();
        $theirs = $this->file($this->tester());

        $this->postJson("$base/problem", ['reason' => 'slow_connection', 'file_ids' => [$theirs->id], 'action' => 'continue'])
            ->assertStatus(422);

        $this->assertSame(0, Issue::count());
        $this->assertNull($theirs->fresh()->fileable_id);
    }
}
