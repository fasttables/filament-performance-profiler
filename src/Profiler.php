<?php

namespace FastTables\PerformanceProfiler;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Pipeline\Pipeline;

/**
 * Whether the profiler runs, and the queries of the current request.
 *
 * One instance per application. The middleware resets it at the start of each request, so
 * long-running servers (Octane, queue workers) do not add up queries across requests.
 */
class Profiler
{
    private int $queries = 0;

    private float $queryMs = 0.0;

    /** @var array<string, int> */
    private array $repeats = [];

    /** @var array<string, array{relation: ?string, source: ?string}> */
    private array $origins = [];

    public static function enabled(): bool
    {
        $setting = config('filament-performance-profiler.enabled');

        if ($setting === null || $setting === '') {
            return app()->environment('local');
        }

        return filter_var($setting, FILTER_VALIDATE_BOOL);
    }

    public function reset(): void
    {
        $this->queries = 0;
        $this->queryMs = 0.0;
        $this->repeats = [];
        $this->origins = [];
    }

    public function recordQuery(string $sql, float $ms): void
    {
        $this->queries++;
        $this->queryMs += $ms;
        $this->repeats[$sql] = ($this->repeats[$sql] ?? 0) + 1;

        // One backtrace per repeated statement, on its second run: enough to name the place,
        // and too few to change the timings.
        if ($this->repeats[$sql] === 2) {
            $this->origins[$sql] = self::origin(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 80));
        }
    }

    public function queries(): int
    {
        return $this->queries;
    }

    public function queryMs(): float
    {
        return $this->queryMs;
    }

    /**
     * The query that ran most often, if it ran at least $threshold times.
     *
     * @return array{sql: string, count: int, relation: ?string, source: ?string}|null
     */
    public function mostRepeated(int $threshold): ?array
    {
        if ($this->repeats === []) {
            return null;
        }

        $count = max($this->repeats);

        if ($count < $threshold) {
            return null;
        }

        $sql = (string) array_search($count, $this->repeats, true);

        return ['sql' => $sql, 'count' => $count, ...($this->origins[$sql] ?? ['relation' => null, 'source' => null])];
    }

    /**
     * Where a query came from: the lazy-loaded relation ("Product::supplier") and the first
     * line of the app's own code ("app/Filament/Resources/ProductResource.php:41").
     *
     * @param  list<array<string, mixed>>  $trace
     * @return array{relation: ?string, source: ?string}
     */
    public static function origin(array $trace): array
    {
        $relation = null;
        $source = null;
        $vendor = DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR;
        $skip = [__DIR__, storage_path(), public_path()];

        foreach ($trace as $frame) {
            $class = $frame['class'] ?? null;

            // Past the route's middleware there is only the framework and the app's middleware.
            if ($class === Pipeline::class) {
                break;
            }

            if ($relation === null && $class === Model::class && ($frame['function'] ?? '') === 'getRelationshipFromMethod'
                && is_string($frame['args'][0] ?? null) && is_object($frame['object'] ?? null)) {
                $relation = class_basename($frame['object']).'::'.$frame['args'][0];
            }

            $file = $frame['file'] ?? null;

            if ($source !== null || ! is_string($file) || str_contains($file, $vendor)) {
                continue;
            }

            foreach ($skip as $path) {
                if (str_starts_with($file, $path)) {
                    continue 2;
                }
            }

            $source = self::relativePath($file).':'.($frame['line'] ?? 0);
        }

        return ['relation' => $relation, 'source' => $source];
    }

    private static function relativePath(string $file): string
    {
        // In a package's workbench the app lives inside vendor: the project is the folder above it.
        $project = strstr(base_path(), DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR, true);

        foreach ([base_path(), (string) $project, (string) getcwd()] as $root) {
            if ($root !== '' && str_starts_with($file, $root.DIRECTORY_SEPARATOR)) {
                return str_replace('\\', '/', substr($file, strlen($root) + 1));
            }
        }

        return str_replace('\\', '/', $file);
    }
}
