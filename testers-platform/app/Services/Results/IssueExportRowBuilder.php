<?php

namespace App\Services\Results;

class IssueExportRowBuilder
{
    public const HEADER = [
        'رقم البلاغ', 'المختبر', 'المحاولة', 'رقم المهمة', 'المهمة', 'سبب المشكلة',
        'الوصف', 'الحالة', 'مكرر لبلاغ رقم', 'تاريخ البلاغ',
    ];

    public function rows(iterable $issues): \Generator
    {
        yield self::HEADER;

        foreach ($issues as $i) {
            yield [
                $i['id'],
                ExportLabels::tester($i['tester_number'] ?? null),
                $i['attempt'] ?? '',
                $i['card_position'] ?? '',
                ExportRowBuilder::guard($i['card_title'] ?? ''),
                ExportLabels::reason($i['reason'] ?? null),
                ExportRowBuilder::guard($i['description'] ?? ''),
                ExportLabels::status($i['status'] ?? null),
                $i['merged_into_id'] ?? '',
                ExportLabels::date($i['created_at'] ?? null),
            ];
        }
    }
}
