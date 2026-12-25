<?php

namespace Tests\Unit;

use App\Services\Results\ExportRowBuilder;
use PHPUnit\Framework\TestCase;

class ExportRowBuilderTest extends TestCase
{
    public function test_rows_use_tester_numbers_and_omit_private_fields(): void
    {
        $answer = [
            'tester_number' => 12,
            'name' => 'Private Name',
            'phone' => 'Private Phone',
            'notes' => 'ممتاز',
            'success' => true,
            'duration_seconds' => 83,
        ];

        [$header, $row] = iterator_to_array((new ExportRowBuilder)->rows([$answer]));
        $this->assertSame(ExportRowBuilder::HEADER, $header);
        $this->assertCount(count($header), $row);
        $this->assertSame('مختبر #12', $row[0]);
        $this->assertSame('1:23', $row[5]);
        $this->assertSame('نعم', $row[6]);
        $this->assertSame('ممتاز', $row[10]);
        $this->assertNotContains($answer['name'], $row);
        $this->assertNotContains($answer['phone'], $row);
    }

    public function test_formula_like_cells_are_escaped_and_normal_text_is_preserved(): void
    {
        foreach (['=', '+', '-', '@', "\t", "\r"] as $prefix) {
            $this->assertSame("'".$prefix.'value', ExportRowBuilder::guard($prefix.'value'));
        }
        $this->assertSame('سهل', ExportRowBuilder::guard('سهل'));
    }
}
