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
        $issue = Issue::create([
            'project_id' => $access->project_id,
            'card_id' => $card->id,
            'tester_id' => $access->tester_id,
            'project_access_id' => $access->id,
            'status' => Issue::OPEN,
            'reason' => $reason,
            'description' => $description,
        ]);

        $this->files->attach($issue, $access->tester, $fileIds);

        return $issue;
    }
}