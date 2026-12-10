<?php

namespace Plank\FilamentMediable\Pages;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\ArrayRecord;
use Filament\Support\Enums\IconSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Plank\FilamentMediable\Actions\DeleteMedia;
use Plank\FilamentMediable\Contracts\BrowsesDirectories;
use Plank\FilamentMediable\Contracts\UploadsMedia;
use Plank\FilamentMediable\FilamentMediablePlugin;
use Plank\Mediable\Exceptions\MediaMoveException;
use Plank\Mediable\Helpers\File;
use Plank\Mediable\Media;
use UnitEnum;

class MediaLibrary extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'media-library';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected string $view = 'filament-mediable::pages.media-library';

    #[Url(as: 'directory')]
    public string $directory = '';

    public function mount(): void
    {
        if ($this->directory === '') {
            $this->directory = FilamentMediablePlugin::get()->getDirectory();
        }
    }

    public function getCurrentDirectory(): string
    {
        return File::sanitizePath($this->directory);
    }

    public function openDirectory(string $path): void
    {
        $this->directory = File::sanitizePath($path);
        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    /**
     * @return list<array{name: string, path: string}>
     */
    #[Computed]
    public function breadcrumbs(): array
    {
        $crumbs = [];
        $path = '';

        foreach (array_filter(explode('/', $this->getCurrentDirectory()), fn (string $segment): bool => $segment !== '') as $segment) {
            $path = ltrim($path.'/'.$segment, '/');
            $crumbs[] = ['name' => $segment, 'path' => $path];
        }

        return $crumbs;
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
        $plugin = FilamentMediablePlugin::get();

        return $table
            ->records(fn (?string $search, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => $this->libraryRecords($search, (int) $page, (int) $recordsPerPage))
            ->columns([
                Stack::make([
                    ImageColumn::make('preview')
                        ->state(fn (Media|array $record): ?string => $record instanceof Media && $record->aggregate_type === Media::TYPE_IMAGE ? $plugin->getPreviewUrl($record) : null)
                        ->imageWidth('100%')
                        ->imageHeight('10rem')
                        ->extraImgAttributes(['loading' => 'lazy', 'style' => 'object-fit: contain; max-width: 100%;']),
                    IconColumn::make('folder')
                        ->state(fn (Media|array $record): ?bool => is_array($record) ? true : null)
                        ->icon(fn (?bool $state): ?Heroicon => $state ? Heroicon::OutlinedFolder : null)
                        ->size(IconSize::ExtraLarge)
                        ->color('gray'),
                    TextColumn::make($plugin->getSearchField())
                        ->weight('medium')
                        ->state(fn (Media|array $record): ?string => is_array($record) ? $record['name'] : ($record->{$plugin->getSearchField()} ?: $record->basename))
                        ->searchable(),
                    TextColumn::make('details')
                        ->color('gray')
                        ->size('xs')
                        ->state(fn (Media|array $record): string => $this->describeRecord($record)),
                ])->space(2),
            ])
            ->recordAction(fn (Media|array $record): string => is_array($record) ? 'openFolder' : 'edit')
            ->checkIfRecordIsSelectableUsing(fn (Media|array $record): bool => $record instanceof Media)
            ->contentGrid(['md' => 3, 'xl' => 4])
            ->paginationPageOptions([12, 24, 48])
            ->defaultPaginationPageOption(config('filament-mediable.per_page'))
            ->searchPlaceholder('Search all media by title')
            ->headerActions([$this->newFolderAction(), $this->uploadAction()])
            ->recordActions([$this->openFolderAction(), $this->editAction(), $this->moveAction(), $this->deleteAction()])
            ->toolbarActions([BulkActionGroup::make([$this->bulkMoveAction(), $this->bulkDeleteAction()])])
            ->emptyStateHeading('No media found');
    }

    /**
     * @return LengthAwarePaginator<int, Media|array{__key: string, path: string, name: string, count: int}>
     */
    protected function libraryRecords(?string $search, int $page, int $perPage): LengthAwarePaginator
    {
        $plugin = FilamentMediablePlugin::get();
        $browser = app(BrowsesDirectories::class);
        $isSearching = filled($search);

        $folders = $isSearching ? collect() : $browser->folders($plugin->getModel(), $plugin->getDisk(), $this->getCurrentDirectory());
        $query = $browser->media($plugin->getModel(), $plugin->getDisk(), $isSearching ? null : $this->getCurrentDirectory())
            ->with($plugin->getEagerLoad())
            ->latest();

        if ($isSearching) {
            $this->applySearch($query, $search);
        }

        $offset = ($page - 1) * $perPage;
        $rows = $folders->slice($offset, $perPage)->map(fn (array $folder): array => [ArrayRecord::getKeyName() => 'folder:'.$folder['path']] + $folder);
        $remaining = $perPage - $rows->count();
        $media = $remaining > 0 ? (clone $query)->offset(max(0, $offset - $folders->count()))->limit($remaining)->get() : collect();

        return new LengthAwarePaginator($rows->values()->concat($media), $folders->count() + $query->count(), $perPage, $page);
    }

    /**
     * @param  Media|array<string, mixed>  $record
     */
    protected function describeRecord(Media|array $record): string
    {
        if (is_array($record)) {
            $count = (int) $record['count'];

            return number_format($count).' '.str('file')->plural($count);
        }

        if (filled($this->getTableSearch())) {
            return ($record->directory === '' ? '/' : $record->directory).' · '.$record->mime_type;
        }

        return $record->mime_type;
    }

    protected function openFolderAction(): Action
    {
        return Action::make('openFolder')
            ->label('Open')
            ->icon(Heroicon::OutlinedFolderOpen)
            ->extraAttributes(['style' => 'display: none;'])
            ->visible(fn (Media|array $record): bool => is_array($record))
            ->action(fn (array $record) => $this->openDirectory($record['path']));
    }

    /**
     * @param  Builder<Media>  $query
     * @return Builder<Media>
     */
    protected function applySearch(Builder $query, string $search): Builder
    {
        $field = FilamentMediablePlugin::get()->getSearchField();

        if ($query->getModel() instanceof TranslatableContract) {
            return $query->whereHas('translations', fn (Builder $translations) => $translations->where($field, 'like', "%{$search}%"));
        }

        return $query->where($field, 'like', "%{$search}%");
    }

    protected function uploadAction(): Action
    {
        $plugin = FilamentMediablePlugin::get();

        return Action::make('upload')
            ->label('Upload')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading('Upload media')
            ->modalSubmitActionLabel('Upload')
            ->schema([
                FileUpload::make('files')
                    ->label('Files')
                    ->multiple()
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data) use ($plugin): void {
                $upload = app(UploadsMedia::class);

                foreach ($data['files'] as $file) {
                    $upload($file, $this->getCurrentDirectory(), $plugin->getDisk());
                }

                $this->flushCachedTableRecords();

                Notification::make()->title('Media uploaded')->success()->send();
            });
    }

    protected function newFolderAction(): Action
    {
        return Action::make('newFolder')
            ->label('New folder')
            ->icon(Heroicon::OutlinedFolderPlus)
            ->color('gray')
            ->modalHeading('New folder')
            ->modalDescription('The folder is created once a file is uploaded into it.')
            ->modalSubmitActionLabel('Open folder')
            ->schema([
                TextInput::make('name')
                    ->label('Folder name')
                    ->required()
                    ->rule(fn (): Closure => fn (string $attribute, mixed $value, Closure $fail) => File::sanitizePath((string) $value) === '' ? $fail('The folder name is not valid.') : null),
            ])
            ->action(fn (array $data) => $this->openDirectory($this->getCurrentDirectory().'/'.$data['name']));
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
