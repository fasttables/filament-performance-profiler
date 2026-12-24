<?php

namespace FastTables\PerformanceProfiler\Http\Controllers;

use FastTables\PerformanceProfiler\Measurements\Guide;
use FastTables\PerformanceProfiler\Measurements\MeasurementStore;
use FastTables\PerformanceProfiler\Profiler;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * Receives what the badge measured in the browser and keeps it with the server's half.
 *
 * The stored measurements are read by people and by AI coding agents, so nothing is kept as
 * it arrives: numbers are numbers within limits, and the few strings (the URL, column names,
 * script names) are cut short and stripped of control characters. SQL and file names never
 * come from the browser; they come from the server's own record of the request.
 */
class StoreMeasurementController
{
    public const PATH = '_filament-performance-profiler/measurements';

    private const MAX_BYTES = 32768;

    private const MAX_MS = 600000;

    public function __invoke(Request $request, MeasurementStore $store): Response
    {
        abort_unless(Profiler::storing(), 404);

        // A page of another site must not be able to write here. Browsers send Sec-Fetch-Site
        // on every request, and a JSON body cannot be sent across sites without a preflight.
        abort_if($request->hasHeader('Sec-Fetch-Site') && $request->header('Sec-Fetch-Site') !== 'same-origin', 403);
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > self::MAX_BYTES, 413);

        $ms = ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_MS];
        $count = ['nullable', 'integer', 'min:0', 'max:100000000'];

        $data = Validator::make($request->json()->all(), [
            'kind' => ['required', 'in:page_load,livewire_update'],
            'url' => ['required', 'string', 'max:2000'],
            'rid' => ['nullable', 'string', 'max:24'],
            'total' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_MS],
            'stages' => ['required', 'array'],
            'stages.*' => $ms,
            'boot' => $ms,
            'bytes' => $count,
            'encoded' => $count,
            'queries' => $count,
            'scripts' => ['nullable', 'array', 'max:5'],
            'scripts.*.0' => ['required', 'string', 'max:200'],
            'scripts.*.1' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_MS],
            'counts' => ['required', 'array'],
            'counts.kind' => ['nullable', 'in:table,form,widgets,any'],
            'counts.virtual' => ['nullable', 'boolean'],
            'counts.rows' => $count,
            'counts.total' => $count,
            'counts.visible' => $count,
            'counts.elements' => $count,
            'counts.perRow' => $count,
            'counts.components' => $count,
            'counts.componentsPerRow' => $count,
            'counts.fields' => $count,
            'counts.widgets' => $count,
            'counts.polls' => $count,
            'counts.columns' => ['nullable', 'array', 'max:12'],
            'counts.columns.*.name' => ['required', 'string', 'max:200'],
            'counts.columns.*.elements' => $count,
            'counts.columns.*.components' => $count,
        ])->validate();

        $counts = $data['counts'];
        $stages = [];

        foreach (array_keys(Guide::LABELS) as $stage) {
            if (isset($data['stages'][$stage])) {
                $stages[$stage] = round((float) $data['stages'][$stage], 1);
            }
        }

        // Kept in the order the stages happen.
        $order = ['network', 'server', 'sql', 'php', 'download', 'assets', 'javascript', 'layout'];
        uksort($stages, fn (string $a, string $b): int => array_search($a, $order, true) <=> array_search($b, $order, true));

        $details = $store->pullRequest($data['rid'] ?? null) ?? [];

        $store->save([
            'kind' => $data['kind'],
            'url' => self::clean($data['url'], 300),
            'total_ms' => round((float) $data['total'], 1),
            'stages' => $stages,
            'html_bytes' => (int) ($data['bytes'] ?? 0),
            'transfer_bytes' => (int) ($data['encoded'] ?? 0),
            'page' => [
                'kind' => $counts['kind'] ?? 'any',
                'rows' => (int) ($counts['rows'] ?? 0),
                'rows_total' => (int) ($counts['total'] ?? 0),
                'rows_on_screen' => (int) ($counts['visible'] ?? 0),
                'virtual_rows' => (bool) ($counts['virtual'] ?? false),
                'elements' => (int) ($counts['elements'] ?? 0),
                'elements_per_row' => (int) ($counts['perRow'] ?? 0),
                'components' => (int) ($counts['components'] ?? 0),
                'components_per_row' => (int) ($counts['componentsPerRow'] ?? 0),
                'fields' => (int) ($counts['fields'] ?? 0),
                'widgets' => (int) ($counts['widgets'] ?? 0),
                'polling' => (int) ($counts['polls'] ?? 0),
                'columns' => array_map(fn (array $column): array => [
                    'name' => self::clean($column['name'], 40),
                    'elements' => (int) ($column['elements'] ?? 0),
                    'components' => (int) ($column['components'] ?? 0),
                ], array_values($counts['columns'] ?? [])),
            ],
            'scripts' => array_map(
                fn (array $script): array => ['name' => self::clean($script[0], 80), 'ms' => (int) round((float) $script[1])],
                array_values($data['scripts'] ?? []),
            ),
            'server' => array_filter([
                'queries' => isset($data['queries']) ? (int) $data['queries'] : null,
                'boot_ms' => isset($data['boot']) ? (int) round((float) $data['boot']) : null,
                'slowest' => $details['slowest'] ?? null,
                'repeated' => $details['repeated'] ?? null,
            ], fn (mixed $value): bool => $value !== null),
        ]);

        return response()->noContent();
    }

    /** One line of printable text, cut to $length. */
    private static function clean(string $text, int $length): string
    {
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text);

        return mb_strimwidth(trim((string) preg_replace('/ {2,}/', ' ', $text)), 0, $length, '...');
    }
}
