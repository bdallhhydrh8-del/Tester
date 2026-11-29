<?php

namespace Tests\Feature;

use App\Events\TesterFinishedProject;
use App\Jobs\GenerateProjectSummary;
use App\Services\Results\EloquentProjectNotesSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class ProjectSummaryWiringTest extends TestCase
{
    use RefreshDatabase, BuildsProjectData;

    public function test_finishing_and_ending_early_both_schedule_a_summary(): void
    {
        $s = $this->resultsScenario();

        foreach ([TesterFinishedProject::FINISHED, TesterFinishedProject::ENDED_EARLY] as $outcome) {
            Queue::fake();
            event(new TesterFinishedProject($s['a1'], $outcome));
            Queue::assertPushed(GenerateProjectSummary::class, fn ($j) => $j->projectId === $s['project']->id);
        }
    }

    public function test_notes_source_includes_notes_and_problem_descriptions(): void
    {
        $s = $this->resultsScenario();

        $notes = (new EloquentProjectNotesSource)->notesFor($s['project']->id);

        $this->assertContains('ممتاز', $notes);
        $this->assertContains('الزر لا يعمل', $notes); // from the issue
        $this->assertSame([], (new EloquentProjectNotesSource)->notesFor(999999));
    }
}