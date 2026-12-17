<?php

namespace Tests\Feature;

use App\Contracts\FailedTaskIssueCreator;
use App\Models\Card;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class IssueGroupingTest extends TestCase
{
    use RefreshDatabase, BuildsProjectData;

    private Project $project;
    private Card $card;
    private $link;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->card = $this->card($this->project, 1);
        $this->link = $this->invitation();
    }

    private function report(string $reason = 'slow_connection', ?string $description = null): Issue
    {
        $access = $this->access($this->tester(), $this->project, $this->link);

        return app(FailedTaskIssueCreator::class)
            ->createFromFailedTask($access, $this->card, $reason, $description, []);
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin(), 'sanctum');
    }

    public function test_identical_reports_are_linked_to_the_first_one(): void
    {
        $first = $this->report();
        $second = $this->report();
        $third = $this->report();

        $this->assertNull($first->merged_into_id);
        $this->assertSame($first->id, $second->merged_into_id);
        $this->assertSame($first->id, $third->merged_into_id);
        $this->assertSame(3, Issue::count());
    }

    public function test_other_reason_groups_only_on_the_same_description(): void
    {
        $first = $this->report('other', 'الزر لا يستجيب');
        $same = $this->report('other', '  الزر   لا يستجيب ');
        $different = $this->report('other', 'الصفحة تتجمد');

        $this->assertSame($first->id, $same->merged_into_id);
        $this->assertNull($different->merged_into_id);
    }

    public function test_a_fixed_issue_is_not_a_parent(): void
    {
        $this->report()->update(['status' => Issue::FIXED]);

        $again = $this->report();

        $this->assertNull($again->merged_into_id);
        $this->assertSame(Issue::OPEN, $again->status);
    }

    public function test_details_list_every_tester_without_names_or_phones(): void
    {
        $first = $this->report();
        $second = $this->report();

        $res = $this->asAdmin()
            ->getJson("/api/projects/{$this->project->id}/issues/{$first->id}")
            ->assertOk()
            ->assertJsonPath('data.reporters_count', 2)
            ->assertJsonCount(2, 'data.testers')
            ->assertJsonPath('data.testers.1.tester', 'Tester #'.$second->tester->tester_number);

        foreach ([$first, $second] as $issue) {
            $this->assertStringNotContainsString($issue->tester->phone, $res->getContent());
            $this->assertStringNotContainsString($issue->tester->name, $res->getContent());
        }
    }

    public function test_group_status_updates_the_parent_and_every_linked_issue(): void
    {
        $parent = $this->report();
        $a = $this->report();
        $b = $this->report();
        $other = $this->report('unclear_interface');          // a different group
        $this->asAdmin();

        $this->patchJson("/api/projects/{$this->project->id}/issues/{$parent->id}/group-status", ['status' => 'fixed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'fixed')
            ->assertJsonPath('data.group_size', 3);

        foreach ([$parent, $a, $b] as $issue) {
            $this->assertSame('fixed', $issue->fresh()->status);
        }
        $this->assertSame('open', $other->fresh()->status);   // untouched

        $this->patchJson("/api/projects/{$this->project->id}/issues/{$a->id}/group-status", ['status' => 'closed'])
            ->assertOk();                                      // from a linked issue: whole group
        $this->assertSame('closed', $parent->fresh()->status);

        $this->patchJson("/api/projects/{$this->project->id}/issues/{$parent->id}/group-status", ['status' => 'banana'])
            ->assertUnprocessable();
    }
}