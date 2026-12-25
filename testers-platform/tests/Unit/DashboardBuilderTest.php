<?php

namespace Tests\Unit;

use App\Services\Results\DashboardBuilder;
use PHPUnit\Framework\TestCase;

class DashboardBuilderTest extends TestCase
{
    public function test_empty_project_has_zero_rates(): void
    {
        $r = (new DashboardBuilder)->build([]);
        $this->assertSame(0, $r['started']);
        $this->assertSame(0, $r['completion_rate']);
        $this->assertNull($r['slowest_task']);
    }

    public function test_not_started_testers_are_not_counted(): void
    {
        $r = (new DashboardBuilder)->build([
            ['status' => 'not_started', 'device_type' => 'phone'],
            ['status' => 'in_progress', 'device_type' => 'phone'],
            ['status' => 'finished',    'device_type' => 'desktop'],
        ]);
        $this->assertSame(2, $r['started']);
        $this->assertSame(1, $r['finished']);
        $this->assertSame(50, $r['completion_rate']);
    }

    public function test_device_split_groups_missing_device_as_unknown(): void
    {
        $r = (new DashboardBuilder)->build([
            ['status' => 'finished', 'device_type' => 'phone'],
            ['status' => 'finished', 'device_type' => 'phone'],
            ['status' => 'in_progress'],
        ]);
        $this->assertSame(['phone' => 2, 'unknown' => 1], $r['device_split']);
    }

    public function test_slowest_task_ignores_cards_without_times(): void
    {
        $r = (new DashboardBuilder)->build([], [
            ['position' => 1, 'avg_seconds' => 40],
            ['position' => 2, 'avg_seconds' => null],
            ['position' => 3, 'avg_seconds' => 200],
        ]);
        $this->assertSame(3, $r['slowest_task']['position']);
    }

    public function test_summary_counts_ended_early_and_in_progress(): void
    {
        $r = (new DashboardBuilder)->build([
            ['status' => 'finished'], ['status' => 'ended_early'], ['status' => 'in_progress'], ['status' => 'not_started'],
        ]);

        $this->assertSame(3, $r['started']);
        $this->assertSame(1, $r['ended_early']);
        $this->assertSame(1, $r['in_progress']);
        $this->assertSame(33, $r['completion_rate']);
    }

    public function test_average_total_time_uses_finished_attempts_without_idle_tasks(): void
    {
        $avg = (new DashboardBuilder)->averageTotalSeconds([
            ['status' => 'finished', 'total_seconds' => 100, 'has_idle' => false],
            ['status' => 'finished', 'total_seconds' => 300, 'has_idle' => false],
            ['status' => 'finished', 'total_seconds' => 9000, 'has_idle' => true],
            ['status' => 'ended_early', 'total_seconds' => 50, 'has_idle' => false],
        ]);

        $this->assertSame(200, $avg);
        $this->assertNull((new DashboardBuilder)->averageTotalSeconds([]));
    }

    public function test_slowest_tasks_get_an_obstacle_level(): void
    {
        $slow = (new DashboardBuilder)->slowestTasks([
            ['position' => 1, 'avg_seconds' => 300], ['position' => 2, 'avg_seconds' => 100], ['position' => 3, 'avg_seconds' => 100],
        ]);
        $this->assertSame([1, 2, 3], array_column($slow, 'position'));
        $this->assertSame('very_high', $slow[0]['obstacle_level']);   // 300 vs mean 100 = 3.0
        $this->assertSame('normal', $slow[1]['obstacle_level']);      // 100 vs mean 200 = 0.5

        $belowThreshold = (new DashboardBuilder)->slowestTasks([
            ['position' => 1, 'avg_seconds' => 130], ['position' => 2, 'avg_seconds' => 100], ['position' => 3, 'avg_seconds' => 100],
        ]);
        $this->assertSame('normal', $belowThreshold[0]['obstacle_level']);
        $this->assertSame('normal', (new DashboardBuilder)->obstacleLevel(149, [100, 100]));
        $this->assertSame('medium', (new DashboardBuilder)->obstacleLevel(150, [100, 100]));
        $this->assertSame('very_high', (new DashboardBuilder)->obstacleLevel(200, [100, 100]));
    }

    public function test_one_timed_task_is_normal(): void
    {
        $this->assertSame('normal', (new DashboardBuilder)->slowestTasks([['position' => 1, 'avg_seconds' => 500]])[0]['obstacle_level']);
    }
}
