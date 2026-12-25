<?php

namespace Tests\Unit;

use App\Services\Results\ResultsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class ResultsServiceTest extends TestCase
{
    use BuildsProjectData, RefreshDatabase;

    private array $s;

    private ResultsService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = $this->resultsScenario();
        $this->service = app(ResultsService::class);
    }

    public function test_task_stats_cover_reached_answers_failures_reasons_and_custom_questions(): void
    {
        $tasks = $this->service->taskStats($this->s['project']->id);

        $this->assertCount(3, $tasks);
        $this->assertSame([3, 2, 1], array_column($tasks, 'reached'));
        $this->assertSame([4, 2, 1], array_column($tasks, 'answers'));

        $this->assertSame(1, $tasks[0]['idle_flagged']);
        $this->assertSame(70, $tasks[0]['avg_seconds']);
        $this->assertEquals(60, $tasks[0]['median_seconds']);
        $this->assertEquals(3.5, $tasks[0]['avg_ease']);

        $this->assertSame(50, $tasks[1]['success_rate']);
        $this->assertSame(1, $tasks[1]['no_count']);
        $this->assertSame(1, $tasks[1]['problem_reasons']['other']);

        $q1 = $tasks[2]['custom_questions'][0];
        $this->assertSame('q1', $q1['id']);
        $this->assertEquals(4.0, $q1['average']);
    }

    public function test_a_removed_card_without_answers_is_hidden_but_one_with_answers_stays(): void
    {
        $this->card($this->s['project'], 4)->delete();
        $this->assertCount(3, $this->service->taskStats($this->s['project']->id));

        $this->s['c3']->delete(); // has an answer
        $this->assertCount(3, $this->service->taskStats($this->s['project']->id));
    }

    public function test_device_filter_narrows_the_stats(): void
    {
        $desktop = $this->service->taskStats($this->s['project']->id, ['device_type' => 'desktop']);

        $this->assertSame(1, $desktop[0]['reached']); // tester 2 only
    }

    public function test_dashboard_summary(): void
    {
        $d = $this->service->dashboard($this->s['project']->id);

        $this->assertSame(4, $d['started']);
        $this->assertSame(1, $d['finished']);
        $this->assertSame(1, $d['ended_early']);
        $this->assertSame(2, $d['in_progress']);
        $this->assertSame(25, $d['completion_rate']);
        $this->assertSame(180, $d['avg_total_seconds']);
        $this->assertSame(['phone' => 3, 'desktop' => 1], $d['device_split']);
        $this->assertCount(3, $d['slowest_tasks']);
        $this->assertSame(2, $d['slowest_tasks'][0]['position']);
    }

    public function test_tester_list_shows_attempts_totals_and_nothing_private(): void
    {
        $list = collect($this->service->testers($this->s['project']->id));

        $this->assertCount(4, $list);
        $this->assertSame([1, 2], $list->where('tester_number', 1)->pluck('attempt')->values()->all());
        $this->assertSame('Link B', $list->firstWhere('access_id', $this->s['a1b']->id)['link_name']);

        $first = $list->firstWhere('access_id', $this->s['a1']->id);
        $this->assertSame(180, $first['total_seconds']);
        $this->assertSame(3, $first['answered_count']);
        $this->assertSame(3, $first['tasks_total']);
        $this->assertTrue($list->firstWhere('access_id', $this->s['a3']->id)['possibly_idle']);

        foreach ($list as $row) {
            $this->assertArrayNotHasKey('name', $row);
            $this->assertArrayNotHasKey('phone', $row);
            $this->assertArrayNotHasKey('invitation_id', $row);
        }
    }

    public function test_tester_detail_tells_repeat_attempts_apart(): void
    {
        $latest = $this->service->testerDetail($this->s['project']->id, 1);
        $first = $this->service->testerDetail($this->s['project']->id, 1, $this->s['a1']->id);

        $this->assertSame(2, $latest['attempt']);
        $this->assertCount(1, $latest['answers']);
        $this->assertSame(1, $first['attempt']);
        $this->assertSame([1, 2, 3], array_column($first['answers'], 'position'));
        $this->assertSame('4', $first['answers'][2]['custom_answers'][0]['answer']);
    }

    public function test_failed_task_detail_has_reason_description_and_issue_files(): void
    {
        $answers = $this->service->testerDetail($this->s['project']->id, 2)['answers'];

        $this->assertFalse($answers[1]['success']);
        $this->assertNull($answers[1]['ease']);
        $this->assertSame('other', $answers[1]['problem_reason']);
        $this->assertSame([$this->s['file']->id], $answers[1]['file_ids']);
    }

    public function test_times_for_the_bar_chart(): void
    {
        $t = $this->service->times($this->s['project']->id);

        $this->assertCount(4, $t['testers']);
        $this->assertSame(180, $t['average_seconds']);
        $this->assertSame(180, $t['longest_seconds']); // the 4000 s attempt is idle, so it is not "longest"
    }

    public function test_notes_include_problem_descriptions_and_respect_selection(): void
    {
        $all = $this->service->notes($this->s['project']->id);

        $this->assertContains('ممتاز', array_column($all, 'notes'));
        $this->assertContains('الزر لا يعمل', array_column($all, 'notes'));
        $this->assertSame('problem', collect($all)->firstWhere('notes', 'الزر لا يعمل')['kind']);
        $this->assertCount(1, $this->service->notes($this->s['project']->id, [$all[0]['id']]));
    }

    public function test_overview_cards_type_chart_and_recent_projects(): void
    {
        $this->project(['type' => 'app', 'status' => 'done']);
        $this->project(['status' => 'disabled']);

        $o = $this->service->overview();

        $this->assertSame(1, $o['live_projects']);
        $this->assertSame(1, $o['disabled_projects']);
        $this->assertSame(1, $o['done_projects']);
        $this->assertSame(3, $o['registered_testers']);
        $this->assertSame([['type' => 'website', 'count' => 2], ['type' => 'app', 'count' => 1]], $o['projects_by_type']);
        $this->assertCount(3, $o['recent_projects']);
        $this->assertSame(0, $o['recent_projects'][0]['testers']);
        $this->assertSame(3, collect($o['recent_projects'])->firstWhere('id', $this->s['project']->id)['testers']);
    }

    public function test_unknown_project_and_tester_are_404(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->service->testerDetail($this->s['project']->id, 99);
    }

    public function test_unknown_project_is_404(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->service->dashboard(99999);
    }
}
