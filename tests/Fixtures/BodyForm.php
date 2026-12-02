<?php

namespace Plank\FilamentMediable\Tests\Fixtures;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Plank\FilamentMediable\RichEditor\MediaRichContentPlugin;

class BodyForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions, InteractsWithSchemas;

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                RichEditor::make('body')
                    ->plugins([MediaRichContentPlugin::make()])
                    ->toolbarButtons([['bold', MediaRichContentPlugin::IMAGE_TOOL, MediaRichContentPlugin::GALLERY_TOOL]]),
            ])
            ->statePath('data');
    }

    public function render(): View
    {
        return view('post-form');
    }
}
