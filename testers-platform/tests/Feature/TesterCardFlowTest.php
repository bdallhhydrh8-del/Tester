<?php

namespace Tests\Feature;

use App\Events\TesterFinishedProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class TesterCardFlowTest extends TestCase
{
    use BuildsProjectData, RefreshDatabase;

    public function test_feedback_advances_to_the_next_task_and_finishes_the_attempt(): void
    {
        Event::fake([TesterFinishedProject::class]);
        $tester = $this->tester();
        $this->actingAs($tester, 'sanctum');
        $project = $this->project();
        $first = $this->card($project, 1);
        $last = $this->card($project, 2);
        $access = $this->access($tester, $project, $this->invitation());
        $url = "/api/tester/projects/{$project->id}";
        $this->getJson("$url/current-card")->assertOk()->assertJsonPath('data.card.id', $first->id);
        foreach ([$first, $last] as $card) {
            $task = "$url/cards/{$card->id}";
            $this->postJson("$task/starttask")->assertOk()->assertJsonPath('data.step', 'running');
            $this->postJson("$task/answer", ['success' => true])->assertOk()->assertJsonPath('data.step', 'feedback');
            $this->getJson("$url/current-card")->assertOk()->assertJsonPath('data.step', 'feedback');
            $result = $this->postJson("$task/submit", ['ease' => 4, 'notes' => 'Demo feedback'])->assertOk();
            if ($card === $first) {
                $result->assertJsonPath('data.card.id', $last->id)->assertJsonPath('data.step', 'ready');
                $this->assertSame('in_progress', $access->fresh()->status);
                Event::assertNotDispatched(TesterFinishedProject::class);
            } else {
                $result->assertJsonPath('data.step', 'finished')->assertJsonPath('data.card', null);
            }
        }

        $this->assertSame('finished', $access->fresh()->status);
        $this->assertNotNull($access->fresh()->finished_at);
        $this->getJson($url)->assertOk()->assertJsonPath('data.progress.completed', 2)
            ->assertJsonPath('data.progress.total', 2)->assertJsonPath('data.finished', true);
        $this->postJson("$task/submit", ['ease' => 1])->assertConflict()->assertJsonPath('code', 'already_submitted');
        $this->assertDatabaseCount('responses', 2);
        $this->assertDatabaseHas('responses', ['card_id' => $last->id, 'ease' => 4, 'notes' => 'Demo feedback']);
        Event::assertDispatchedTimes(TesterFinishedProject::class, 1);
    }

    public function test_repeated_start_keeps_the_timer_and_the_original_card_definition(): void
    {
        $tester = $this->tester();
        $this->actingAs($tester, 'sanctum');
        $project = $this->project();
        $card = $this->card($project, 1, ['title' => 'Original title']);
        $this->access($tester, $project, $this->invitation());
        $url = "/api/tester/projects/{$project->id}/cards/{$card->id}";
        $this->freezeSecond();
        $this->postJson("$url/starttask")->assertOk();
        $this->travel(10)->seconds();
        $card->update(['title' => 'New title', 'ask_ease' => false]);
        $this->postJson("$url/starttask")->assertOk()->assertJsonPath('data.card.title', 'Original title');
        $this->travel(5)->seconds();
        $this->postJson("$url/answer", ['success' => true])->assertOk();
        $this->assertDatabaseHas('responses', ['card_id' => $card->id, 'duration_seconds' => 15]);
        $this->postJson("$url/submit", [])->assertUnprocessable()->assertJsonValidationErrors('ease');
        $this->assertDatabaseHas('responses', ['card_id' => $card->id, 'submitted_at' => null]);
    }

    public function test_tasks_must_be_completed_in_order(): void
    {
        $tester = $this->tester();
        $this->actingAs($tester, 'sanctum');
        $project = $this->project();
        $first = $this->card($project, 1);
        $next = $this->card($project, 2);
        $this->access($tester, $project, $this->invitation());
        $url = "/api/tester/projects/{$project->id}/cards";
        $this->postJson("$url/{$next->id}/starttask")->assertNotFound()->assertJsonPath('code', 'card_not_expected');
        $this->postJson("$url/{$first->id}/answer", ['success' => true])
            ->assertConflict()->assertJsonPath('code', 'task_not_started');
        $this->assertDatabaseCount('responses', 0);
    }
}
