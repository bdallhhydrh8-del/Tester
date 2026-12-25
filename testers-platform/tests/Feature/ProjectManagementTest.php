<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class ProjectManagementTest extends TestCase
{
    use BuildsProjectData, RefreshDatabase;

    public function test_admin_can_create_view_and_edit_a_live_project(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'sanctum');
        $fields = ['name' => 'Demo shop', 'type' => 'website', 'link' => 'https://example.com'];
        $id = $this->postJson('/api/projects', $fields)->assertCreated()
            ->assertJsonPath('data.created_by', $admin->id)
            ->assertJsonPath('data.status', 'live')->json('data.id');

        $this->patchJson("/api/projects/$id", ['name' => 'Revised shop', 'note' => 'Test checkout'])
            ->assertOk()->assertJsonPath('data.name', 'Revised shop');
        $this->getJson("/api/projects/$id")->assertOk()
            ->assertJsonPath('data.note', 'Test checkout')->assertJsonPath('data.link', $fields['link']);
    }

    public function test_duplicate_names_and_invalid_project_details_are_rejected(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $project = $this->project();
        $this->postJson('/api/projects', ['name' => $project->name, 'type' => 'unknown', 'link' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'type', 'link']);
        $this->assertDatabaseCount('projects', 1);
    }

    public function test_project_list_combines_creator_and_status_filters(): void
    {
        $admin = $this->admin();
        $mine = $this->project(['created_by' => $admin->id]);
        $this->project(['created_by' => $admin->id, 'status' => 'done']);
        $this->project();

        $this->actingAs($admin, 'sanctum')->getJson('/api/projects?created_by=me&status=live')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_status_transitions_require_returning_to_live_between_disabled_and_done(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $project = $this->project();
        $url = "/api/projects/{$project->id}/status";
        foreach (['disabled' => 'done', 'done' => 'disabled'] as $status => $invalid) {
            $this->postJson($url, ['status' => $status])->assertOk()->assertJsonPath('data.status', $status);
            $this->postJson($url, ['status' => $invalid])->assertConflict();
            $this->assertDatabaseHas('projects', ['id' => $project->id, 'status' => $status]);
            $this->postJson($url, ['status' => 'live'])->assertOk()->assertJsonPath('data.status', 'live');
        }
    }
}
