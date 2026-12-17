<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class IssueDetailResource extends IssueResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'internal_note' => $this->internal_note,
            'file_ids' => $this->files->pluck('id')->values(), // shown through GET /files/{id}
            'duplicate_ids' => $this->duplicates->pluck('id')->values(),
            'reporters_count' => 1 + $this->duplicates->count(),
            // Every tester behind this issue: the parent's own report, then each linked report.
            // Privacy rule: "Tester #n" only.
            'testers' => collect([$this->resource])->merge($this->duplicates)->map(fn ($i) => [
                'issue_id' => $i->id,
                'tester_number' => $i->tester?->tester_number,
                'tester' => $i->tester?->tester_number !== null ? 'Tester #'.$i->tester->tester_number : null,
                'access_id' => $i->project_access_id,
                'status' => $i->status,
                'reason' => $i->reason,
                'description' => $i->description,
                'file_ids' => $i->files->pluck('id')->values(),
                'reported_at' => $i->created_at?->toIso8601ZuluString(),
                ])->values(),
        ];
    }
}