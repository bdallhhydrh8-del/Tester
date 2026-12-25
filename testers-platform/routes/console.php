<?php

use App\Jobs\CleanupFilesJob;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new CleanupFilesJob)->dailyAt('03:00');
Schedule::command('backup:run')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('disk:check')->hourly();
