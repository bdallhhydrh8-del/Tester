<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class TesterProjectTest extends TestCase
{
    use BuildsProjectData, RefreshDatabase;

    public function test_registered_tester_can_sign_in_directly_and_sign_out(): void
    {
        $tester = $this->tester();
        $tester->update(['phone' => '+967777123456']);
        $this->withHeaders(['Origin' => 'http://localhost:3000']);
        $this->postJson('/api/tester/login', ['phone' => '777123456'])->assertOk()
            ->assertJsonPath('data.tester_number', $tester->tester_number);
        $this->assertAuthenticatedAs($tester, 'web');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.id', $tester->id);
        $this->postJson('/api/logout')->assertOk();
        $this->assertGuest('web');
    }

    public function test_home_lists_only_live_assignments_and_resumes_the_current_attempt(): void
    {
        $tester = $this->tester();
        $this->actingAs($tester, 'sanctum');
        $link = $this->invitation();
        $project = $this->project();
        $this->card($project, 1);
        $access = $this->access($tester, $project, $link, 'not_started', ['started_at' => null]);
        foreach (['done', 'disabled'] as $status) {
            $hidden = $this->project(['status' => $status]);
            $this->access($tester, $hidden, $link, 'not_started', ['started_at' => null]);
            $this->getJson("/api/tester/projects/{$hidden->id}")->assertNotFound();
        }

        $url = "/api/tester/projects/{$project->id}";
        $this->getJson('/api/tester/home')->assertOk()->assertJsonCount(1, 'data.projects')
            ->assertJsonPath('data.projects.0.id', $project->id)->assertJsonPath('data.resume_project_id', null);
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'not_started');
        $this->postJson("$url/start")->assertOk()->assertJsonPath('data.current.step', 'ready');
        $started = $access->fresh()->started_at;
        $this->assertNotNull($started);
        $this->travel(2)->minutes();
        $this->postJson("$url/start")->assertOk();
        $this->assertEquals($started, $access->fresh()->started_at);
        $this->getJson('/api/tester/home')->assertOk()->assertJsonCount(0, 'data.projects')
            ->assertJsonPath('data.resume_project_id', $project->id);
    }

    public function test_another_live_project_must_wait_until_the_current_attempt_ends(): void
    {
        $tester = $this->tester();
        $link = $this->invitation();
        $active = $this->project();
        $next = $this->project();
        $this->card($active, 1);
        $this->card($next, 1);
        $this->access($tester, $active, $link);
        $waiting = $this->access($tester, $next, $link, 'not_started', ['started_at' => null]);
        $this->actingAs($tester, 'sanctum')->postJson("/api/tester/projects/{$next->id}/start")
            ->assertConflict()->assertJsonPath('code', 'another_project_in_progress');
        $this->assertSame('not_started', $waiting->fresh()->status);
        $this->assertNull($waiting->fresh()->started_at);
    }
}
