<?php

namespace Tests\Unit;

use App\Services\Results\CsvWriter;
use App\Services\Results\ExportRowBuilder;
use App\Services\Results\IssueExportRowBuilder;
use PHPUnit\Framework\TestCase;

class ExportRowBuilderTest extends TestCase
{
    private function rows(array $answers): array
    {
        return iterator_to_array((new ExportRowBuilder)->rows($answers), false);
    }

    private function col(array $row, string $name): mixed
    {
        return $row[array_search($name, ExportRowBuilder::HEADER, true)];
    }

    public function test_first_row_is_the_header_with_the_srs_columns(): void
    {
        $header = $this->rows([])[0];

        $this->assertSame(ExportRowBuilder::HEADER, $header);
        foreach (['ease', 'attempt', 'card_title', 'link_name', 'problem_reason', 'problem_description', 'custom_answers'] as $c) {
            $this->assertContains($c, $header);
        }
        $this->assertNotContains('difficulty', $header);
    }

    public function test_name_and_phone_never_reach_the_output(): void
    {
        $out = json_encode($this->rows([[
            'tester_number' => 7, 'name' => 'Sara Ahmed', 'phone' => '+967700000000', 'tester_name' => 'Sara',
            'duration_seconds' => 90, 'success' => true, 'ease' => 3, 'notes' => 'ok',
        ]]), JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('Sara', $out);
        $this->assertStringNotContainsString('+9677', $out);
    }

    public function test_every_text_column_is_formula_guarded(): void
    {
        $row = $this->rows([[
            'tester_number' => 1, 'link_name' => '=cmd()', 'card_title' => '+1+1', 'problem_reason' => '@x',
            'problem_description' => '-2+3', 'notes' => '=HYPERLINK("http://x")',
            'questions' => [['id' => 'q1', 'label' => '=label']], 'custom_answers' => ['q1' => 'a'],
        ]])[1];

        foreach (['link_name', 'card_title', 'problem_reason', 'problem_description', 'notes', 'custom_answers'] as $c) {
            $this->assertStringStartsWith("'", $this->col($row, $c), "$c is not guarded");
        }
    }

    public function test_custom_answers_are_written_as_label_and_options(): void
    {
        $row = $this->rows([[
            'tester_number' => 1,
            'questions' => [['id' => 'q1', 'label' => 'Clarity'], ['id' => 'q2', 'label' => 'Issues']],
            'custom_answers' => ['q1' => '4', 'q2' => ['a', 'b']],
        ]])[1];

        $this->assertSame('Clarity: 4; Issues: a | b', $this->col($row, 'custom_answers'));
    }

    public function test_missing_values_become_empty_cells_and_arabic_is_kept(): void
    {
        $row = $this->rows([['tester_number' => 2, 'notes' => 'ممتاز']])[1];

        $this->assertSame([2, '', '', '', '', '', '', '', '', '', 'ممتاز', ''], $row);
    }

    public function test_the_csv_starts_with_a_bom_and_keeps_arabic_bytes(): void
    {
        $csv = (new CsvWriter)->toString((new ExportRowBuilder)->rows([
            ['tester_number' => 1, 'card_title' => 'مهمة التسجيل', 'notes' => 'ممتاز'],
        ]));

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('ممتاز', $csv);
        $this->assertStringContainsString('مهمة التسجيل', $csv);
        $this->assertTrue(mb_check_encoding($csv, 'UTF-8'));
    }

    public function test_issue_rows_are_guarded_and_hold_no_name_or_phone(): void
    {
        $rows = iterator_to_array((new IssueExportRowBuilder)->rows([[
            'id' => 5, 'tester_number' => 3, 'attempt' => 1, 'card_position' => 2, 'card_title' => 'T',
            'reason' => 'other', 'description' => '=BAD()', 'status' => 'open', 'merged_into_id' => null,
            'created_at' => '2026-11-22T10:00:00Z', 'name' => 'Sara', 'phone' => '+9677',
        ]]), false);

        $this->assertSame(IssueExportRowBuilder::HEADER, $rows[0]);
        $this->assertSame("'=BAD()", $rows[1][6]);
        $this->assertStringNotContainsString('Sara', json_encode($rows));
        $this->assertStringNotContainsString('+9677', json_encode($rows));
    }
}