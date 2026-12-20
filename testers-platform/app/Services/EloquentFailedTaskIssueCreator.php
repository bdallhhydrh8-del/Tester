<?php

namespace App\Services;

use App\Contracts\FailedTaskIssueCreator;
use App\Models\Card;
use App\Models\Issue;
use App\Models\ProjectAccess;

/** Runs inside TesterCardController::problem()'s transaction, so a bad file id rolls the issue back too. */
class EloquentFailedTaskIssueCreator implements FailedTaskIssueCreator
{
    public function __construct(private FileAttachmentService $files) {}

    public function createFromFailedTask(
        ProjectAccess $access,
        Card $card,
        string $reason,
        ?string $description,
        array $fileIds,
    ): Issue {
        // Find the primary issue for the same (project, card, reason).
        // A primary is an issue that has NOT itself been merged into another (merged_into_id IS NULL).
        // The oldest one wins as the primary, so the first report stays the reference.
        // lockForUpdate: two concurrent reports must not both become primaries.
        // (Inside the caller's transaction — safe with MySQL/PostgreSQL, no-op on SQLite.)
        $primary = Issue::query()
            ->where('project_id', $access->project_id)
            ->where('card_id', $card->id)
            ->where('reason', $reason)
            ->whereNull('merged_into_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        $issue = Issue::create([
            'project_id' => $access->project_id,
            'card_id' => $card->id,
            'tester_id' => $access->tester_id,
            'project_access_id' => $access->id,
            'status' => Issue::OPEN,
            'reason' => $reason,
            'description' => $description,
            'merged_into_id' => $primary?->id,
        ]);

        $this->files->attach($issue, $access->tester, $fileIds);

        return $issue;
    }
}