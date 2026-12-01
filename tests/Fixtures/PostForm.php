<?php

namespace Plank\FilamentMediable\Tests\Fixtures;

use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Plank\FilamentMediable\Forms\MediaPicker;

class PostForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions, InteractsWithSchemas;

    public ?TestPost $post = null;

    public bool $multiple = false;

    public ?int $maxItems = null;

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public static ?Closure $saveUsing = null;

    public function mount(?TestPost $post = null): void
    {
        $this->post = $post;
        $this->form->fill($post?->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                MediaPicker::make('feature')
                    ->tag('feature')
                    ->multiple($this->multiple)
                    ->maxItems($this->maxItems)
                    ->saveUsing(static::$saveUsing),
            ])
            ->model($this->post ?? TestPost::class)
            ->statePath('data');
    }

    public function save(): void
    {
        $this->form->getState();

        $post = $this->post ?? TestPost::query()->create();
        $this->form->model($post)->saveRelationships();
    }

    public function render(): View
    {
        return view('post-form');
    }
}
