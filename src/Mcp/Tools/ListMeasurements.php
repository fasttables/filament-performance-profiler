<?php

namespace FastTables\PerformanceProfiler\Mcp\Tools;

use FastTables\PerformanceProfiler\Measurements\MeasurementStore;
use FastTables\PerformanceProfiler\Measurements\Report;
use FastTables\PerformanceProfiler\Measurements\Selection;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
#[Description('List the stored measurements, the newest first: id, time, URL, total time and biggest stage. Use it to find the ids of the loads before and after a change, or to see which pages were measured. Use get-measurement for the details of one.')]
class ListMeasurements extends ProfilerTool
{
    public function __construct(private readonly MeasurementStore $store) {}

    protected function result(Request $request): array
    {
        if (($reason = Selection::unavailable()) !== null) {
            throw new InvalidArgumentException($reason);
        }

        $kind = $this->string($request, 'kind');
        $limit = min(50, max(1, (int) ($request->get('limit') ?? 10)));
        $all = $this->store->all(in_array($kind, ['page_load', 'livewire_update'], true) ? $kind : null, $this->string($request, 'url'));

        if ($all === []) {
            throw new InvalidArgumentException(Selection::NONE);
        }

        return [
            'count' => min($limit, count($all)),
            'stored' => count($all),
            'measurements' => array_map(Report::summary(...), array_slice($all, 0, $limit)),
        ];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->description('Only this page, e.g. "/admin/orders".'),
            'kind' => $schema->string()->enum(['page_load', 'livewire_update'])->description('page_load: a full page load. livewire_update: a sort, filter, search or page change without a reload. Default: both.'),
            'limit' => $schema->integer()->description('1 to 50, default 10.'),
        ];
    }
}
