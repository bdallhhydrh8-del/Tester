<?php

namespace App\Services\Results;

use App\Http\Requests\Tester\ProblemRequest;
use Illuminate\Support\Collection;

class StatsCalculator
{
    /**
     * One row per task (FR-R2, FR-R9, FR-R13).
     *
     * @param  array<int, array{duration_seconds: ?int, success: ?bool, ease: ?int, problem_reason?: ?string, custom_answers?: array, questions?: array}>  $answers  submitted answers only (a failed task is a submitted answer with success = false)
     */
    public function taskStats(array $answers, int $idleCapSeconds): array
    {
        $rows = collect($answers);
        $count = $rows->count();
        $timed = $rows->filter(fn ($r) => $r['duration_seconds'] !== null);
        $times = $timed->pluck('duration_seconds')->filter(fn ($s) => $s <= $idleCapSeconds)->sort()->values();
        $eases = $rows->pluck('ease')->filter(fn ($e) => $e !== null);

        return [
            'answers' => $count,
            'idle_flagged' => $timed->count() - $times->count(),
            'avg_seconds' => $times->isEmpty() ? null : (int) round($times->avg()),
            'median_seconds' => $this->median($times),
            'success_rate' => $count ? (int) round($rows->where('success', true)->count() / $count * 100) : null,
            'avg_ease' => $eases->isEmpty() ? null : round($eases->avg(), 1),
            'no_count' => $rows->filter(fn ($r) => ($r['success'] ?? null) === false)->count(),
            'problem_reasons' => $this->problemReasons($rows),
            'custom_questions' => $this->customQuestions($rows),
        ];
    }

    /** FR-R13: how many testers picked each problem reason on this task. Every reason is listed, zero included. */
    private function problemReasons(Collection $rows): array
    {
        $counts = array_fill_keys(ProblemRequest::REASONS, 0);

        foreach ($rows as $r) {
            $reason = $r['problem_reason'] ?? null;

            if (($r['success'] ?? null) === false && $reason !== null) {
                $counts[$reason] = ($counts[$reason] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * FR-R9: for each custom question, how many testers chose each option, and for a scale also the average
     * (the average of the chosen options' positions, 1 to n). Questions come from each response's own card
     * snapshot, so editing a card later never breaks old answers: the latest snapshot decides the label,
     * the type, the display and the option order, and options that were removed later are listed with removed = true.
     */
    private function customQuestions(Collection $rows): array
    {
        $out = [];

        foreach ($rows as $r) {
            $answers = $r['custom_answers'] ?? [];

            foreach ($r['questions'] ?? [] as $q) {
                $id = (string) ($q['id'] ?? '');

                if ($id === '') {
                    continue;
                }

                $display = $q['display'] ?? 'list';
                $options = array_map('strval', $q['options'] ?? []);

                $e = $out[$id] ?? ['answers' => 0, 'counts' => [], 'scale_sum' => 0, 'scale_n' => 0];
                $e['id'] = $id;
                $e['label'] = $q['label'] ?? $id;
                $e['type'] = $q['type'] ?? null;
                $e['display'] = $display;
                $e['options'] = $options;

                $chosen = array_values(array_filter((array) ($answers[$id] ?? []), fn ($o) => $o !== null && $o !== ''));

                if ($chosen !== []) {
                    $e['answers']++;

                    foreach ($chosen as $option) {
                        $option = (string) $option;
                        $e['counts'][$option] = ($e['counts'][$option] ?? 0) + 1;

                        if ($display === 'scale' && ($pos = array_search($option, $options, true)) !== false) {
                            $e['scale_sum'] += $pos + 1;
                            $e['scale_n']++;
                        }
                    }
                }

                $out[$id] = $e;
            }
        }

        return array_values(array_map(fn ($e) => $this->finishQuestion($e), $out));
    }

    private function finishQuestion(array $e): array
    {
        // a list of {option, count}, not an array keyed by option: PHP turns keys like "1", "2" into integers
        $options = array_map(fn ($o) => ['option' => $o, 'count' => $e['counts'][$o] ?? 0], $e['options']);

        foreach (array_diff(array_map('strval', array_keys($e['counts'])), $e['options']) as $old) {
            $options[] = ['option' => $old, 'count' => $e['counts'][$old], 'removed' => true];
        }

        return [
            'id' => $e['id'],
            'label' => $e['label'],
            'type' => $e['type'],
            'display' => $e['display'],
            'answers' => $e['answers'],
            'average' => ($e['display'] === 'scale' && $e['scale_n'] > 0) ? round($e['scale_sum'] / $e['scale_n'], 1) : null,
            'options' => $options,
        ];
    }

    private function median(Collection $sorted): ?float
    {
        $n = $sorted->count();
        if ($n === 0) {
            return null;
        }
        $mid = intdiv($n, 2);

        return $n % 2 ? (float) $sorted[$mid] : ($sorted[$mid - 1] + $sorted[$mid]) / 2;
    }
}
