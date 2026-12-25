<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IssueIndexRequest;
use App\Http\Requests\SaveIssueNoteRequest;
use App\Http\Requests\UpdateIssueStatusRequest;
use App\Http\Resources\IssueDetailResource;
use App\Http\Resources\IssueResource;
use App\Models\Issue;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;

class IssueController extends Controller
{
    // GET /api/issues?project_id=&status=&reason=&card_id=&page=&per_page=
    public function index(IssueIndexRequest $r)
    {
        $f = $r->filters();

        $page = Issue::query()
            ->with(['tester:id,tester_number', 'card:id,title,position'])
            ->withCount(['files', 'duplicates'])
            ->whereNull('merged_into_id')
            ->when($f['project_id'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->when($f['card_id'] ?? null, fn ($q, $v) => $q->where('card_id', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['reason'] ?? null, fn ($q, $v) => $q->where('reason', $v))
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

    // GET /api/projects/{project}/issues/{issue}
    public function show($project, $issue)
    {
        $issue = $this->findIssueInProject($project, $issue);

        if ($issue->merged_into_id) {
            $issue = Issue::findOrFail($issue->merged_into_id);
        }

        return $this->issueResponse($issue);
    }

    // PATCH /api/projects/{project}/issues/{issue}/status
    public function updateStatus(UpdateIssueStatusRequest $r, $project, $issue)
    {
        $issue = $this->findIssueInProject($project, $issue);
        $newStatus = $r->validated('status');

        if ($r->boolean('apply_to_duplicates')) {
            DB::transaction(function () use ($issue, $newStatus) {
                $issue->update(['status' => $newStatus]);

                Issue::where('merged_into_id', $issue->id)
                    ->update(['status' => $newStatus]);
            });
        } else {
            $issue->update(['status' => $newStatus]);
        }

        $issue->refresh();

        return $this->issueResponse($issue);
    }

    // PATCH /api/projects/{project}/issues/{issue}/group-status
    public function updateGroupStatus(UpdateIssueStatusRequest $r, $project, $issue)
    {
        $issue = $this->findIssueInProject($project, $issue);
        $newStatus = $r->validated('status');

        $root = $issue->merged_into_id
            ? Issue::findOrFail($issue->merged_into_id)
            : $issue;

        DB::transaction(function () use ($root, $newStatus) {
            $root->update(['status' => $newStatus]);
            Issue::where('merged_into_id', $root->id)
                ->update(['status' => $newStatus]);
        });

        $root->refresh();
        $groupSize = 1 + Issue::where('merged_into_id', $root->id)->count();

        return $this->issueResponse($root, ['group_size' => $groupSize]);
    }

    // PUT /api/projects/{project}/issues/{issue}/note
    public function saveNote(SaveIssueNoteRequest $r, $project, $issue)
    {
        $issue = $this->findIssueInProject($project, $issue);

        if ($issue->merged_into_id) {
            $issue = Issue::findOrFail($issue->merged_into_id);
        }

        $issue->update([
            'internal_note' => $r->validated('internal_note'),
        ]);

        return $this->issueResponse($issue);
    }

    private function findIssueInProject($projectId, $issueId): Issue
    {
        return Issue::where('project_id', $projectId)->findOrFail($issueId);
    }

    private function issueResponse(Issue $issue, array $extra = [])
    {
        $issue->load([
            'tester:id,tester_number',
            'card:id,title,position',
            'files:id,fileable_id,fileable_type',
            'duplicates:id,merged_into_id,tester_id,project_access_id,status,reason,description,created_at',
            'duplicates.tester:id,tester_number',
            'duplicates.files:id,fileable_id,fileable_type',
        ]);

        return ApiResponse::ok(IssueDetailResource::make($issue)->resolve() + $extra);
    }
}
