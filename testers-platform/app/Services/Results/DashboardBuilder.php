<?php

namespace App\Services\Results;

use Illuminate\Support\Arr;

class DashboardBuilder
{
    public function __construct(
        private float $mediumRatio = 1.25,
        private float $veryHighRatio = 2.0,
        private int $slowestCount = 3,
    ) {}

    /**
     * FR-R3. Each access may carry total_seconds and has_idle (ResultsService adds them).
     * Ended-early attempts count as started, so they lower the completion rate (see the open decision in SRS 8.3).
     *
     * @param  array<int, array{status:string, device_type?:?string, total_seconds?:?int, has_idle?:bool}>  $accesses
     * @param  array<int, array{avg_seconds:?int}>  $taskStats  rows from StatsCalculator
     */
    public function build(array $accesses, array $taskStats = []): array
    {
        $started = collect($accesses)->where('status', '!=', 'not_started');
        $total = $started->count();
        $finished = $started->where('status', 'finished')->count();

        return [
            'started' => $total,
            'finished' => $finished,
            'completion_rate' => $total ? (int) round($finished / $total * 100) : 0,
            'ended_early' => $started->where('status', 'ended_early')->count(),
            'in_progress' => $started->where('status', 'in_progress')->count(),
            'avg_total_seconds' => $this->averageTotalSeconds($accesses),
            'device_split' => $started->groupBy(fn ($a) => $a['device_type'] ?? 'unknown')->map->count()->all(),
            'slowest_tasks' => $this->slowestTasks($taskStats),
            'slowest_task' => $this->slowest($taskStats), // kept for the existing front end
        ];
    }

    /** Finished attempts only; attempts with a "possibly idle" task are left out (FR-R6, FR-R11). */
    public function averageTotalSeconds(array $accesses): ?int
    {
        $totals = collect($accesses)
            ->where('status', 'finished')
            ->reject(fn ($a) => $a['has_idle'] ?? false)
            ->pluck('total_seconds')
            ->filter(fn ($s) => $s !== null);

        return $totals->isEmpty() ? null : (int) round($totals->avg());
    }

    public function slowest(array $taskStats): ?array
    {
        return collect($taskStats)->whereNotNull('avg_seconds')->sortByDesc('avg_seconds')->first();
    }

    /** The slowest tasks, each with an obstacle level against the project's other tasks. */
    public function slowestTasks(array $taskStats): array
    {
        $timed = collect($taskStats)->whereNotNull('avg_seconds')->values();

        return $timed
            ->map(fn ($t, $i) => Arr::only($t, ['card_id', 'position', 'title', 'avg_seconds']) + [
                'obstacle_level' => $this->obstacleLevel($t['avg_seconds'], $timed->except($i)->pluck('avg_seconds')->all()),
            ])
            ->sortByDesc('avg_seconds')->take($this->slowestCount)->values()->all();
    }

    public function obstacleLevel(int $avgSeconds, array $otherAverages): string
    {
        if ($otherAverages === [] || ($mean = array_sum($otherAverages) / count($otherAverages)) <= 0) {
            return 'normal';
        }

        $ratio = $avgSeconds / $mean;

        return $ratio >= $this->veryHighRatio ? 'very_high' : ($ratio >= $this->mediumRatio ? 'medium' : 'normal');
    }
}