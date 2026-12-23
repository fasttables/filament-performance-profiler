<?php

namespace FastTables\PerformanceProfiler;

use FastTables\PerformanceProfiler\Http\Middleware\AddServerTiming;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class PerformanceProfilerServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('filament-performance-profiler')
            ->hasConfigFile()
            ->hasViews();
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(Profiler::class);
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
                ],
            ])->render() : '',
        );
    }
}
