<?php

namespace App\Providers;

use App\Contracts\FailedTaskIssueCreator;
use App\Contracts\UploadService;
use App\Models\Issue;
use App\Models\TaskResponse;
use App\Models\User;
use App\Services\Ai\FakeSummaryGenerator;
use App\Services\Ai\GeminiSummaryGenerator;
use App\Services\Ai\SummaryGenerator;
use App\Services\EloquentFailedTaskIssueCreator;
use App\Services\ImageUploadService;
use App\Services\Results\DashboardBuilder;
use App\Services\Results\EloquentProjectNotesSource;
use App\Services\Results\EloquentResultsDataSource;
use App\Services\Results\ProjectNotesSource;
use App\Services\Results\ResultsDataSource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
{
    $this->app->bind(\App\Services\Ai\SummaryGenerator::class, function () {
        $cfg = config('services.ai');

        return match ($cfg['driver']) {
            'gemini' => new \App\Services\Ai\GeminiSummaryGenerator(
                (string) $cfg['key'],
                $cfg['model'],
                $cfg['timeout'],
            ),
            default => new \App\Services\Ai\FakeSummaryGenerator,
        };
    });

    $this->app->bind(\App\Services\Results\ResultsDataSource::class, \App\Services\Results\EloquentResultsDataSource::class);
    $this->app->bind(\App\Services\Results\DashboardBuilder::class, fn () => new \App\Services\Results\DashboardBuilder(
        (float) config('results.obstacle.medium_ratio'),
        (float) config('results.obstacle.very_high_ratio'),
    ));
    $this->app->bind(\App\Services\Results\ProjectNotesSource::class, \App\Services\Results\EloquentProjectNotesSource::class);

    $this->app->bind(
        \App\Contracts\UploadService::class,
        \App\Services\ImageUploadService::class
    );

    // This prevents failures when creating issues from failed tasks; screenshots are not attached yet.
    $this->app->bind(
        \App\Contracts\FailedTaskIssueCreator::class,
        \App\Services\EloquentFailedTaskIssueCreator::class
    );
}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'response' => TaskResponse::class,
            'issue'    => Issue::class,
            'user'     => User::class, // existing tests attach files to a User; Sanctum tokens use it too
        ]);

        RateLimiter::for('uploads', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });
    }
}