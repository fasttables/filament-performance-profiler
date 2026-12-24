<?php

namespace FastTables\PerformanceProfiler\Measurements;

/**
 * Measurements as the Artisan commands and the MCP tools return them.
 */
class Report
{
    /** A change smaller than this share of the total (and than 100 ms) is not a result. */
    private const NOISE = 0.10;

    /**
     * One line of a list.
     *
     * @param  array<string, mixed>  $m
     * @return array<string, mixed>
     */
    public static function summary(array $m): array
    {
        return [
            'id' => $m['id'] ?? null,
            'at' => $m['at'] ?? null,
            'kind' => $m['kind'] ?? null,
            'url' => $m['url'] ?? null,
            'total_ms' => (int) round((float) ($m['total_ms'] ?? 0)),
            'biggest_stage' => Diagnosis::biggestStage($m),
            'rows' => $m['page']['rows'] ?? 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  list<array<string, mixed>>  $earlier  Earlier loads of the same URL, the newest first.
     * @return array<string, mixed>
     */
    public static function full(array $m, array $earlier = []): array
    {
        $total = (float) ($m['total_ms'] ?? 0);
        $biggest = Diagnosis::biggestStage($m);
        $stages = [];

        foreach ((array) ($m['stages'] ?? []) as $stage => $ms) {
            $stages[] = [
                'stage' => $stage,
                'label' => Guide::LABELS[$stage] ?? $stage,
                'ms' => (int) round((float) $ms),
                'share_percent' => $total > 0 ? (int) round((float) $ms / $total * 100) : 0,
            ];
        }

        $bytes = (int) ($m['html_bytes'] ?? 0);
        $sent = (int) ($m['transfer_bytes'] ?? 0);

        return [
            ...self::summary($m),
            'rating' => $total < Diagnosis::FAST_MS ? 'fast' : ($total < 3000 ? 'ok' : 'slow'),
            'stages' => $stages,
            'html' => [
                'bytes' => $bytes,
                'transfer_bytes' => $sent,
                'compressed' => $bytes > 0 && $sent > 0 ? $sent / $bytes <= 0.9 : null,
            ],
            'page' => $m['page'] ?? [],
            'longest_scripts' => $m['scripts'] ?? [],
            'server' => $m['server'] ?? [],
            'findings' => Diagnosis::findings($m),
            'next_step' => $biggest === null
                ? 'The page is ready within a second. There is no stage worth fixing.'
                : sprintf(
                    'The biggest stage is %s. Read its fix guide (stage "%s"), make one change, load the page again and compare.',
                    Guide::LABELS[$biggest] ?? $biggest,
                    Guide::slug($biggest),
                ),
            'earlier_loads_of_this_url' => array_map(
                fn (array $e): array => ['id' => $e['id'] ?? null, 'at' => $e['at'] ?? null, 'total_ms' => (int) round((float) ($e['total_ms'] ?? 0))],
                array_slice($earlier, 0, 5),
            ),
        ];
    }

    /**
     * The medians of two groups of measurements, and the difference.
     *
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     * @return array<string, mixed>
     */
    public static function compare(array $before, array $after): array
    {
        $median = function (array $group, callable $value): ?float {
            $values = array_values(array_filter(array_map($value, $group), 'is_numeric'));
            sort($values);
            $n = count($values);

            return $n === 0 ? null : ($n % 2 ? (float) $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2);
        };
        $pair = function (callable $value) use ($median, $before, $after): array {
            $b = $median($before, $value);
            $a = $median($after, $value);

            return [
                'before' => $b === null ? null : (int) round($b),
                'after' => $a === null ? null : (int) round($a),
                'change' => $b === null || $a === null ? null : (int) round($a - $b),
            ];
        };

        $total = $pair(fn (array $m) => $m['total_ms'] ?? null);
        $stages = [];
        $names = array_unique(array_merge(...array_map(fn (array $m): array => array_keys((array) ($m['stages'] ?? [])), [...$before, ...$after])));

        foreach ($names as $stage) {
            $stages[] = ['stage' => $stage, 'label' => Guide::LABELS[$stage] ?? $stage, ...self::ms($pair(fn (array $m) => $m['stages'][$stage] ?? null))];
        }

        $change = $total['change'] ?? 0;
        $base = max(1, (int) $total['before']);
        $clear = abs($change) >= 100 && abs($change) / $base >= self::NOISE;
        $single = count($before) < 3 || count($after) < 3;

        return [
            'url' => $after[0]['url'] ?? null,
            'runs' => ['before' => count($before), 'after' => count($after)],
            'total' => [...self::ms($total), 'change_percent' => (int) round($change / $base * 100)],
            'stages' => $stages,
            'page' => [
                'queries' => $pair(fn (array $m) => $m['server']['queries'] ?? null),
                'html_bytes' => $pair(fn (array $m) => $m['html_bytes'] ?? null),
                'rows' => $pair(fn (array $m) => $m['page']['rows'] ?? null),
                'elements' => $pair(fn (array $m) => $m['page']['elements'] ?? null),
                'alpine_components' => $pair(fn (array $m) => $m['page']['components'] ?? null),
            ],
            'verdict' => ! $clear ? 'no clear change' : ($change < 0 ? 'faster' : 'slower'),
            'note' => ! $clear
                ? 'The difference is within the normal variation between two loads of the same page (under 10% or under 100 ms). Do not report it as an improvement.'
                : ($single
                    ? 'This compares fewer than three loads on a side. Timings vary from load to load: load the page three times before and after, and compare the medians.'
                    : 'Medians of three or more loads on each side.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $report  The result of full().
     */
    public static function text(array $report): string
    {
        $lines = [
            sprintf('%s  %s  %s', $report['id'], $report['kind'] === 'page_load' ? 'Page load' : 'Livewire update', $report['url']),
            sprintf('Ready after %s (%s)', self::duration($report['total_ms']), $report['rating']),
            '',
        ];

        foreach ($report['stages'] as $stage) {
            $lines[] = sprintf('  %-17s %9s  %3d%%', $stage['label'], self::duration($stage['ms']), $stage['share_percent']);
        }

        $page = $report['page'];
        $lines[] = '';
        $lines[] = sprintf('  HTML %s%s', Diagnosis::bytes((int) $report['html']['bytes']), $report['html']['compressed'] === false ? ', not compressed' : '');

        if (($page['rows'] ?? 0) > 0) {
            $lines[] = sprintf('  Rows %d in the page, %d on screen%s', $page['rows'], $page['rows_on_screen'] ?? 0, ($page['virtual_rows'] ?? false) ? sprintf(' (virtual rows, %d in total)', $page['rows_total'] ?? 0) : '');
        }

        $lines[] = sprintf('  DOM elements %d, Alpine components %d', $page['elements'] ?? 0, $page['components'] ?? 0);

        if (isset($report['server']['queries'])) {
            $lines[] = sprintf('  Queries %d', $report['server']['queries']);
        }

        if ($report['findings'] !== []) {
            $lines[] = '';
            $lines[] = 'Findings';

            foreach ($report['findings'] as $finding) {
                $lines[] = sprintf('  [%s] %s', $finding['code'], $finding['detail']);
            }
        }

        $lines[] = '';
        $lines[] = $report['next_step'];

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $comparison  The result of compare().
     */
    public static function compareText(array $comparison): string
    {
        $row = fn (string $label, array $pair, callable $format): string => sprintf(
            '  %-17s %10s  ->  %10s  %s',
            $label,
            $pair['before'] === null ? '-' : $format($pair['before']),
            $pair['after'] === null ? '-' : $format($pair['after']),
            $pair['change'] === null || $pair['change'] === 0 ? '' : ($pair['change'] > 0 ? '+' : '-').$format(abs($pair['change'])),
        );
        $ms = fn (array $pair): array => ['before' => $pair['before_ms'], 'after' => $pair['after_ms'], 'change' => $pair['change_ms']];
        $duration = fn (int $value): string => self::duration($value);
        $number = fn (int $value): string => number_format($value);

        $lines = [
            sprintf('%s  (%d before, %d after)', $comparison['url'], $comparison['runs']['before'], $comparison['runs']['after']),
            '',
            $row('Ready after', $ms($comparison['total']), $duration).sprintf('  (%+d%%)', $comparison['total']['change_percent']),
        ];

        foreach ($comparison['stages'] as $stage) {
            $lines[] = $row($stage['label'], $ms($stage), $duration);
        }

        $lines[] = '';
        $lines[] = $row('Queries', $comparison['page']['queries'], $number);
        $lines[] = $row('HTML', $comparison['page']['html_bytes'], fn (int $value): string => Diagnosis::bytes($value));
        $lines[] = $row('Rows', $comparison['page']['rows'], $number);
        $lines[] = $row('DOM elements', $comparison['page']['elements'], $number);
        $lines[] = $row('Alpine components', $comparison['page']['alpine_components'], $number);
        $lines[] = '';
        $lines[] = ucfirst($comparison['verdict']).'. '.$comparison['note'];

        return implode("\n", $lines);
    }

    public static function duration(int|float $ms): string
    {
        return $ms >= 1000 ? sprintf('%.1f s', $ms / 1000) : sprintf('%d ms', round($ms));
    }

    /**
     * @param  array{before: ?int, after: ?int, change: ?int}  $pair
     * @return array{before_ms: ?int, after_ms: ?int, change_ms: ?int}
     */
    private static function ms(array $pair): array
    {
        return ['before_ms' => $pair['before'], 'after_ms' => $pair['after'], 'change_ms' => $pair['change']];
    }
}
