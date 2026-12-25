<?php

namespace Tests\Unit;

use App\Services\Results\StatsCalculator;
use PHPUnit\Framework\TestCase;

class StatsCalculatorTest extends TestCase
{
    private function stats(): array
    {
        $q = [
            ['id' => 'q1', 'type' => 'radio', 'display' => 'scale', 'label' => 'Clarity', 'options' => ['1', '2', '3', '4', '5']],
            ['id' => 'q2', 'type' => 'checkbox', 'display' => 'list', 'label' => 'Issues', 'options' => ['a', 'b', 'c']],
        ];

        return (new StatsCalculator)->taskStats([
            ['duration_seconds' => 60, 'success' => true, 'ease' => 5, 'problem_reason' => null, 'custom_answers' => ['q1' => '4', 'q2' => ['a', 'b']], 'questions' => $q],
            ['duration_seconds' => 90, 'success' => false, 'ease' => null, 'problem_reason' => 'slow_connection', 'custom_answers' => [], 'questions' => $q],
            ['duration_seconds' => 4000, 'success' => true, 'ease' => 3, 'problem_reason' => null, 'custom_answers' => ['q1' => '2'], 'questions' => $q],
        ], 1800);
    }

    public function test_failures_count_in_the_success_rate_and_have_no_ease(): void
    {
        $s = $this->stats();

        $this->assertSame(3, $s['answers']);
        $this->assertSame(1, $s['no_count']);
        $this->assertSame(67, $s['success_rate']);
        $this->assertEquals(4.0, $s['avg_ease']);
    }

    public function test_idle_answers_are_flagged_and_left_out_of_times(): void
    {
        $s = $this->stats();

        $this->assertSame(1, $s['idle_flagged']);
        $this->assertSame(75, $s['avg_seconds']);
    }

    public function test_every_problem_reason_is_counted_including_zero(): void
    {
        $this->assertEquals(
            ['slow_connection' => 1, 'did_not_understand' => 0, 'unclear_interface' => 0, 'other' => 0],
            $this->stats()['problem_reasons'],
        );
    }

    public function test_custom_question_option_counts_and_scale_average(): void
    {
        $qs = collect($this->stats()['custom_questions']);
        $q1 = $qs->firstWhere('id', 'q1');
        $q2 = $qs->firstWhere('id', 'q2');

        $this->assertEquals(2, $q1['answers']);
        $this->assertEquals(3.0, $q1['average']);
        $this->assertEquals(['1' => 0, '2' => 1, '3' => 0, '4' => 1, '5' => 0], collect($q1['options'])->pluck('count', 'option')->all());
        $this->assertNull($q2['average']);
        $this->assertEquals(['a' => 1, 'b' => 1, 'c' => 0], collect($q2['options'])->pluck('count', 'option')->all());
    }

    public function test_an_empty_task_has_null_averages(): void
    {
        $s = (new StatsCalculator)->taskStats([], 1800);

        $this->assertSame(0, $s['answers']);
        $this->assertNull($s['success_rate']);
        $this->assertNull($s['avg_ease']);
        $this->assertSame([], $s['custom_questions']);
    }
}
