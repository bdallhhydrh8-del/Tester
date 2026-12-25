<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class CardManagementTest extends TestCase
{
    use BuildsProjectData, RefreshDatabase;

    public function test_admin_can_append_edit_and_reorder_cards(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $project = $this->project();
        $first = $this->card($project, 1);
        $url = "/api/projects/{$project->id}/cards";
        $second = $this->postJson($url, ['title' => 'Review', 'instructions' => 'Check the order'])
            ->assertCreated()->assertJsonPath('data.position', 2)->json('data.id');
        $this->patchJson("/api/cards/$second", ['title' => 'Confirm order', 'ask_notes' => false])
            ->assertOk()->assertJsonPath('data.ask_notes', false);
        $this->putJson("$url/order", ['card_ids' => [$second, $first->id]])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Confirm order')->assertJsonPath('data.0.position', 1)
            ->assertJsonPath('data.1.id', $first->id)->assertJsonPath('data.1.position', 2);
    }

    public function test_invalid_order_leaves_both_projects_unchanged(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $project = $this->project();
        $first = $this->card($project, 1);
        $second = $this->card($project, 2);
        $other = $this->card($this->project(), 1);
        foreach ([[$second->id], [$first->id, $first->id], [$second->id, $other->id]] as $ids) {
            $this->putJson("/api/projects/{$project->id}/cards/order", ['card_ids' => $ids])->assertUnprocessable();
        }
        $this->assertSame(1, $first->fresh()->position);
        $this->assertSame(2, $second->fresh()->position);
        $this->assertSame(1, $other->fresh()->position);
    }

    public function test_deleting_a_card_closes_the_gap_and_keeps_submitted_answers(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $project = $this->project();
        $first = $this->card($project, 1);
        $second = $this->card($project, 2);
        $access = $this->access($this->tester(), $project, $this->invitation());
        $answer = $this->response($access, $first);
        $this->deleteJson("/api/cards/{$first->id}")->assertOk();
        $this->assertSoftDeleted($first);
        $this->getJson("/api/projects/{$project->id}/cards")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.0.position', 1);
        $this->assertSame($answer->card_snapshot, $answer->fresh()->card_snapshot);
        $this->assertNotNull($answer->fresh()->submitted_at);
    }
}
