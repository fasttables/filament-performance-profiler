<?php

namespace FastTables\PerformanceProfiler\Console;

use FastTables\PerformanceProfiler\Measurements\Report;
use FastTables\PerformanceProfiler\Measurements\Selection;
use Illuminate\Console\Command;
use InvalidArgumentException;

class CompareCommand extends Command
{
    protected $signature = 'filament-profiler:compare
        {before? : Measurement ids from before the change, comma-separated}
        {after? : Measurement ids from after the change, comma-separated}
        {--url= : Without ids: the last two page loads of this page}
        {--json : Print JSON}';

    protected $description = 'Compare measurements from before and after a change (medians when a side has several)';

    public function handle(Selection $selection): int
    {
        try {
            [$before, $after] = $selection->sides($this->argument('before'), $this->argument('after'), $this->option('url'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $comparison = Report::compare($before, $after);

        $this->line($this->option('json')
            ? (string) json_encode($comparison, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
            : Report::compareText($comparison));

        return self::SUCCESS;
    }
}
