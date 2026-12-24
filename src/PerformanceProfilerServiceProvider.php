<?php

namespace FastTables\PerformanceProfiler;

use FastTables\PerformanceProfiler\Http\Controllers\StoreMeasurementController;
use FastTables\PerformanceProfiler\Http\Middleware\AddServerTiming;
use FastTables\PerformanceProfiler\Mcp\ProfilerServer;
use FastTables\PerformanceProfiler\Measurements\MeasurementStore;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class PerformanceProfilerServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('filament-performance-profiler')
            ->hasConfigFile()
            ->hasViews()
            ->hasCommands([
                Console\ListCommand::class,
                Console\ShowCommand::class,
                Console\CompareCommand::class,
                Console\GuideCommand::class,
                Console\ClearCommand::class,
            ]);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(Profiler::class);
        $this->app->singleton(MeasurementStore::class);
    }

    public function packageBooted(): void
    {
        // Every request, including Livewire updates: Filament panels do not use the "web" group.
        // The middleware does nothing when the profiler is off.
        if ($this->app->bound(Kernel::class)) {
            $kernel = $this->app->make(Kernel::class);

            if ($kernel instanceof HttpKernel) {
                $kernel->pushMiddleware(AddServerTiming::class);
            }
        }

        if (! Profiler::enabled()) {
            return;
        }

        if (Profiler::storing()) {
            $this->storeMeasurements();
        }

        DB::listen(function (QueryExecuted $query): void {
            $this->app->make(Profiler::class)->recordQuery($query->sql, (float) $query->time);
        });

        /** @var view-string $badge */
        $badge = 'filament-performance-profiler::badge';

        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            fn (): string => Profiler::enabled() ? view($badge, [
                'settings' => [
                    'rowSelector' => (string) config('filament-performance-profiler.row_selector', '.fi-ta-row'),
                    'manyRows' => (int) config('filament-performance-profiler.many_rows', 300),
                    'slowBrowserMs' => (int) config('filament-performance-profiler.slow_browser_ms', 3000),
                    'suggestVirtualRows' => (bool) config('filament-performance-profiler.suggest_virtual_rows', true),
                    'guideUrl' => rtrim((string) config('filament-performance-profiler.guide_url', 'https://fasttables.com/profiler/fix'), '/'),
                    'storeUrl' => Profiler::storing() ? '/'.StoreMeasurementController::PATH : null,
                ],
            ])->render() : '',
        );
    }

    /**
     * The badge reports each measurement to this app, and the Artisan commands and the MCP
     * server read them back. No session and no "web" group: the route keeps no state.
     */
    private function storeMeasurements(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::post(StoreMeasurementController::PATH, StoreMeasurementController::class)
                ->middleware('throttle:240,1')
                ->name('filament-performance-profiler.measurements.store');
        }

        // laravel/mcp is optional: `php artisan mcp:start filament-profiler`.
        if (class_exists(Mcp::class)) {
            Mcp::local('filament-profiler', ProfilerServer::class);
        }
    }
}
