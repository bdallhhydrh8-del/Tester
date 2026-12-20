<?php

namespace App\Services\Results;

class ExportRowBuilder
{
    public const HEADER = [
        'المختبر', 'المحاولة', 'رابط الدعوة', 'رقم المهمة', 'المهمة', 'المدة (د:ث)',
        'هل أنجز المهمة؟', 'سهولة المهمة (من 5)', 'سبب المشكلة', 'وصف المشكلة',
        'ملاحظات المختبر', 'إجابات الأسئلة',
    ];

    /** @param iterable<array> $answers  (الاسم والهاتف لا يُقرآن أبدًا: FR-E2) */
    public function rows(iterable $answers): \Generator
    {
        yield self::HEADER;

        foreach ($answers as $a) {
            yield [
                ExportLabels::tester($a['tester_number'] ?? null),
                $a['attempt'] ?? '',
                self::guard($a['link_name'] ?? ''),
                $a['card_position'] ?? '',
                self::guard($a['card_title'] ?? ''),
                ExportLabels::duration($a['duration_seconds'] ?? null),
                isset($a['success']) ? ($a['success'] ? 'نعم' : 'لا') : '',
                $a['ease'] ?? '',
                ExportLabels::reason($a['problem_reason'] ?? null),
                self::guard($a['problem_description'] ?? ''),
                self::guard($a['notes'] ?? ''),
                self::guard($this->customCell($a['questions'] ?? [], $a['custom_answers'] ?? [])),
            ];
        }
    }

    /** حماية من حقن الصيغ: أي نص يبدأ بـ = + - @ يأخذ فاصلة عليا في أوله */
    public static function guard(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    /** كل سؤال في سطر مستقل داخل الخلية: • السؤال: الإجابة */
    private function customCell(array $questions, array $answers): string
    {
        $labels = [];
        foreach ($questions as $q) {
            $labels[(string) ($q['id'] ?? '')] = $q['label'] ?? '';
        }

        $lines = [];
        foreach ($answers as $id => $answer) {
            $value = is_array($answer) ? implode('، ', array_map('strval', $answer)) : (string) $answer;
            if ($value !== '') {
                $lines[] = '• '.($labels[(string) $id] ?? $id).': '.$value;
            }
        }

        return implode("\n", $lines);
    }
}