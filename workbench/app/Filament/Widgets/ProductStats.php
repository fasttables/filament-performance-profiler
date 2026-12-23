<?php

namespace Workbench\App\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Workbench\App\Models\Product;

/** A polling widget, so the profiler has a dashboard to report on. */
class ProductStats extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        return [
            Stat::make('Products', Product::query()->count()),
            Stat::make('Active', Product::query()->where('status', 'active')->count()),
            Stat::make('Out of stock', Product::query()->where('stock', 0)->count()),
        ];
    }
}
