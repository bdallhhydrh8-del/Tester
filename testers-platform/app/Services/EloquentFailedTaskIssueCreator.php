<?php

namespace App\Services;

use App\Contracts\FailedTaskIssueCreator;
use App\Models\Card;
use App\Models\Issue;
use App\Models\ProjectAccess;
use Illuminate\Support\Collection;

/**
 * Runs inside TesterCardController::problem()'s transaction.
 *
 * Automatic grouping: if an identical, still unresolved issue exists, the new report is saved as its
 * own row (so the tester, files and time are kept) but linked to that parent through merged_into_id.
 * "Identical" = same project, card and reason; for "other" the description must match too
 * (ignoring case and extra spaces). A fixed or closed parent is not matched, so a problem that
 * comes back after a fix opens a new issue.
 */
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
        $parent = $this->findParent($access->project_id, $card->id, $reason, $description);

        $issue = Issue::create([
            'project_id' => $access->project_id,
            'card_id' => $card->id,
            'tester_id' => $access->tester_id,
            'project_access_id' => $access->id,
            'status' => $parent?->status ?? Issue::OPEN, // a linked issue follows its group
            'reason' => $reason,
            'description' => $description,
            'merged_into_id' => $parent?->id,
        ]);

        $this->files->attach($issue, $access->tester, $fileIds);

        return $issue;
    }

    private function findParent(int $projectId, int $cardId, string $reason, ?string $description): ?Issue
    {
        /** @var Collection<int, Issue> $candidates */
        $candidates = Issue::query()
            ->where('project_id', $projectId)
            ->where('card_id', $cardId)
            ->where('reason', $reason)
            ->whereNull('merged_into_id')                      // a parent, never a linked issue
            ->whereIn('status', [Issue::OPEN, Issue::IN_PROGRESS])
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($reason !== 'other') {
            return $candidates->first();
        }

        $wanted = $this->normalise($description);

        return $candidates->first(fn (Issue $i) => $this->normalise($i->description) === $wanted);
    }

    private function normalise(?string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $text)));
    }
}