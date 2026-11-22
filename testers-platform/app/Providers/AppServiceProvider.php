<?php

namespace App\Providers;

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
        $this->app->bind(\App\Services\Results\ProjectNotesSource::class, \App\Services\Results\EloquentProjectNotesSource::class);
        $this->app->bind(\App\Services\Results\ResultsDataSource::class, \App\Services\Results\FixtureResultsDataSource::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
