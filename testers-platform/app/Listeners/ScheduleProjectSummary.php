<?php

namespace App\Listeners;

use App\Events\TesterFinishedProject;
use App\Services\Results\SummaryScheduler;

class ScheduleProjectSummary
{
    public function __construct(private SummaryScheduler $scheduler) {}

    public function handle(TesterFinishedProject $event): void
    {
        $this->scheduler->schedule($event->access->project_id);
    }
}
