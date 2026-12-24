<?php

namespace FastTables\PerformanceProfiler\Measurements;

use FastTables\PerformanceProfiler\Profiler;
use InvalidArgumentException;

/**
 * Which measurements a command or an MCP tool means. Every failure is a sentence that says
 * what to do next, because the reader is often an AI coding agent that acts on it.
 */
class Selection
{
    public const NONE = 'No measurement is stored yet. Open the page in a browser (Chrome or Edge split JavaScript from layout), wait until the profiler badge shows a time, then try again.';

    public function __construct(private readonly MeasurementStore $store) {}

    /** The reason nothing can be read, or null. */
    public static function unavailable(): ?string
    {
        if (! Profiler::enabled()) {
            return 'The profiler is off. It runs when APP_ENV is "local", or when FILAMENT_PROFILER_ENABLED=true.';
        }

        if (! Profiler::storing()) {
            return 'Measurements are not stored. Storing is on when APP_ENV is "local", or when FILAMENT_PROFILER_STORE=true.';
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function one(?string $id = null, ?string $url = null): array
    {
        $this->available();

        if ($id !== null && $id !== '') {
            return $this->store->find($id) ?? throw new InvalidArgumentException("There is no measurement \"{$id}\". List the stored measurements to see their ids.");
        }

        return $this->store->latest('page_load', $url) ?? throw new InvalidArgumentException(
            $url === null ? self::NONE : "No page load of \"{$url}\" is stored. ".self::NONE,
        );
    }

    /**
     * Earlier page loads of the same URL, the newest first.
     *
     * @param  array<string, mixed>  $measurement
     * @return list<array<string, mixed>>
     */
    public function earlier(array $measurement): array
    {
        return array_values(array_filter(
            $this->store->all('page_load', (string) ($measurement['url'] ?? '')),
            fn (array $other): bool => ($other['id'] ?? '') < ($measurement['id'] ?? ''),
        ));
    }

    /**
     * The two sides of a comparison. Without ids: the latest page load against the load of
     * the same URL before it.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     *
     * @throws InvalidArgumentException
     */
    public function sides(?string $before = null, ?string $after = null, ?string $url = null): array
    {
        $this->available();

        if (($before ?? '') !== '' && ($after ?? '') !== '') {
            return [$this->group((string) $before), $this->group((string) $after)];
        }

        if (($before ?? '') !== '' || ($after ?? '') !== '') {
            throw new InvalidArgumentException('Give both sides ("before" and "after"), or neither to compare the latest page load with the one before it.');
        }

        $latest = $this->one(null, $url);
        $previous = $this->earlier($latest)[0] ?? throw new InvalidArgumentException(
            "Only one page load of \"{$latest['url']}\" is stored. Load the page again after your change, then compare.",
        );

        return [[$previous], [$latest]];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function group(string $ids): array
    {
        $group = [];

        foreach (array_filter(array_map('trim', explode(',', $ids))) as $id) {
            $group[] = $this->one($id);
        }

        return $group;
    }

    private function available(): void
    {
        if (($reason = self::unavailable()) !== null) {
            throw new InvalidArgumentException($reason);
        }
    }
}
