<?php

namespace FastTables\PerformanceProfiler\Measurements;

/**
 * What a measurement says, as findings with a fixed code each.
 *
 * The codes are the headings of the fix guides (resources/guides), so a person or an AI
 * coding agent can go from a finding to its fix.
 */
class Diagnosis
{
    /** A page that is ready within a second has no stage worth fixing. */
    public const FAST_MS = 1000;

    /** @param  array<string, mixed>  $m */
    public static function biggestStage(array $m): ?string
    {
        $stages = array_filter((array) ($m['stages'] ?? []), 'is_numeric');

        if ($stages === [] || ($m['total_ms'] ?? 0) < self::FAST_MS) {
            return null;
        }

        arsort($stages);

        return (string) array_key_first($stages);
    }

    /**
     * @param  array<string, mixed>  $m
     * @return list<array{code: string, stage: string, detail: string}>
     */
    public static function findings(array $m): array
    {
        $page = (array) ($m['page'] ?? []);
        $server = (array) ($m['server'] ?? []);
        $stages = (array) ($m['stages'] ?? []);
        $rows = (int) ($page['rows'] ?? 0);
        $virtual = (bool) ($page['virtual_rows'] ?? false);
        $bytes = (int) ($m['html_bytes'] ?? 0);
        $sent = (int) ($m['transfer_bytes'] ?? 0);
        $browserMs = (float) ($stages['javascript'] ?? 0) + (float) ($stages['layout'] ?? 0);
        $manyRows = (int) config('filament-performance-profiler.many_rows', 300);
        $slowBrowserMs = (int) config('filament-performance-profiler.slow_browser_ms', 3000);
        $findings = [];
        $add = function (string $code, string $stage, string $detail) use (&$findings): void {
            $findings[] = ['code' => $code, 'stage' => $stage, 'detail' => $detail];
        };

        if (($m['total_ms'] ?? 0) < self::FAST_MS) {
            $add('fast-page', 'none', sprintf('Ready after %d ms. Nothing to fix on this page.', $m['total_ms'] ?? 0));
        }

        if (isset($stages['server'])) {
            $add('no-server-timing', 'php', 'The response had no Server-Timing header, so SQL and PHP are not split. A proxy or cache in front of the app may remove it.');
        }

        foreach ((array) ($server['repeated'] ?? []) as $query) {
            $where = array_filter([$query['relation'] ?? null, $query['source'] ?? null]);
            $add('n-plus-one', 'sql', sprintf(
                'The same query ran %d times%s: %s',
                $query['count'] ?? 0,
                $where === [] ? '' : ' ('.implode(', ', $where).')',
                $query['sql'] ?? '',
            ));
        }

        if (($server['repeated'] ?? []) === [] && $rows >= 20 && ($server['queries'] ?? 0) >= $rows) {
            $add('n-plus-one', 'sql', sprintf('%d queries for %d rows: about one query for each row.', $server['queries'], $rows));
        }

        foreach ((array) ($server['slowest'] ?? []) as $query) {
            if (($query['ms'] ?? 0) >= (float) config('filament-performance-profiler.slow_query_ms', 100)) {
                $add('slow-query', 'sql', sprintf(
                    '%d ms%s: %s',
                    $query['ms'],
                    isset($query['source']) ? ' (from '.$query['source'].')' : '',
                    $query['sql'] ?? '',
                ));
            }
        }

        if (($server['boot_ms'] ?? 0) >= 150) {
            $add('slow-boot', 'php', sprintf('Laravel took %d ms to boot, before the page started to render.', $server['boot_ms']));
        }

        if (($page['polling'] ?? 0) >= 3) {
            $add('polling', 'php', sprintf('%d components poll the server on a timer.', $page['polling']));
        }

        if ($bytes > 102400 && $sent > 0 && $sent / $bytes > 0.9) {
            $add('uncompressed-html', 'download', sprintf('The HTML (%s) arrived without gzip or Brotli compression.', self::bytes($bytes)));
        }

        if ($bytes >= 1048576) {
            $add('large-html', 'download', sprintf(
                'The HTML is %s%s.',
                self::bytes($bytes),
                $rows >= 20 ? sprintf(', about %s for each of the %d rows', self::bytes((int) ($bytes / $rows)), $rows) : '',
            ));
        }

        if (! $virtual && ($rows >= $manyRows || ($browserMs >= $slowBrowserMs && $rows >= 100))) {
            $add('many-rows', 'javascript', sprintf(
                '%d rows are in the page and %d are on screen. JavaScript and layout time grow faster than the row count.',
                $rows,
                $page['rows_on_screen'] ?? 0,
            ));
        }

        if ($rows >= 50 && ($page['components_per_row'] ?? 0) >= 2) {
            $add('components-per-row', 'javascript', sprintf(
                'Each row starts %d Alpine components (%d in the page).',
                $page['components_per_row'],
                $page['components'] ?? 0,
            ));
        }

        if ($rows >= 50 && ($page['elements_per_row'] ?? 0) >= 60) {
            $heaviest = ((array) ($page['columns'] ?? []))[0] ?? null;
            $add('heavy-rows', 'layout', sprintf(
                'Each row is %d elements (%d in the page)%s.',
                $page['elements_per_row'],
                $page['elements'] ?? 0,
                is_array($heaviest) ? sprintf('; the "%s" column adds %d of them', $heaviest['name'] ?? '', $heaviest['elements'] ?? 0) : '',
            ));
        }

        if (($page['kind'] ?? null) === 'form' && ($page['components'] ?? 0) >= 150) {
            $add('heavy-form', 'javascript', sprintf('The form has %d fields and starts %d Alpine components.', $page['fields'] ?? 0, $page['components']));
        }

        return $findings;
    }

    public static function bytes(int $bytes): string
    {
        return $bytes >= 1048576
            ? sprintf('%.1f MB', $bytes / 1048576)
            : sprintf('%d KB', max(1, (int) round($bytes / 1024)));
    }
}
