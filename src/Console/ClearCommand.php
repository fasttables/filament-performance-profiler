<?php

namespace FastTables\PerformanceProfiler\Console;

use FastTables\PerformanceProfiler\Measurements\MeasurementStore;
use Illuminate\Console\Command;

class ClearCommand extends Command
{
    protected $signature = 'filament-profiler:clear';

    protected $description = 'Delete the stored measurements';

    public function handle(MeasurementStore $store): int
    {
        $this->components->info($store->clear().' files deleted.');

        return self::SUCCESS;
    }
}
