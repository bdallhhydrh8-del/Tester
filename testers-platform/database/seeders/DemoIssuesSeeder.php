<?php

namespace Database\Seeders;

use App\Http\Requests\Tester\ProblemRequest;
use App\Models\Issue;
use App\Models\TaskResponse;
use Illuminate\Database\Seeder;

/** One issue for every failed, submitted response (run after DemoResultsSeeder). */
class DemoIssuesSeeder extends Seeder
{
    public function run(): void
    {
        $reasons = ProblemRequest::REASONS;
        $i = 0;

        TaskResponse::query()->with('access')->where('success', false)->whereNotNull('submitted_at')->get()
            ->each(function (TaskResponse $r) use (&$i, $reasons) {
                $reason = $reasons[$i++ % count($reasons)];

                Issue::firstOrCreate(
                    ['project_access_id' => $r->project_access_id, 'card_id' => $r->card_id],
                    [
                        'project_id' => $r->access->project_id,
                        'tester_id' => $r->access->tester_id,
                        'reason' => $reason,
                        'description' => $reason === 'other' ? 'الزر لا يستجيب بعد الضغط عليه' : null,
                        'status' => Issue::OPEN,
                    ],
                );
            });
    }
}