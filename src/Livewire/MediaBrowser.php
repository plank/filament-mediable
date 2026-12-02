<?php

namespace Plank\FilamentMediable\Livewire;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Plank\FilamentMediable\Concerns\BrowsesMediaLibrary;
use Plank\Mediable\Media;

class MediaBrowser extends Component implements HasActions, HasSchemas, HasTable
{
    use BrowsesMediaLibrary, InteractsWithActions, InteractsWithSchemas, InteractsWithTable;

    public string $directory = '';

    #[Locked]
    public string $statePath = '';

    #[Locked]
    public bool $multiple = false;

    #[Locked]
    public ?int $maxItems = null;

    /**
     * @var list<int|string>
     */
    public array $selected = [];

    /**
     * @param  list<int|string>  $selected
     */
    public function mount(string $statePath, bool $multiple = false, ?int $maxItems = null, array $selected = []): void
    {
        $this->statePath = $statePath;
        $this->multiple = $multiple;
        $this->maxItems = $maxItems;
        $this->selected = $selected;

        $this->initializeDirectory();
    }

    public function table(Table $table): Table
    {
        return $this->libraryTable($table)
            ->recordAction(fn (Media|array $record): string => is_array($record) ? 'openFolder' : 'select')
            ->recordActions([$this->openFolderAction(), $this->selectAction()]);
    }

    public function choose(int|string $key): void
    {
        if (! $this->multiple) {
            $this->selected = [$key];
            $this->confirm();

            return;
        }

        if (in_array($key, $this->selected, true)) {
            $this->selected = array_values(array_diff($this->selected, [$key]));

            return;
        }

        if ($this->maxItems !== null && count($this->selected) >= $this->maxItems) {
            Notification::make()->title("You can select up to {$this->maxItems} items")->warning()->send();

            return;
        }

        $this->selected[] = $key;
    }

    protected function acceptsMultipleUploads(): bool
    {
        return $this->multiple;
    }

    /**
     * @param  Collection<int, Media>  $uploaded
     */
    protected function afterUpload(Collection $uploaded): void
    {
        foreach ($uploaded as $media) {
            $countBefore = count($this->selected);

            $this->choose($media->getKey());

            if (count($this->selected) === $countBefore) {
                break;
            }
        }
    }

    public function confirm(): void
    {
        $this->dispatch('media-picked', statePath: $this->statePath, ids: $this->selected);
    }

    public function render(): View
    {
        return view('filament-mediable::livewire.media-browser');
    }

    /**
     * @param  Media|array<string, mixed>  $record
     */
    protected function isSelectedRecord(Media|array $record): bool
    {
        return $record instanceof Media && in_array($record->getKey(), $this->selected, true);
    }

    protected function selectAction(): Action
    {
        return Action::make('select')
            ->extraAttributes(['style' => 'display: none;'])
            ->visible(fn (Media|array $record): bool => $record instanceof Media)
            ->action(fn (Media $record) => $this->choose($record->getKey()));
    }
}
