<?php

namespace App\Services\Results;

use App\Models\Issue;
use App\Models\TaskResponse;

class EloquentProjectNotesSource implements ProjectNotesSource
{
    /**
     * FR-R10: tester notes first, then the problem descriptions of failed tasks.
     * Text only: no names, phone numbers or tester numbers are ever read here.
     */
    public function notesFor(int $projectId): array
    {
        $notes = TaskResponse::query()
            ->whereHas('projectAccess', fn ($q) => $q->where('project_id', $projectId))
            ->whereNotNull('submitted_at')
            ->whereNotNull('notes')
            ->orderBy('id')
            ->pluck('notes')
            ->all();

        $problems = Issue::query()
            ->where('project_id', $projectId)
            ->whereNotNull('description')
            ->orderBy('id')
            ->get(['reason', 'description'])
            ->filter(fn (Issue $i) => trim($i->description) !== '')
            ->map(fn (Issue $i) => 'Problem ('.str_replace('_', ' ', $i->reason).'): '.$i->description)
            ->values()
            ->all();

        return array_merge($notes, $problems);
    }
}