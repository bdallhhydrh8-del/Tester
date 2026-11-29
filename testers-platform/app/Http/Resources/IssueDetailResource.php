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
        ];
    }
}