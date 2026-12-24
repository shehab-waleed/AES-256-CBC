<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\FileCipherService;
use App\Services\FileCipherKeyProvider;
use App\Services\OpenSslAes256CbcFileCipherService;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\TelescopeServiceProvider as LaravelTelescopeServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FileCipherKeyProvider::class);
        $this->app->singleton(FileCipherService::class, OpenSslAes256CbcFileCipherService::class);

        if ($this->app->environment('local') && class_exists(LaravelTelescopeServiceProvider::class)) {
            $this->app->register(LaravelTelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    public function boot(): void
    {
        if ($this->app->environment('local')) {
            $this->logMemoryUsage();
        }
    }

    private function logMemoryUsage(): void
    {
        $memoryAtJobStart = 0;

        Event::listen(JobProcessing::class, function () use (&$memoryAtJobStart): void {
            $memoryAtJobStart = memory_get_usage();
        });

        Event::listen(JobProcessed::class, function (JobProcessed $event) use (&$memoryAtJobStart): void {
            Log::info('Job memory report', [
                'job' => $event->job->resolveName(),
                'memory_used' => round((memory_get_usage() - $memoryAtJobStart) / 1024 / 1024, 2).' MB',
                'peak_memory' => round(memory_get_peak_usage() / 1024 / 1024, 2).' MB',
            ]);
        });
    }
}
