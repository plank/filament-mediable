<?php

namespace Plank\FilamentMediable\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Plank\FilamentMediable\FilamentMediablePlugin;

class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->plugin(FilamentMediablePlugin::make());
    }
}
