<?php

namespace App\Services\Results;

class IssueExportRowBuilder
{
    public const HEADER = [
        'issue_id', 'tester_number', 'attempt', 'card_position', 'card_title', 'reason', 'description',
        'status', 'merged_into_id', 'created_at',
    ];

    public function rows(iterable $issues): \Generator
    {
        yield self::HEADER;

        foreach ($issues as $i) {
            yield [
                $i['id'], $i['tester_number'] ?? '', $i['attempt'] ?? '', $i['card_position'] ?? '',
                ExportRowBuilder::guard($i['card_title'] ?? ''), ExportRowBuilder::guard($i['reason']),
                ExportRowBuilder::guard($i['description'] ?? ''), $i['status'], $i['merged_into_id'] ?? '', $i['created_at'] ?? '',
            ];
        }
    }
}