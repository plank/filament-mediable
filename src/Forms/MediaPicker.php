<?php

namespace Plank\FilamentMediable\Forms;

use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use LogicException;
use Plank\FilamentMediable\FilamentMediablePlugin;
use Plank\Mediable\Media;

class MediaPicker extends Field
{
    protected string $view = 'filament-mediable::forms.media-picker';

    protected string|Closure|null $tag = null;

    protected bool|Closure $isMultiple = false;

    protected int|Closure|null $maxItems = null;

    protected ?Closure $saveUsing = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->default([]);
        $this->dehydrated(false);

        $this->afterStateHydrated(function (MediaPicker $component, mixed $state): void {
            $component->rawState(array_values(array_filter(Collection::wrap($state)->all(), filled(...))));
        });

        $this->loadStateFromRelationshipsUsing(function (MediaPicker $component, Model $record): void {
            $component->state($component->loadSelection($record));
        });

        $this->saveRelationshipsUsing(function (MediaPicker $component, Model $record): void {
            $component->persistSelection($record);
        });

        $this->rule(
            static fn (MediaPicker $component): string => 'max:'.$component->getMaxItems(),
            static fn (MediaPicker $component): bool => $component->getMaxItems() !== null,
        );

        $this->registerActions([
            fn (MediaPicker $component): Action => $component->getChooseAction(),
        ]);
    }

    public function tag(BackedEnum|string|Closure $tag): static
    {
        $this->tag = $tag instanceof BackedEnum ? (string) $tag->value : $tag;

        return $this;
    }

    public function multiple(bool|Closure $condition = true): static
    {
        $this->isMultiple = $condition;

        return $this;
    }

    public function maxItems(int|Closure|null $count): static
    {
        $this->maxItems = $count;

        return $this;
    }

    /**
     * @param  Closure(Model $record, list<int|string> $ids, string $tag): mixed  $callback
     */
    public function saveUsing(?Closure $callback): static
    {
        $this->saveUsing = $callback;

        return $this;
    }

    public function getTag(): string
    {
        $tag = $this->evaluate($this->tag);

        if ($tag instanceof BackedEnum) {
            return (string) $tag->value;
        }

        return $tag ?? $this->getName();
    }

    public function isMultiple(): bool
    {
        return (bool) $this->evaluate($this->isMultiple);
    }

    public function getMaxItems(): ?int
    {
        if (! $this->isMultiple()) {
            return 1;
        }

        return $this->evaluate($this->maxItems);
    }

    /**
     * @return list<int|string>
     */
    public function getSelectedIds(): array
    {
        return array_values($this->getRawState() ?? []);
    }

    /**
     * @return Collection<int, Media>
     */
    public function getSelectedMedia(): Collection
    {
        $ids = $this->getSelectedIds();

        if ($ids === []) {
            return collect();
        }

        $plugin = FilamentMediablePlugin::get();

        return $plugin->getModel()::query()
            ->with($plugin->getEagerLoad())
            ->whereKey($ids)
            ->get()
            ->sortBy(fn (Media $media): int => (int) array_search((string) $media->getKey(), array_map('strval', $ids), true))
            ->values();
    }

    /**
     * @return list<int|string>
     */
    public function loadSelection(Model $record): array
    {
        return $record->media()->wherePivot('tag', $this->getTag())->get()->modelKeys();
    }

    public function persistSelection(Model $record): void
    {
        $ids = $this->getSelectedIds();
        $tag = $this->getTag();

        if ($this->saveUsing) {
            $this->evaluate($this->saveUsing, ['record' => $record, 'ids' => $ids, 'tag' => $tag]);

            return;
        }

        if (! method_exists($record, 'syncMedia')) {
            throw new LogicException(sprintf('%s must use the Mediable trait to save a media picker.', $record::class));
        }

        $record->syncMedia($ids, $tag);
    }

    public function getChooseAction(): Action
    {
        return Action::make('chooseMedia')
            ->label('Choose media')
            ->icon('heroicon-m-photo')
            ->color('gray')
            ->size('sm')
            ->modalHeading('Choose media')
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->disabled(fn (): bool => $this->isDisabled())
            ->modalContent(fn (): View => view('filament-mediable::forms.media-picker-modal', [
                'statePath' => $this->getStatePath(),
                'multiple' => $this->isMultiple(),
                'maxItems' => $this->getMaxItems(),
                'selected' => $this->getSelectedIds(),
            ]));
    }
}
