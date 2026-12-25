<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListRequest;
use App\Services\Results\ResultsService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class ResultsController extends Controller
{
    public function __construct(private ResultsService $results) {}

    // GET /projects/{project}/results/tasks
    public function tasks(ListRequest $r, int $project)
    {
        return ApiResponse::ok($this->results->taskStats($project, $r->filters()));
    }

    // GET /projects/{project}/results/testers
    public function testers(ListRequest $r, int $project)
    {
        return ApiResponse::paged(
            $this->results->testers($project, $r->filters()),
            $r->pageNumber(),
            $r->perPage(),
        );
    }

    // GET /projects/{project}/results/testers/{number}?access_id=  (access_id picks one attempt)
    public function tester(Request $request, int $project, int $number)
    {
        $request->validate(['access_id' => 'sometimes|integer']);

        return ApiResponse::ok(
            $this->results->testerDetail($project, $number, $request->integer('access_id') ?: null)
        );
    }

    // GET /projects/{project}/results/times  (bar chart data, FR-R11)
    public function times(int $project)
    {
        return ApiResponse::ok($this->results->times($project));
    }
}
