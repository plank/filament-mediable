<?php

namespace Plank\FilamentMediable;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Plank\FilamentMediable\Pages\MediaLibrary;
use Plank\Mediable\Media;

class FilamentMediablePlugin implements Plugin
{
    /**
     * @var class-string<Media>|null
     */
    protected ?string $model = null;

    protected ?string $disk = null;

    protected ?string $directory = null;

    /**
     * @var array<string, string>|null
     */
    protected ?array $metadataFields = null;

    /**
     * @var list<string>|null
     */
    protected ?array $locales = null;

    /**
     * @var list<string>|null
     */
    protected ?array $requiredFields = null;

    protected ?string $searchField = null;

    protected ?string $navigationGroup = null;

    protected ?Closure $previewUsing = null;

    /**
     * @var list<string>
     */
    protected array $eagerLoad = [];

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static */
        return filament(app(static::class)->getId());
    }

    public function getId(): string
    {
        return 'filament-mediable';
    }

    public function register(Panel $panel): void
    {
        $panel->pages([MediaLibrary::class]);
    }

    public function boot(Panel $panel): void {}

    /**
     * @param  class-string<Media>  $model
     */
    public function model(string $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function disk(string $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    public function directory(string $directory): static
    {
        $this->directory = $directory;

        return $this;
    }

    /**
     * @param  array<string, string>  $fields  field name => 'text' or 'textarea'
     */
    public function metadataFields(array $fields): static
    {
        $this->metadataFields = $fields;

        return $this;
    }

    /**
     * @param  list<string>  $locales
     */
    public function locales(array $locales): static
    {
        $this->locales = $locales;

        return $this;
    }

    /**
     * @param  list<string>  $fields
     */
    public function requiredFields(array $fields): static
    {
        $this->requiredFields = $fields;

        return $this;
    }

    public function searchField(string $field): static
    {
        $this->searchField = $field;

        return $this;
    }

    public function navigationGroup(?string $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    /**
     * @template TMedia of Media
     *
     * @param  Closure(TMedia): ?string  $callback
     */
    public function previewUsing(Closure $callback): static
    {
        $this->previewUsing = $callback;

        return $this;
    }

    /**
     * @param  list<string>  $relations
     */
    public function eagerLoad(array $relations): static
    {
        $this->eagerLoad = $relations;

        return $this;
    }

    public function getPreviewUrl(Media $media): ?string
    {
        return $this->previewUsing ? ($this->previewUsing)($media) : $media->getUrl();
    }

    /**
     * @return list<string>
     */
    public function getEagerLoad(): array
    {
        return $this->eagerLoad;
    }

    /**
     * @return class-string<Media>
     */
    public function getModel(): string
    {
        return $this->model ?? config('filament-mediable.model');
    }

    public function getDisk(): string
    {
        return $this->disk ?? config('filament-mediable.disk') ?? config('mediable.default_disk');
    }

    public function getDirectory(): string
    {
        return $this->directory ?? config('filament-mediable.directory');
    }

    /**
     * @return array<string, string>
     */
    public function getMetadataFields(): array
    {
        return $this->metadataFields ?? config('filament-mediable.metadata_fields');
    }

    /**
     * @return list<string>
     */
    public function getLocales(): array
    {
        return $this->locales ?? config('filament-mediable.locales') ?? config('translatable.locales', [app()->getLocale()]);
    }

    /**
     * @return list<string>
     */
    public function getRequiredFields(): array
    {
        return $this->requiredFields ?? config('filament-mediable.required_fields');
    }

    public function getSearchField(): string
    {
        return $this->searchField ?? config('filament-mediable.search_field');
    }

    public function getNavigationGroup(): ?string
    {
        return $this->navigationGroup;
    }
}
