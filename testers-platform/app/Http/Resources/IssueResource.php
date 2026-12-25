<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Privacy rule: "Tester #n" only. Never a name or phone. */
class IssueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $number = $this->tester?->tester_number;

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'card_id' => $this->card_id,
            'card_title' => $this->card?->title,
            'card_position' => $this->card?->position,
            'tester_number' => $number,
            'tester' => $number !== null ? 'Tester #'.$number : null,
            'access_id' => $this->project_access_id,
            'status' => $this->status,
            'reason' => $this->reason,
            'description' => $this->description,
            'merged_into_id' => $this->merged_into_id,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'files_count' => $this->whenCounted('files'),
            'duplicates_count' => $this->whenCounted('duplicates'),
        ];
    }
}
