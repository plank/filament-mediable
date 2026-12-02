<?php

namespace Plank\FilamentMediable\Tests;

use Astrotomic\Translatable\TranslatableServiceProvider;
use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Plank\FilamentMediable\FilamentMediableServiceProvider;
use Plank\FilamentMediable\Tests\Fixtures\TestPanelProvider;
use Plank\Mediable\MediableServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            LivewireServiceProvider::class,
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            TranslatableServiceProvider::class,
            MediableServiceProvider::class,
            FilamentMediableServiceProvider::class,
            TestPanelProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('view.paths', [...$app['config']->get('view.paths'), __DIR__.'/Fixtures/views']);
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('translatable.locales', ['en', 'fr']);
        $app['config']->set('filament-mediable.model', Fixtures\TestMedia::class);
        $app['config']->set('filament-mediable.metadata_fields', ['title' => 'text', 'caption' => 'textarea']);
        $app['config']->set('filesystems.disks.media', ['driver' => 'local', 'root' => sys_get_temp_dir().'/filament-mediable-tests']);
        $app['config']->set('mediable.model', Fixtures\TestMedia::class);
        $app['config']->set('mediable.default_disk', 'media');
        $app['config']->set('mediable.allowed_disks', ['media']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }
}
