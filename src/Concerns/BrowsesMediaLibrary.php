<?php

namespace Plank\FilamentMediable\Concerns;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\ArrayRecord;
use Filament\Support\Enums\IconSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Plank\FilamentMediable\Contracts\BrowsesDirectories;
use Plank\FilamentMediable\Contracts\UploadsMedia;
use Plank\FilamentMediable\FilamentMediablePlugin;
use Plank\Mediable\Helpers\File;
use Plank\Mediable\Media;

trait BrowsesMediaLibrary
{
    protected function initializeDirectory(): void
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

    protected function libraryTable(Table $table): Table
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
                    IconColumn::make('selected')
                        ->state(fn (Media|array $record): ?bool => $this->isSelectedRecord($record) ? true : null)
                        ->icon(fn (?bool $state): ?Heroicon => $state ? Heroicon::CheckCircle : null)
                        ->color('success'),
                    TextColumn::make($plugin->getSearchField())
                        ->weight('medium')
                        ->wrap()
                        ->extraAttributes(['style' => 'overflow-wrap: anywhere; min-width: 0;'])
                        ->state(fn (Media|array $record): ?string => is_array($record) ? $record['name'] : ($record->{$plugin->getSearchField()} ?: $record->basename))
                        ->searchable(),
                    TextColumn::make('details')
                        ->color('gray')
                        ->size('xs')
                        ->state(fn (Media|array $record): string => $this->describeRecord($record)),
                ])->space(2),
            ])
            ->contentGrid(['md' => 3, 'xl' => 4])
            ->paginationPageOptions([12, 24, 48])
            ->defaultPaginationPageOption(config('filament-mediable.per_page'))
            ->searchPlaceholder('Search all media by title')
            ->headerActions([$this->newFolderAction(), $this->uploadAction()])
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
    protected function isSelectedRecord(Media|array $record): bool
    {
        return false;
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
                    ->multiple($this->acceptsMultipleUploads())
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data) use ($plugin): void {
                $upload = app(UploadsMedia::class);

                $uploaded = collect(Arr::wrap($data['files']))
                    ->map(fn (UploadedFile $file): Media => $upload($file, $this->getCurrentDirectory(), $plugin->getDisk()))
                    ->values();

                $this->flushCachedTableRecords();

                $this->afterUpload($uploaded);

                Notification::make()->title('Media uploaded')->success()->send();
            });
    }

    protected function acceptsMultipleUploads(): bool
    {
        return true;
    }

    /**
     * @param  Collection<int, Media>  $uploaded
     */
    protected function afterUpload(Collection $uploaded): void {}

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
}
