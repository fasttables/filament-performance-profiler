<?php

namespace FastTables\PerformanceProfiler\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use FastTables\PerformanceProfiler\Measurements\MeasurementStore;
use FastTables\PerformanceProfiler\PerformanceProfilerServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\McpServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as Orchestra;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;
use Workbench\App\Providers\Filament\AdminPanelProvider;
use Workbench\App\Providers\WorkbenchServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;
    use WithWorkbench;

    /** The profiler setting for the next application: null = default (local only). */
    public static mixed $enabled = true;

    /** Whether measurements are stored in the next application: null = default (local only). */
    public static mixed $store = true;

    protected function setUp(): void
    {
        parent::setUp();

        // The tests keep their measurements out of the skeleton's storage folder.
        $this->app->singleton(MeasurementStore::class, fn (): MeasurementStore => new MeasurementStore(sys_get_temp_dir().'/filament-performance-profiler-tests'));
        $this->app->make(MeasurementStore::class)->clear();
    }

    protected function getPackageProviders($app): array
    {
        return [
            ActionsServiceProvider::class,
            BladeCaptureDirectiveServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            BladeIconsServiceProvider::class,
            FilamentServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            LivewireServiceProvider::class,
            McpServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            SupportServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            PerformanceProfilerServiceProvider::class,
            WorkbenchServiceProvider::class,
            AdminPanelProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('filament-performance-profiler.enabled', static::$enabled);
        $app['config']->set('filament-performance-profiler.store', static::$store);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        static::$enabled = true;
        static::$store = true;
    }
}
