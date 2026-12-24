<?php

namespace FastTables\PerformanceProfiler\Mcp\Tools;

use FastTables\PerformanceProfiler\Measurements\Report;
use FastTables\PerformanceProfiler\Measurements\Selection;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
#[Description('Read one measurement of a page load in full: the time of each stage (SQL, PHP, download, JavaScript, style and layout) with its share, the rows, DOM elements and Alpine components in the page, the cost of each table column, the slowest and the repeated (N+1) queries with the line of app code, and findings with a fix-guide code each. Without arguments it returns the latest page load. Start here when a Filament page is slow.')]
class GetMeasurement extends ProfilerTool
{
    public function __construct(private readonly Selection $selection) {}

    protected function result(Request $request): array
    {
        $measurement = $this->selection->one($this->string($request, 'id'), $this->string($request, 'url'));

        return Report::full($measurement, $measurement['kind'] === 'page_load' ? $this->selection->earlier($measurement) : []);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('A measurement id from list-measurements. Leave out for the latest page load.'),
            'url' => $schema->string()->description('The latest page load of this page, e.g. "/admin/orders". Ignored when "id" is given.'),
        ];
    }
}
