<?php

use FastTables\PerformanceProfiler\Http\Middleware\AddServerTiming;
use FastTables\PerformanceProfiler\Profiler;
use FastTables\PerformanceProfiler\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Workbench\App\Models\Product;
use Workbench\App\Models\Supplier;

function timingRoute(int $queries = 1, ?string $existingHeader = null): void
{
    Route::get('/profiler-test', function () use ($queries, $existingHeader) {
        for ($i = 0; $i < $queries; $i++) {
            DB::select('select ? as "value"', [$i]);
        }

        return response('ok')->withHeaders($existingHeader ? ['Server-Timing' => $existingHeader] : []);
    });
}

it('adds boot, database and PHP timings to every response', function () {
    timingRoute(3);

    $header = $this->get('/profiler-test')->assertOk()->headers->get('Server-Timing');

    expect($header)
        ->toMatch('/boot;desc="Laravel boot";dur=\d+\.\d/')
        ->toMatch('/db;desc="3 queries";dur=\d+\.\d/')
        ->toMatch('/app;desc="PHP total";dur=\d+\.\d/')
        ->not->toContain('repeat;');
});

it('reports a query that runs many times as a possible N+1 problem', function () {
    timingRoute(12);

    $header = $this->get('/profiler-test')->headers->get('Server-Timing');

    expect($header)->toContain('repeat;desc="12x select ? as \'value\'";dur=0');
});

it('leaves the repeated query out when show_queries is off', function (mixed $value) {
    config()->set('filament-performance-profiler.show_queries', $value);
    timingRoute(12);

    $header = $this->get('/profiler-test')->headers->get('Server-Timing');

    expect($header)->toContain('db;desc="12 queries"')->not->toContain('repeat;');
})->with([false, 'false']);

it('counts each request on its own', function () {
    timingRoute(2);

    $this->get('/profiler-test');
    $header = $this->get('/profiler-test')->headers->get('Server-Timing');

    expect($header)->toContain('db;desc="2 queries"');
});

it('keeps a Server-Timing header the app already sends', function () {
    timingRoute(1, 'cache;desc="Cache";dur=1.0');

    $header = $this->get('/profiler-test')->headers->get('Server-Timing');

    expect($header)->toStartWith('cache;desc="Cache";dur=1.0, boot;')
        ->toContain('db;desc="1 query"');
});

it('keeps descriptions safe for a header', function () {
    expect(AddServerTiming::description("select \"name\"\n from \\ users where x = 'é'"))
        ->toBe("select 'name' from users where x = ''");

    expect(strlen(AddServerTiming::description(str_repeat('a', 400))))->toBe(160);
});

it('adds nothing when the profiler is off', function () {
    TestCase::$enabled = false;
    $this->refreshApplication();
    timingRoute(1);

    expect($this->get('/profiler-test')->headers->has('Server-Timing'))->toBeFalse();
});

it('is on by default only in the local environment', function (string $env, bool $expected) {
    config(['filament-performance-profiler.enabled' => null]);
    app()->detectEnvironment(fn () => $env);

    expect(Profiler::enabled())->toBe($expected);
})->with([
    ['local', true],
    ['production', false],
    ['staging', false],
    ['testing', false],
]);

it('reads true and false from the environment as strings', function (mixed $value, bool $expected) {
    config(['filament-performance-profiler.enabled' => $value]);
    app()->detectEnvironment(fn () => 'production');

    expect(Profiler::enabled())->toBe($expected);
})->with([
    ['true', true],
    ['1', true],
    [true, true],
    ['false', false],
    [false, false],
    ['', false],
]);

it('names the lazy-loaded relation and the line of app code behind a repeated query', function () {
    $supplier = Supplier::query()->create(['name' => 'Acme']);
    foreach (range(1, 12) as $i) {
        Product::query()->create(['supplier_id' => $supplier->id, 'name' => "P{$i}", 'sku' => "S{$i}", 'status' => 'active', 'price' => 1, 'stock' => 1]);
    }

    Route::get('/profiler-relation', fn () => Product::query()->get()->map(fn (Product $product) => $product->supplier->name)->implode(','));
    $line = __LINE__ - 1;

    $header = $this->get('/profiler-relation')->assertOk()->headers->get('Server-Timing');

    expect($header)
        ->toContain('repeat;desc="12x select * from')
        ->toContain('relation;desc="Product::supplier";dur=0')
        ->toContain('source;desc="tests/Feature/ServerTimingTest.php:'.$line.'";dur=0');
});

it('reports no relation for a repeated query that is not a lazy load', function () {
    timingRoute(12);

    $header = $this->get('/profiler-test')->headers->get('Server-Timing');

    expect($header)
        ->not->toContain('relation;')
        ->toContain('source;desc="tests/Feature/ServerTimingTest.php:');
});
