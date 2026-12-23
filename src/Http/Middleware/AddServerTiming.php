<?php

namespace FastTables\PerformanceProfiler\Http\Middleware;

use Closure;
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
 */
class AddServerTiming
{
    public function __construct(private readonly Profiler $profiler) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Profiler::enabled()) {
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

        $repeat = filter_var(config('filament-performance-profiler.show_queries', true), FILTER_VALIDATE_BOOL)
            ? $this->profiler->mostRepeated((int) config('filament-performance-profiler.repeated_query_threshold', 10))
            : null;

        if ($repeat !== null) {
            $metrics[] = sprintf('repeat;desc="%dx %s";dur=0', $repeat['count'], self::description($repeat['sql']));

            foreach (['relation', 'source'] as $key) {
                if ($repeat[$key] !== null) {
                    $metrics[] = sprintf('%s;desc="%s";dur=0', $key, self::description($repeat[$key]));
                }
            }
        }

        $existing = $response->headers->get('Server-Timing');
        $response->headers->set('Server-Timing', ($existing ? $existing.', ' : '').implode(', ', $metrics));

        return $response;
    }

    /** A header-safe, short copy of a SQL statement. */
    public static function description(string $sql): string
    {
        $safe = (string) preg_replace('/[^\x20-\x7E]/', '', str_replace(['"', '\\', "\n", "\r", "\t"], ["'", '', ' ', ' ', ' '], $sql));
        $flat = (string) preg_replace('/ {2,}/', ' ', $safe);

        return mb_strimwidth(trim($flat), 0, 160, '...');
    }
}
