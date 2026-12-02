<?php

namespace Plank\FilamentMediable;

use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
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

        FilamentAsset::register([
            Js::make('rich-editor/media-id', dirname(__DIR__).'/resources/js/rich-editor/media-id.js')->loadedOnRequest(),
            Js::make('rich-editor/media-gallery', dirname(__DIR__).'/resources/js/rich-editor/media-gallery.js')->loadedOnRequest(),
        ], 'plank/filament-mediable');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                dirname(__DIR__).'/config/filament-mediable.php' => config_path('filament-mediable.php'),
            ], 'filament-mediable-config');
        }
    }
}
