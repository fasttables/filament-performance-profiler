<?php

namespace FastTables\PerformanceProfiler\Console;

use FastTables\PerformanceProfiler\Measurements\Guide;
use Illuminate\Console\Command;

class GuideCommand extends Command
{
    protected $signature = 'filament-profiler:guide {stage? : sql, php, download, javascript, layout, network or assets}';

    protected $description = 'Print the fix guide for a stage of the page load';

    public function handle(): int
    {
        $stage = $this->argument('stage');

        if ($stage === null) {
            foreach (Guide::STAGES as $slug => $title) {
                $this->line(sprintf('  %-11s %s', $slug, $title));
            }

            return self::SUCCESS;
        }

        $guide = Guide::read(strtolower((string) $stage));

        if ($guide === null) {
            $this->components->error('There is no guide for "'.$stage.'". The stages are: '.implode(', ', array_keys(Guide::STAGES)).'.');

            return self::FAILURE;
        }

        $this->line($guide);

        return self::SUCCESS;
    }
}
