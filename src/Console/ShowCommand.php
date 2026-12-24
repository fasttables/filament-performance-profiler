<?php

namespace FastTables\PerformanceProfiler\Console;

use FastTables\PerformanceProfiler\Measurements\Report;
use FastTables\PerformanceProfiler\Measurements\Selection;
use Illuminate\Console\Command;
use InvalidArgumentException;

class ShowCommand extends Command
{
    protected $signature = 'filament-profiler:show
        {id? : A measurement id. Default: the latest page load}
        {--url= : The latest page load of this page, e.g. /admin/orders}
        {--json : Print JSON}';

    protected $description = 'Show one measurement: the stages, the page, the queries and the findings';

    public function handle(Selection $selection): int
    {
        try {
            $measurement = $selection->one($this->argument('id'), $this->option('url'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $report = Report::full($measurement, $measurement['kind'] === 'page_load' ? $selection->earlier($measurement) : []);

        $this->line($this->option('json')
            ? (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
            : Report::text($report));

        return self::SUCCESS;
    }
}
