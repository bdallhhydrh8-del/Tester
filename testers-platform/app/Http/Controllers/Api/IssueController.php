<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IssueIndexRequest;
use App\Http\Requests\MergeIssuesRequest;
use App\Http\Requests\SaveIssueNoteRequest;
use App\Http\Requests\UpdateIssueStatusRequest;
use App\Http\Resources\IssueDetailResource;
use App\Http\Resources\IssueResource;
use App\Models\Issue;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;

class IssueController extends Controller
{
    // GET /issues?project_id=&status=&reason=&card_id=
    public function index(IssueIndexRequest $r)
    {
        $f = $r->filters();

        $page = Issue::query()
            ->with(['tester:id,tester_number', 'card:id,title,position'])
            ->withCount(['files', 'duplicates'])
            ->when($f['project_id'] ?? null, fn($q, $v) => $q->where('project_id', $v))
            ->when($f['card_id'] ?? null, fn($q, $v) => $q->where('card_id', $v))
            ->when($f['status'] ?? null, fn($q, $v) => $q->where('status', $v))
            ->when($f['reason'] ?? null, fn($q, $v) => $q->where('reason', $v))
            ->orderByDesc('id')
            ->paginate($r->perPage(), ['*'], 'page', $r->pageNumber());

        return response()->json([
            'data' => IssueResource::collection($page->getCollection())->resolve(),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
            'message' => 'OK',
        ]);
    }

    // GET /projects/{project}/issues/{issue}
    public function show(int $project, int $issue)
    {
        return $this->issueResponse($this->resolveIssue($project, $issue));
    }

    // PATCH /projects/{project}/issues/{issue}/status  (this one issue only)
    public function updateStatus(UpdateIssueStatusRequest $r, int $project, int $issue)
    {
        $issue = $this->resolveIssue($project, $issue);
        $issue->update(['status' => $r->validated('status')]);

        return $this->issueResponse($issue);
    }

    // PATCH /projects/{project}/issues/{issue}/group-status
    // Sets one status on the parent issue and every issue linked to it, in one step.
    // If {issue} is itself a linked issue, its whole group (parent and siblings) is updated.
    public function updateGroupStatus(UpdateIssueStatusRequest $r, int $project, int $issue)
    {
        $issue = $this->resolveIssue($project, $issue);
        $root = $issue->merged_into_id ? $this->resolveIssue($project, $issue->merged_into_id) : $issue;
        $status = $r->validated('status');

        $size = DB::transaction(function () use ($root, $status) {
            Issue::where('project_id', $root->project_id)
                ->where(fn ($q) => $q->where('id', $root->id)->orWhere('merged_into_id', $root->id))
                ->update(['status' => $status]);

            return 1 + $root->duplicates()->count();
        });

        return $this->issueResponse($root->refresh(), ['group_size' => $size]);
    }

    // PUT /projects/{project}/issues/{issue}/note
    public function saveNote(SaveIssueNoteRequest $r, int $project, int $issue)
    {
        $issue = $this->resolveIssue($project, $issue);
        $issue->update(['internal_note' => $r->validated('internal_note')]);

        return $this->issueResponse($issue);
    }

    // POST /projects/{project}/issues/{issue}/merge  (manual merge, still supported)
    public function merge(MergeIssuesRequest $r, int $project, int $issue)
    {
        $issue = $this->resolveIssue($project, $issue);

        DB::transaction(function () use ($r, $issue, $project) {
            Issue::where('project_id', $project)
                ->whereIn('id', $r->duplicateIds())
                ->update(['merged_into_id' => $issue->id]);
        });

        return $this->issueResponse($issue);
    }

    private function resolveIssue(int $project, int $issue): Issue
    {
        return Issue::where('project_id', $project)->findOrFail($issue);
    }

    private function issueResponse(Issue $issue, array $extra = [])
    {
        $issue->load([
            'tester:id,tester_number',
            'card:id,title,position',
            'files:id,fileable_id,fileable_type',
            'duplicates.tester:id,tester_number',
            'duplicates.files:id,fileable_id,fileable_type',
        ]);

        return ApiResponse::ok(IssueDetailResource::make($issue)->resolve() + $extra);
    }
}