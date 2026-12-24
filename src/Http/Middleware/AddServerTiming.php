<?php

namespace FastTables\PerformanceProfiler\Http\Middleware;

use Closure;
use FastTables\PerformanceProfiler\Http\Controllers\StoreMeasurementController;
use FastTables\PerformanceProfiler\Measurements\MeasurementStore;
use FastTables\PerformanceProfiler\Profiler;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the request's timings to a Server-Timing header, which the browser keeps with the page
 * and with every Livewire update (PerformanceResourceTiming.serverTiming).
 *
 * boot: from LARAVEL_START to this middleware. db: the time of all queries. app: the whole
 * request in PHP. repeat: the query that ran most often, when it looks like an N+1 problem,
 * with relation (the lazy-loaded relation) and source (the app's file and line) when known.
 * rid: the id under which the request's slowest and repeated queries are kept, when
 * measurements are stored. The badge sends it back with what the browser measured.
 */
class AddServerTiming
{
    public function __construct(private readonly Profiler $profiler, private readonly MeasurementStore $store) {}

    public function handle(Request $request, Closure $next): Response
    {
        // The badge's own report is not a page to measure.
        if (! Profiler::enabled() || $request->is(StoreMeasurementController::PATH)) {
            return $next($request);
        }

        $this->profiler->reset();
        $start = microtime(true);
        $requestStart = defined('LARAVEL_START') ? (float) LARAVEL_START : $start;

        $response = $next($request);

        $end = microtime(true);
        $queries = $this->profiler->queries();

        $metrics = [
            sprintf('boot;desc="Laravel boot";dur=%.1f', max(0, ($start - $requestStart) * 1000)),
            sprintf('db;desc="%d %s";dur=%.1f', $queries, $queries === 1 ? 'query' : 'queries', $this->profiler->queryMs()),
            sprintf('app;desc="PHP total";dur=%.1f', ($end - $requestStart) * 1000),
        ];

        $threshold = (int) config('filament-performance-profiler.repeated_query_threshold', 10);
        $repeat = Profiler::showsQueries() ? $this->profiler->mostRepeated($threshold) : null;

        if ($repeat !== null) {
            $metrics[] = sprintf('repeat;desc="%dx %s";dur=0', $repeat['count'], self::description($repeat['sql']));

            foreach (['relation', 'source'] as $key) {
                if ($repeat[$key] !== null) {
                    $metrics[] = sprintf('%s;desc="%s";dur=0', $key, self::description($repeat[$key]));
                }
            }
        }

        if (Profiler::storing() && Profiler::showsQueries() && $this->mayBeMeasured($request, $response)) {
            $id = MeasurementStore::newId();
            $metrics[] = sprintf('rid;desc="%s";dur=0', $id);
            $this->store->putRequest($id, [
                'slowest' => array_map(
                    fn (array $query): array => ['sql' => self::description($query['sql'], 300), 'ms' => round($query['ms'], 1), 'source' => $query['source']],
                    $this->profiler->slowest(),
                ),
                'repeated' => array_map(
                    fn (array $query): array => [...$query, 'sql' => self::description($query['sql'], 300)],
                    $this->profiler->repeated($threshold),
                ),
            ]);
        }

        $existing = $response->headers->get('Server-Timing');
        $response->headers->set('Server-Timing', ($existing ? $existing.', ' : '').implode(', ', $metrics));

        return $response;
    }

    /** Only pages and Livewire updates reach the badge: nothing is kept for other requests. */
    private function mayBeMeasured(Request $request, Response $response): bool
    {
        if ($request->hasHeader('X-Livewire')) {
            return true;
        }

        return $request->isMethod('GET') && str_contains((string) $response->headers->get('Content-Type'), 'text/html');
    }

    /** A header-safe, short copy of a SQL statement. */
    public static function description(string $sql, int $length = 160): string
    {
        $safe = (string) preg_replace('/[^\x20-\x7E]/', '', str_replace(['"', '\\', "\n", "\r", "\t"], ["'", '', ' ', ' ', ' '], $sql));
        $flat = (string) preg_replace('/ {2,}/', ' ', $safe);

        return mb_strimwidth(trim($flat), 0, $length, '...');
    }
}
