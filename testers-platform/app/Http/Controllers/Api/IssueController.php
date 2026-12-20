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
    // GET /api/issues?project_id=&status=&reason=&card_id=&page=&per_page=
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

    // GET /api/issues/{issue}
    public function show($issue)
    {
        $issue = Issue::findOrFail($issue);

        return $this->issueResponse($issue);
    }

    // PATCH /api/issues/{issue}/status
    public function updateStatus(UpdateIssueStatusRequest $r, $issue)
    {
        $issue = Issue::findOrFail($issue);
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

        return $this->issueResponse($root->refresh(), ['group_size' => $size]);
    }

    // PUT /api/issues/{issue}/note
    public function saveNote(SaveIssueNoteRequest $r, $issue)
    {
        $issue = Issue::findOrFail($issue);

        $issue->update([
            'internal_note' => $r->validated('internal_note'),
        ]);

        return $this->issueResponse($issue);
    }

    // POST /api/issues/{issue}/merge
    public function merge(MergeIssuesRequest $r, $issue)
    {
        $issue = Issue::findOrFail($issue);

        DB::transaction(function () use ($r, $issue) {
            Issue::where('project_id', $issue->project_id)
                ->whereIn('id', $r->duplicateIds())
                ->update(['merged_into_id' => $issue->id]);
        });

        return $this->issueResponse($issue);
    }

    private function issueResponse(Issue $issue, array $extra = [])
    {
        $issue->load([
            'tester:id,tester_number',
            'card:id,title,position',
            'files:id,fileable_id,fileable_type',
            'duplicates:id,merged_into_id',
        ]);

        return ApiResponse::ok(IssueDetailResource::make($issue)->resolve() + $extra);
    }
}