<?php

namespace Plank\FilamentMediable\Pages;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Plank\FilamentMediable\Actions\DeleteMedia;
use Plank\FilamentMediable\Concerns\BrowsesMediaLibrary;
use Plank\FilamentMediable\Contracts\BrowsesDirectories;
use Plank\FilamentMediable\FilamentMediablePlugin;
use Plank\Mediable\Exceptions\MediaMoveException;
use Plank\Mediable\Helpers\File;
use Plank\Mediable\Media;
use UnitEnum;

class MediaLibrary extends Page implements HasTable
{
    use BrowsesMediaLibrary, InteractsWithTable;

    protected static ?string $slug = 'media-library';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected string $view = 'filament-mediable::pages.media-library';

    #[Url(as: 'directory')]
    public string $directory = '';

    public function mount(): void
    {
        $this->initializeDirectory();
    }

    public static function getNavigationLabel(): string
    {
        return 'Media';
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return FilamentMediablePlugin::get()->getNavigationGroup();
    }

    public function getTitle(): string
    {
        return 'Media Library';
    }

    public function table(Table $table): Table
    {
        return $this->libraryTable($table)
            ->recordAction(fn (Media|array $record): string => is_array($record) ? 'openFolder' : 'edit')
            ->checkIfRecordIsSelectableUsing(fn (Media|array $record): bool => $record instanceof Media)
            ->recordActions([$this->openFolderAction(), $this->editAction(), $this->moveAction(), $this->deleteAction()])
            ->toolbarActions([BulkActionGroup::make([$this->bulkMoveAction(), $this->bulkDeleteAction()])]);
    }

    /**
     * @return list<Select>
     */
    protected function moveSchema(): array
    {
        return [
            Select::make('directory')
                ->label('Destination folder')
                ->helperText('Pick a folder, or type a new path to create it.')
                ->searchable()
                ->required()
                ->options(fn (): array => $this->directoryOptions())
                ->getSearchResultsUsing(fn (string $search): array => $this->directoryOptions($search))
                ->getOptionLabelUsing(fn (string $value): string => $value === '/' ? '/ (root)' : $value),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function directoryOptions(?string $search = null): array
    {
        $plugin = FilamentMediablePlugin::get();
        $directories = app(BrowsesDirectories::class)->directories($plugin->getModel(), $plugin->getDisk(), $search);
        $options = array_combine($directories, $directories);
        $current = $this->getCurrentDirectory();

        if ($current !== '' && (blank($search) || str_contains($current, $search))) {
            $options[$current] = $current;
        }

        if (blank($search)) {
            return ['/' => '/ (root)'] + $options;
        }

        $typed = File::sanitizePath($search);

        return $typed !== '' && ! isset($options[$typed]) ? [$typed => "New folder: {$typed}"] + $options : $options;
    }

    /**
     * @param  iterable<Media>  $records
     */
    protected function moveRecords(iterable $records, string $path): void
    {
        $directories = app(BrowsesDirectories::class);
        $moved = 0;
        $failed = 0;

        foreach ($records as $record) {
            try {
                $directories->move($record, $path);
                $moved++;
            } catch (MediaMoveException) {
                $failed++;
            }
        }

        $this->flushCachedTableRecords();

        Notification::make()
            ->title($failed ? "Moved {$moved}, {$failed} failed because a file already exists there" : "Moved {$moved} to ".($path === '' || $path === '/' ? 'the root' : File::sanitizePath($path)))
            ->color($failed ? 'warning' : 'success')
            ->send();
    }

    protected function moveAction(): Action
    {
        return Action::make('move')
            ->iconButton()
            ->visible(fn (Media|array $record): bool => $record instanceof Media)
            ->icon(Heroicon::OutlinedFolderArrowDown)
            ->modalHeading('Move media')
            ->schema($this->moveSchema())
            ->action(fn (Media $record, array $data) => $this->moveRecords([$record], $data['directory']));
    }

    protected function bulkMoveAction(): BulkAction
    {
        return BulkAction::make('bulkMove')
            ->label('Move')
            ->icon(Heroicon::OutlinedFolderArrowDown)
            ->modalHeading('Move media')
            ->schema($this->moveSchema())
            ->action(fn (Collection $records, array $data) => $this->moveRecords($records, $data['directory']))
            ->deselectRecordsAfterCompletion();
    }

    /**
     * @return list<Checkbox>
     */
    protected function deleteSchema(): array
    {
        return [
            Checkbox::make('deleteAttached')
                ->label('Detach from content and delete')
                ->helperText('Media still attached to content is kept unless this is checked.'),
        ];
    }

    /**
     * @param  Collection<array-key, Media>  $records
     */
    protected function deleteRecords(Collection $records, bool $deleteAttached): void
    {
        $result = app(DeleteMedia::class)($records, $deleteAttached);

        $this->flushCachedTableRecords();

        Notification::make()
            ->title($result['skipped'] ? "Deleted {$result['deleted']}, kept {$result['skipped']} still attached to content" : "Deleted {$result['deleted']}")
            ->color($result['skipped'] ? 'warning' : 'success')
            ->send();
    }

    protected function deleteAction(): Action
    {
        return Action::make('delete')
            ->iconButton()
            ->visible(fn (Media|array $record): bool => $record instanceof Media)
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Delete media')
            ->modalDescription(function (Media $record): string {
                $attachments = app(DeleteMedia::class)->attachments(collect([$record]));

                return $attachments === []
                    ? 'This permanently deletes the file and its variants.'
                    : 'Attached to: '.collect($attachments)->map(fn (int $count, string $type): string => "{$count}x ".class_basename($type))->implode(', ').'.';
            })
            ->schema($this->deleteSchema())
            ->action(fn (Media $record, array $data) => $this->deleteRecords(collect([$record]), (bool) ($data['deleteAttached'] ?? false)));
    }

    protected function bulkDeleteAction(): BulkAction
    {
        return BulkAction::make('bulkDelete')
            ->label('Delete')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Delete media')
            ->modalDescription('This permanently deletes the files and their variants.')
            ->schema($this->deleteSchema())
            ->action(fn (Collection $records, array $data) => $this->deleteRecords($records, (bool) ($data['deleteAttached'] ?? false)))
            ->deselectRecordsAfterCompletion();
    }

    protected function editAction(): EditAction
    {
        return EditAction::make()
            ->extraAttributes(['style' => 'display: none;'])
            ->visible(fn (Media|array $record): bool => $record instanceof Media)
            ->slideOver()
            ->modalHeading('Edit media')
            ->fillForm(fn (Media $record): array => $this->isTranslatable($record)
                ? $record->getTranslationsArray()
                : $record->only(array_keys(FilamentMediablePlugin::get()->getMetadataFields())))
            ->schema(fn (Media|array $record): array => $this->isTranslatable($record)
                ? [Tabs::make('locales')->tabs($this->localeTabs())]
                : $this->metadataInputs())
            ->using(function (Media $record, array $data): Media {
                if (! $this->isTranslatable($record)) {
                    return tap($record)->update($this->nullBlanks($data));
                }

                foreach ($data as $locale => $values) {
                    if (blank(array_filter($values))) {
                        $record->deleteTranslations($locale);
                        unset($data[$locale]);
                    }
                }

                return tap($record)->update(array_map($this->nullBlanks(...), $data));
            });
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function nullBlanks(array $values): array
    {
        return array_map(fn (mixed $value): mixed => filled($value) ? $value : null, $values);
    }

    /**
     * @param  Media|array<string, mixed>  $record
     */
    protected function isTranslatable(Media|array $record): bool
    {
        return $record instanceof TranslatableContract;
    }

    /**
     * @return array<int, Tab>
     */
    protected function localeTabs(): array
    {
        return collect(FilamentMediablePlugin::get()->getLocales())
            ->map(fn (string $locale): Tab => Tab::make($locale)
                ->label(strtoupper($locale))
                ->schema($this->metadataInputs($locale)))
            ->values()
            ->all();
    }

    /**
     * @return array<int, TextInput|Textarea>
     */
    protected function metadataInputs(?string $locale = null): array
    {
        $plugin = FilamentMediablePlugin::get();

        return collect($plugin->getMetadataFields())
            ->map(function (string $type, string $field) use ($locale, $plugin): TextInput|Textarea {
                $input = ($type === 'textarea' ? Textarea::class : TextInput::class)::make($locale ? "{$locale}.{$field}" : $field);
                $isRequired = in_array($field, $plugin->getRequiredFields(), true);

                return $input
                    ->label(str($field)->headline()->toString())
                    ->required($locale && $isRequired
                        ? fn (Get $get): bool => filled(array_filter($get($locale) ?? []))
                        : $isRequired);
            })
            ->values()
            ->all();
    }
}
