<?php

namespace Plank\FilamentMediable\Pages;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Plank\FilamentMediable\Contracts\UploadsMedia;
use Plank\FilamentMediable\FilamentMediablePlugin;
use Plank\Mediable\Media;
use UnitEnum;

class MediaLibrary extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'media-library';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected string $view = 'filament-mediable::pages.media-library';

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
            ->query(fn (): Builder => $plugin->getModel()::query()
                ->whereIsOriginal()
                ->where('disk', $plugin->getDisk())
                ->latest())
            ->columns([
                Stack::make([
                    ImageColumn::make('preview')
                        ->state(fn (Media $record): ?string => $record->aggregate_type === Media::TYPE_IMAGE ? $record->getUrl() : null)
                        ->imageHeight('10rem')
                        ->extraImgAttributes(['loading' => 'lazy']),
                    TextColumn::make($plugin->getSearchField())
                        ->weight('medium')
                        ->state(fn (Media $record): ?string => $record->{$plugin->getSearchField()} ?: $record->basename)
                        ->searchable(query: fn (Builder $query, string $search): Builder => $this->applySearch($query, $search)),
                    TextColumn::make('mime_type')
                        ->color('gray')
                        ->size('xs'),
                ])->space(2),
            ])
            ->contentGrid(['md' => 3, 'xl' => 4])
            ->paginationPageOptions([12, 24, 48])
            ->defaultPaginationPageOption(config('filament-mediable.per_page'))
            ->searchPlaceholder('Search by title')
            ->headerActions([$this->uploadAction()])
            ->recordActions([$this->editAction()])
            ->emptyStateHeading('No media found');
    }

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
                    $upload($file, $plugin->getDirectory(), $plugin->getDisk());
                }

                Notification::make()->title('Media uploaded')->success()->send();
            });
    }

    protected function editAction(): EditAction
    {
        return EditAction::make()
            ->slideOver()
            ->modalHeading('Edit media')
            ->fillForm(fn (Media $record): array => $this->isTranslatable($record)
                ? $record->getTranslationsArray()
                : $record->only(array_keys(FilamentMediablePlugin::get()->getMetadataFields())))
            ->schema(fn (Media $record): array => $this->isTranslatable($record)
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

    protected function isTranslatable(Media $record): bool
    {
        return $record instanceof TranslatableContract;
    }

    /**
     * @return list<Tab>
     */
    protected function localeTabs(): array
    {
        return collect(FilamentMediablePlugin::get()->getLocales())
            ->map(fn (string $locale): Tab => Tab::make($locale)
                ->label(strtoupper($locale))
                ->schema($this->metadataInputs($locale)))
            ->all();
    }

    /**
     * @return list<TextInput|Textarea>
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
