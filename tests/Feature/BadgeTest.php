<?php

use FastTables\PerformanceProfiler\Tests\TestCase;
use Workbench\App\Models\User;

it('shows the badge on panel pages', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('id="filament-performance-profiler"', false)
        ->assertSee('window.__filamentPerformanceProfiler', false);
});

it('passes the settings to the badge', function () {
    config(['filament-performance-profiler.row_selector' => '.my-row', 'filament-performance-profiler.many_rows' => 50]);

    $html = $this->get('/admin/login')->getContent();

    preg_match('/data-settings="([^"]+)"/', $html, $match);
    $settings = json_decode(html_entity_decode($match[1]), true);

    expect($settings)->toMatchArray([
        'rowSelector' => '.my-row',
        'manyRows' => 50,
        'slowBrowserMs' => 3000,
        'suggestVirtualRows' => true,
        'guideUrl' => 'https://fasttables.com/profiler/fix',
        'storeUrl' => '/_filament-performance-profiler/measurements',
    ]);
});

it('does not ask the badge to report when measurements are not stored', function () {
    config(['filament-performance-profiler.store' => false]);

    preg_match('/data-settings="([^"]+)"/', $this->get('/admin/login')->getContent(), $match);

    expect(json_decode(html_entity_decode($match[1]), true)['storeUrl'])->toBeNull();
});

it('hides the guide links when guide_url is null', function () {
    config(['filament-performance-profiler.guide_url' => null]);

    preg_match('/data-settings="([^"]+)"/', $this->get('/admin/login')->getContent(), $match);

    expect(json_decode(html_entity_decode($match[1]), true)['guideUrl'])->toBe('');
});

it('shows the badge and timings on a table page', function () {
    $user = User::query()->create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'secret']);

    $response = $this->actingAs($user)->get('/admin/products')->assertOk();

    expect($response->headers->get('Server-Timing'))->toContain('db;desc=');
    $response->assertSee('id="filament-performance-profiler"', false);
});

it('hides the badge when the profiler is off', function () {
    TestCase::$enabled = false;
    $this->refreshApplication();

    $this->get('/admin/login')
        ->assertOk()
        ->assertDontSee('filament-performance-profiler', false);
});
