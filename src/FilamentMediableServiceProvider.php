<?php

namespace Plank\FilamentMediable;

use Illuminate\Support\ServiceProvider;
use Plank\FilamentMediable\Actions\UploadWithMediaUploader;
use Plank\FilamentMediable\Contracts\BrowsesDirectories;
use Plank\FilamentMediable\Contracts\UploadsMedia;
use Plank\FilamentMediable\Support\RealDirectories;

class FilamentMediableServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/filament-mediable.php', 'filament-mediable');

        $this->app->bindIf(UploadsMedia::class, UploadWithMediaUploader::class);
        $this->app->bindIf(BrowsesDirectories::class, RealDirectories::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(dirname(__DIR__).'/resources/views', 'filament-mediable');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                dirname(__DIR__).'/config/filament-mediable.php' => config_path('filament-mediable.php'),
            ], 'filament-mediable-config');
        }
    }
}
