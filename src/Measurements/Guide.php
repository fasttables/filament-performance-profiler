<?php

namespace FastTables\PerformanceProfiler\Measurements;

/**
 * The fix guides that ship with the package (resources/guides), one for each stage.
 *
 * They are files in the package, not pages fetched from a website: they match the installed
 * version, work offline, and an AI coding agent reads text that came with the code.
 */
class Guide
{
    /** Stage => title. "server" is PHP and SQL together, when the response had no Server-Timing header. */
    public const STAGES = [
        'sql' => 'SQL',
        'php' => 'PHP',
        'download' => 'Download',
        'javascript' => 'JavaScript',
        'layout' => 'Style and layout',
        'network' => 'Network',
        'assets' => 'Assets',
    ];

    public const LABELS = self::STAGES + ['server' => 'Server'];

    public static function slug(string $stage): string
    {
        return $stage === 'server' ? 'php' : $stage;
    }

    public static function exists(string $stage): bool
    {
        return isset(self::STAGES[self::slug($stage)]);
    }

    public static function read(string $stage): ?string
    {
        if (! self::exists($stage)) {
            return null;
        }

        $text = @file_get_contents(dirname(__DIR__, 2).'/resources/guides/'.self::slug($stage).'.md');

        return $text === false ? null : $text;
    }

    /** The longer guide on the web, with measurements and screenshots. Null when the links are off. */
    public static function url(string $stage): ?string
    {
        $base = config('filament-performance-profiler.guide_url', 'https://fasttables.com/profiler/fix');

        return is_string($base) && $base !== '' && self::exists($stage)
            ? rtrim($base, '/').'/'.self::slug($stage)
            : null;
    }
}
