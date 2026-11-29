<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Database\Eloquent\Relations\Relation;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
            $this->app->bind(\App\Services\Ai\SummaryGenerator::class, function () {
        $cfg = config('services.ai');

        $this->app->bind(\App\Services\Results\ResultsDataSource::class, \App\Services\Results\EloquentResultsDataSource::class);
$this->app->bind(\App\Services\Results\DashboardBuilder::class, fn () => new \App\Services\Results\DashboardBuilder(
    (float) config('results.obstacle.medium_ratio'),
    (float) config('results.obstacle.very_high_ratio'),
));

        return match ($cfg['driver']) {
            'gemini' => new \App\Services\Ai\GeminiSummaryGenerator(
                (string) $cfg['key'],
                $cfg['model'],
                $cfg['timeout'],
            ),
            default => new \App\Services\Ai\FakeSummaryGenerator,
        };
    });
        $this->app->bind(\App\Services\Results\ProjectNotesSource::class, \App\Services\Results\EloquentProjectNotesSource::class);
        $this->app->bind(\App\Services\Results\ResultsDataSource::class, \App\Services\Results\FixtureResultsDataSource::class);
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
        'response' => \App\Models\TaskResponse::class,
        'issue'    => \App\Models\Issue::class,
        'user'     => \App\Models\User::class, // existing tests attach files to a User; Sanctum tokens use it too
    ]);

    RateLimiter::for('uploads', function (Request $request) {
        return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
    });
}
}
