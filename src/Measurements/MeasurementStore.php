<?php

namespace FastTables\PerformanceProfiler\Measurements;

use Illuminate\Support\Str;

/**
 * The last measurements, one JSON file each, in storage/app/filament-performance-profiler.
 *
 * Files, not a database table or the cache: no migration, nothing to configure, and the
 * measurements survive `cache:clear`. The folder ignores itself in git.
 *
 * @phpstan-type Measurement array<string, mixed>
 */
class MeasurementStore
{
    /** Server-side details of recent requests that wait for the browser's half. */
    private const REQUESTS_KEPT = 40;

    public function __construct(private readonly ?string $root = null) {}

    public function path(string $folder = ''): string
    {
        $root = $this->root ?? storage_path('app/filament-performance-profiler');

        return $folder === '' ? $root : $root.DIRECTORY_SEPARATOR.$folder;
    }

    public static function validId(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[a-z0-9]{6,24}\z/', $id) === 1;
    }

    public static function newId(): string
    {
        // Sorts by time: the milliseconds in base 36, then three random characters.
        return base_convert((string) (int) (microtime(true) * 1000), 10, 36).Str::lower(Str::random(3));
    }

    /**
     * Keep what the server knows about a request until the browser reports the rest.
     *
     * @param  array<string, mixed>  $details
     */
    public function putRequest(string $id, array $details): void
    {
        if (! self::validId($id)) {
            return;
        }

        $this->write('requests', $id, $details);
        $this->prune('requests', self::REQUESTS_KEPT);
    }

    /** @return array<string, mixed>|null */
    public function pullRequest(mixed $id): ?array
    {
        if (! self::validId($id)) {
            return null;
        }

        $file = $this->file('requests', $id);
        $details = $this->read($file);

        if ($details !== null) {
            @unlink($file);
        }

        return $details;
    }

    /**
     * @param  array<string, mixed>  $measurement
     * @return array<string, mixed>
     */
    public function save(array $measurement): array
    {
        $measurement = ['id' => self::newId(), 'at' => now()->toIso8601String(), ...$measurement];

        $this->write('measurements', $measurement['id'], $measurement);
        $this->prune('measurements', max(1, (int) config('filament-performance-profiler.store_limit', 100)));

        return $measurement;
    }

    /**
     * The newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function all(?string $kind = null, ?string $url = null): array
    {
        $list = [];

        foreach (array_reverse($this->files('measurements')) as $file) {
            $measurement = $this->read($file);

            if ($measurement === null
                || ($kind !== null && ($measurement['kind'] ?? null) !== $kind)
                || ($url !== null && ! self::sameUrl($measurement['url'] ?? '', $url))) {
                continue;
            }

            $list[] = $measurement;
        }

        return $list;
    }

    /** @return array<string, mixed>|null */
    public function find(mixed $id): ?array
    {
        return self::validId($id) ? $this->read($this->file('measurements', $id)) : null;
    }

    /** @return array<string, mixed>|null */
    public function latest(?string $kind = 'page_load', ?string $url = null): ?array
    {
        return $this->all($kind, $url)[0] ?? null;
    }

    public function clear(): int
    {
        $files = [...$this->files('measurements'), ...$this->files('requests')];
        array_map(fn (string $file) => @unlink($file), $files);

        return count($files);
    }

    /** "/admin/orders" matches "/admin/orders?page=2" and "https://app.test/admin/orders". */
    public static function sameUrl(mixed $stored, string $wanted): bool
    {
        $path = fn (mixed $url): string => rtrim((string) parse_url((string) $url, PHP_URL_PATH), '/');

        return str_contains($wanted, '?') ? (string) $stored === $wanted : $path($stored) === $path($wanted);
    }

    /** @return list<string> */
    private function files(string $folder): array
    {
        $files = glob($this->path($folder).DIRECTORY_SEPARATOR.'*.json') ?: [];
        sort($files);

        return $files;
    }

    private function file(string $folder, string $id): string
    {
        return $this->path($folder).DIRECTORY_SEPARATOR.$id.'.json';
    }

    /** @return array<string, mixed>|null */
    private function read(string $file): ?array
    {
        $json = @file_get_contents($file);
        $data = $json === false ? null : json_decode($json, true);

        return is_array($data) ? $data : null;
    }

    /** @param  array<string, mixed>  $data */
    private function write(string $folder, string $id, array $data): void
    {
        $directory = $this->path($folder);

        if (! is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }

        $ignore = $this->path('.gitignore');

        if (! is_file($ignore)) {
            @file_put_contents($ignore, "*\n");
        }

        // Written to a temporary file first, so a reader never sees half a file.
        $file = $this->file($folder, $id);
        $temporary = $file.'.'.Str::random(6).'.tmp';

        if (@file_put_contents($temporary, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)) !== false) {
            @rename($temporary, $file);
        }
    }

    private function prune(string $folder, int $keep): void
    {
        $files = $this->files($folder);

        foreach (array_slice($files, 0, max(0, count($files) - $keep)) as $file) {
            @unlink($file);
        }
    }
}
