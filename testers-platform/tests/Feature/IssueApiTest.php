<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\Project;
use App\Models\ProjectAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class IssueApiTest extends TestCase
{
    use RefreshDatabase, BuildsProjectData;

    private User $tester;
    private Project $project;
    private ProjectAccess $access;
    private Card $c1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tester = $this->tester();
        $this->project = $this->project();
        $this->c1 = $this->card($this->project, 1);
        $this->access = $this->access($this->tester, $this->project, $this->invitation());
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin(), 'sanctum');
    }

    /** /api/projects/{project}/issues/{issue}[/suffix] */
    private function issueUrl($issue, string $suffix = ''): string
    {
        return "/api/projects/{$this->project->id}/issues/{$issue->id}".$suffix;
    }

    public function test_only_admins_reach_the_issues_api(): void
    {
        $this->getJson('/api/issues')->assertUnauthorized();
        $this->actingAs($this->tester, 'sanctum')->getJson('/api/issues')->assertForbidden();
    }

    public function test_list_filters_and_never_shows_name_or_phone(): void
    {
        $c2 = $this->card($this->project, 2);
        $this->issue($this->access, $this->c1, ['reason' => 'slow_connection']);
        $fixed = $this->issue($this->access, $c2, ['reason' => 'other', 'description' => 'x', 'status' => 'fixed']);

        $this->asAdmin();
        $all = $this->getJson('/api/issues')->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertStringNotContainsString($this->tester->phone, $all->getContent());
        $this->assertStringNotContainsString($this->tester->name, $all->getContent());
        $all->assertJsonPath('data.0.tester', 'Tester #'.$this->tester->tester_number);

        $this->getJson('/api/issues?status=fixed')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $fixed->id);
        $this->getJson('/api/issues?reason=slow_connection')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/issues?card_id='.$c2->id)->assertJsonPath('meta.total', 1);
        $this->getJson('/api/issues?project_id=999')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/issues?status=banana')->assertUnprocessable();
    }

    public function test_show_returns_file_ids_and_the_internal_note(): void
    {
        $issue = $this->issue($this->access, $this->c1, ['internal_note' => 'call back']);
        $file = $this->file($this->tester, $issue);

        $res = $this->asAdmin()->getJson($this->issueUrl($issue))->assertOk()
            ->assertJsonPath('data.file_ids', [$file->id])
            ->assertJsonPath('data.internal_note', 'call back');

        $this->assertStringNotContainsString($this->tester->phone, $res->getContent());
    }

    public function test_status_and_note_can_be_updated(): void
    {
        $issue = $this->issue($this->access, $this->c1);
        $this->asAdmin();

        $this->patchJson($this->issueUrl($issue, '/status'), ['status' => 'in_progress'])->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->patchJson($this->issueUrl($issue, '/status'), ['status' => 'nope'])->assertUnprocessable();
        $this->putJson($this->issueUrl($issue, '/note'), ['internal_note' => 'fix in v2'])->assertOk()->assertJsonPath('data.internal_note', 'fix in v2');
    }

    public function test_merge_marks_duplicates_and_refuses_bad_merges(): void
    {
        $keep = $this->issue($this->access, $this->c1);
        $dup = $this->issue($this->access, $this->card($this->project, 2));
        $third = $this->issue($this->access, $this->card($this->project, 3));
        $other = $this->project();
        $foreign = $this->issue(
            $this->access($this->tester, $other, $this->invitation('B')),
            $this->card($other, 1),
        );
        $this->asAdmin();

        $this->postJson($this->issueUrl($keep, '/merge'), ['duplicate_ids' => [$dup->id]])
            ->assertOk()->assertJsonPath('data.duplicate_ids', [$dup->id]);
        $this->assertEquals($keep->id, $dup->fresh()->merged_into_id);

        $this->postJson($this->issueUrl($keep, '/merge'), ['duplicate_ids' => [$keep->id]])->assertUnprocessable();       // itself
        $this->postJson($this->issueUrl($keep, '/merge'), ['duplicate_ids' => [$foreign->id]])->assertUnprocessable();    // other project
        $this->postJson($this->issueUrl($third, '/merge'), ['duplicate_ids' => [$keep->id]])->assertUnprocessable();      // keep already has duplicates
        $this->postJson($this->issueUrl($dup, '/merge'), ['duplicate_ids' => [$third->id]])->assertUnprocessable();       // target is a duplicate
    }
}