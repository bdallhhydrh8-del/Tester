<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExportRequest;
use App\Services\Results\CsvWriter;
use App\Services\Results\ExportRowBuilder;
use App\Services\Results\IssueExportRowBuilder;
use App\Services\Results\ResultsService;
use App\Support\ApiResponse;

class ExportController extends Controller
{
    // POST /projects/{project}/export/csv   body: { selected_ids?: int[] }
    public function csv(ExportRequest $r, int $project, ResultsService $results, ExportRowBuilder $rows, CsvWriter $csv)
    {
        $answers = $results->exportAnswers($project, $r->ids());

        return response()->streamDownload(
            fn () => $csv->write(fopen('php://output', 'w'), $rows->rows($answers)),
            "project-{$project}.csv",
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    // POST /projects/{project}/export/issues
    public function issues(int $project, ResultsService $results, IssueExportRowBuilder $rows, CsvWriter $csv)
    {
        $issues = $results->exportIssues($project);

        return response()->streamDownload(
            fn () => $csv->write(fopen('php://output', 'w'), $rows->rows($issues)),
            "project-{$project}-issues.csv",
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    // POST /projects/{project}/report   body: { selected_ids?: int[] }  data for the print page (FR-E3)
    public function report(ExportRequest $r, int $project, ResultsService $results)
    {
        return ApiResponse::ok($results->dashboard($project) + [
            'tasks' => $results->taskStats($project),
            'times' => $results->times($project),
            'notes' => $results->notes($project, $r->ids()), // the selected notes; none selected = all
        ]);
    }
}
