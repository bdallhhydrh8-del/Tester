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
            ->assertJsonPath('data.testers.1.tester', 'Tester #' . $second->tester->tester_number);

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

    public function test_index_lists_only_primary_issues_with_duplicates_count(): void
    {
        $parent = $this->report();
        $child1 = $this->report();
        $child2 = $this->report();
        $other  = $this->report('unclear_interface');   // مجموعة مختلفة

        $res = $this->asAdmin()
            ->getJson('/api/issues')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);          // أساسيان فقط: parent + other

        $ids = collect($res->json('data'))->pluck('id')->all();

        $this->assertContains($parent->id, $ids);
        $this->assertContains($other->id, $ids);
        $this->assertNotContains($child1->id, $ids);    // التابع لا يظهر
        $this->assertNotContains($child2->id, $ids);

        // عدّاد التكرار على الأساسي = 2 (child1 + child2)
        $parentRow = collect($res->json('data'))->firstWhere('id', $parent->id);
        $this->assertSame(2, $parentRow['duplicates_count']);

        // الأساسي الآخر بلا تابعين = 0
        $otherRow = collect($res->json('data'))->firstWhere('id', $other->id);
        $this->assertSame(0, $otherRow['duplicates_count']);
    }

    public function test_show_on_a_linked_issue_returns_the_parent_view(): void
    {
        $parent = $this->report();
        $child  = $this->report();

        $this->asAdmin()
            ->getJson("/api/projects/{$this->project->id}/issues/{$child->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $parent->id)         // يرجع الأب وليس الابن
            ->assertJsonPath('data.reporters_count', 2);     // كل المختبرين
    }

    public function test_note_saved_on_a_linked_issue_lands_on_the_parent(): void
    {
        $parent = $this->report();
        $child  = $this->report();

        $this->asAdmin()
            ->putJson(
                "/api/projects/{$this->project->id}/issues/{$child->id}/note",
                ['internal_note' => 'group note']
            )
            ->assertOk()
            ->assertJsonPath('data.id', $parent->id)
            ->assertJsonPath('data.internal_note', 'group note');

        // الملاحظة على الأب فقط
        $this->assertSame('group note', $parent->fresh()->internal_note);
        $this->assertNull($child->fresh()->internal_note);
    }
}
