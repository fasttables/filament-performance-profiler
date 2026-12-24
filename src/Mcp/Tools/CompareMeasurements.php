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
#[Description('Compare page loads from before and after a code change: total and per-stage times, queries, HTML size, rows, DOM elements and Alpine components, with a verdict (faster, slower or no clear change). Without arguments it compares the latest page load with the load of the same URL before it. Give several ids on each side to compare medians, which is more reliable. Use it before you tell the user a change helped.')]
class CompareMeasurements extends ProfilerTool
{
    public function __construct(private readonly Selection $selection) {}

    protected function result(Request $request): array
    {
        [$before, $after] = $this->selection->sides(
            $this->string($request, 'before'),
            $this->string($request, 'after'),
            $this->string($request, 'url'),
        );

        return Report::compare($before, $after);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'before' => $schema->string()->description('Measurement ids from before the change, comma-separated, e.g. "mjk3x9a2b7q,mjk3xb41c0d". Give "after" too.'),
            'after' => $schema->string()->description('Measurement ids from after the change, comma-separated.'),
            'url' => $schema->string()->description('Without ids: compare the last two page loads of this page, e.g. "/admin/orders".'),
        ];
    }
}
