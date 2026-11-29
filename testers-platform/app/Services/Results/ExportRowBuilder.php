<?php

namespace App\Services\Results;

class ExportRowBuilder
{
    public const HEADER = [
        'tester_number', 'attempt', 'link_name', 'card_position', 'card_title', 'seconds', 'success', 'ease',
        'problem_reason', 'problem_description', 'notes', 'custom_answers',
    ];

    /** @param iterable<array> $answers  (name and phone are never read, so they can never appear: FR-E2) */
    public function rows(iterable $answers): \Generator
    {
        yield self::HEADER;

        foreach ($answers as $a) {
            yield [
                $a['tester_number'],
                $a['attempt'] ?? '',
                self::guard($a['link_name'] ?? ''),
                $a['card_position'] ?? '',
                self::guard($a['card_title'] ?? ''),
                $a['duration_seconds'] ?? '',
                isset($a['success']) ? (int) (bool) $a['success'] : '',
                $a['ease'] ?? '',
                self::guard($a['problem_reason'] ?? ''),
                self::guard($a['problem_description'] ?? ''),
                self::guard($a['notes'] ?? ''),
                self::guard($this->customCell($a['questions'] ?? [], $a['custom_answers'] ?? [])),
            ];
        }
    }

    /** Formula-injection guard: a text cell that starts with = + - @ tab or CR gets a leading apostrophe. */
    public static function guard(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    /** "Label: option | option; Label 2: option" */
    private function customCell(array $questions, array $answers): string
    {
        $labels = [];
        foreach ($questions as $q) {
            $labels[(string) ($q['id'] ?? '')] = $q['label'] ?? '';
        }

        $parts = [];
        foreach ($answers as $id => $answer) {
            $value = is_array($answer) ? implode(' | ', array_map('strval', $answer)) : (string) $answer;
            if ($value !== '') {
                $parts[] = ($labels[(string) $id] ?? $id).': '.$value;
            }
        }

        return implode('; ', $parts);
    }
}