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
            ->withCount('files')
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
    public function show($project, $issue)
    {
        $issue = $this->resolveIssue($project, $issue);

        return $this->issueResponse($issue);
    }

    // PATCH /projects/{project}/issues/{issue}/status
    public function updateStatus(UpdateIssueStatusRequest $r, $project, $issue)
    {
        $issue = $this->resolveIssue($project, $issue);

        $issue->update([
            'status' => $r->validated('status')
        ]);

        return $this->issueResponse($issue);
    }

    // PUT /projects/{project}/issues/{issue}/note
    public function saveNote(SaveIssueNoteRequest $r, $project, $issue)
    {
        $issue = $this->resolveIssue($project, $issue);

        $issue->update([
            'internal_note' => $r->validated('internal_note')
        ]);

        return $this->issueResponse($issue);
    }

    // POST /projects/{project}/issues/{issue}/merge
    public function merge(MergeIssuesRequest $r, $project, $issue)
    {
        $issue = $this->resolveIssue($project, $issue);

        DB::transaction(function () use ($r, $issue, $project) {
            Issue::where('project_id', $project)
                ->whereIn('id', $r->duplicateIds())
                ->update(['merged_into_id' => $issue->id]);
        });

        return $this->issueResponse($issue);
    }

    private function resolveIssue($project, $issue): Issue
    {
        return Issue::where('project_id', $project)
            ->findOrFail($issue);
    }

    private function issueResponse(Issue $issue)
    {
        $issue->load([
            'tester:id,tester_number',
            'card:id,title,position',
            'files:id,fileable_id,fileable_type',
            'duplicates:id,merged_into_id'
        ]);

        return ApiResponse::ok(
            IssueDetailResource::make($issue)->resolve()
        );
    }
}
