<?php

namespace FastTables\PerformanceProfiler\Console;

use FastTables\PerformanceProfiler\Measurements\MeasurementStore;
use FastTables\PerformanceProfiler\Measurements\Report;
use FastTables\PerformanceProfiler\Measurements\Selection;
use Illuminate\Console\Command;

class ListCommand extends Command
{
    protected $signature = 'filament-profiler:list
        {--url= : Only this page, e.g. /admin/orders}
        {--kind= : page_load or livewire_update}
        {--limit=10 : How many, the newest first}
        {--json : Print JSON}';

    protected $description = 'List the measurements the profiler badge stored';

    public function handle(MeasurementStore $store): int
    {
        if (($reason = Selection::unavailable()) !== null) {
            $this->components->error($reason);

            return self::FAILURE;
        }

        $kind = in_array($this->option('kind'), ['page_load', 'livewire_update'], true) ? $this->option('kind') : null;
        $list = array_map(
            Report::summary(...),
            array_slice($store->all($kind, $this->option('url')), 0, max(1, (int) $this->option('limit'))),
        );

        if ($this->option('json')) {
            $this->line((string) json_encode(['count' => count($list), 'measurements' => $list], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        if ($list === []) {
            $this->components->warn(Selection::NONE);

            return self::SUCCESS;
        }

        $this->table(['Id', 'At', 'Kind', 'URL', 'Ready after', 'Biggest stage', 'Rows'], array_map(fn (array $m): array => [
            $m['id'], $m['at'], $m['kind'], $m['url'], Report::duration($m['total_ms']), $m['biggest_stage'] ?? '-', $m['rows'],
        ], $list));

        return self::SUCCESS;
    }
}
