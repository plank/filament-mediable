<?php

namespace Plank\FilamentMediable\RichEditor;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Plank\FilamentMediable\FilamentMediablePlugin;
use Plank\FilamentMediable\RichEditor\Tiptap\MediaGalleryNode;
use Plank\FilamentMediable\RichEditor\Tiptap\MediaIdExtension;
use Plank\Mediable\Media;
use Tiptap\Core\Extension;

class MediaRichContentPlugin implements RichContentPlugin
{
    public const IMAGE_TOOL = 'mediaImage';

    public const GALLERY_TOOL = 'mediaGallery';

    protected ?Closure $srcUsing = null;

    protected ?Closure $altUsing = null;

    protected string $wrapperClass = 'slider';

    protected string $trackClass = 'bxslider';

    public static function make(): static
    {
        return app(static::class);
    }

    /**
     * @param  Closure(Media): ?string  $callback
     */
    public function srcUsing(?Closure $callback): static
    {
        $this->srcUsing = $callback;

        return $this;
    }

    /**
     * @param  Closure(Media): ?string  $callback
     */
    public function altUsing(?Closure $callback): static
    {
        $this->altUsing = $callback;

        return $this;
    }

    public function galleryClasses(string $wrapper, string $track): static
    {
        $this->wrapperClass = $wrapper;
        $this->trackClass = $track;

        return $this;
    }

    /**
     * @return array<Extension>
     */
    public function getTipTapPhpExtensions(): array
    {
        return [
            new MediaIdExtension,
            new MediaGalleryNode(['wrapperClass' => $this->wrapperClass, 'trackClass' => $this->trackClass]),
        ];
    }

    /**
     * @return array<string>
     */
    public function getTipTapJsExtensions(): array
    {
        $query = http_build_query(['wrapper' => $this->wrapperClass, 'track' => $this->trackClass]);
        $gallery = FilamentAsset::getScriptSrc('rich-editor/media-gallery', 'plank/filament-mediable');

        return [
            FilamentAsset::getScriptSrc('rich-editor/media-id', 'plank/filament-mediable'),
            $gallery.(str_contains($gallery, '?') ? '&' : '?').$query,
        ];
    }

    /**
     * @return array<RichEditorTool>
     */
    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make(self::IMAGE_TOOL)
                ->label('Insert image')
                ->action(arguments: '{ replacing: $getEditor().isActive(\'image\'), mediaId: $getEditor().getAttributes(\'image\')?.mediaId ?? null }')
                ->activeKey('image')
                ->icon(Heroicon::Photo),
            RichEditorTool::make(self::GALLERY_TOOL)
                ->label('Insert gallery')
                ->action(arguments: '{ replacing: $getEditor().isActive(\'mediaGallery\'), items: $getEditor().isActive(\'mediaGallery\') ? $getEditor().getAttributes(\'mediaGallery\').items : [], afterPosition: $getEditor().isActive(\'image\') ? $getEditor().state.selection.to : null }')
                ->activeKey('mediaGallery')
                ->icon(Heroicon::RectangleStack),
        ];
    }

    /**
     * @return array<Action>
     */
    public function getEditorActions(): array
    {
        return [
            $this->pickerAction(self::IMAGE_TOOL, multiple: false),
            $this->pickerAction(self::GALLERY_TOOL, multiple: true),
        ];
    }

    public function resolveSrc(Media $media): ?string
    {
        return $this->srcUsing
            ? ($this->srcUsing)($media)
            : $media->getUrl();
    }

    public function resolveAlt(Media $media): ?string
    {
        $alt = $this->altUsing
            ? ($this->altUsing)($media)
            : $media->getAttribute('alt');

        return filled($alt) ? (string) $alt : null;
    }

    protected function pickerAction(string $name, bool $multiple): Action
    {
        return Action::make($name)
            ->modalHeading($multiple ? 'Insert gallery' : 'Insert image')
            ->modalWidth(Width::SevenExtraLarge)
            ->modalFooterActions([])
            ->modalContent(fn (array $arguments, RichEditor $component): View => view('filament-mediable::rich-editor.media-picker-modal', [
                'statePath' => $component->getStatePath().'.media-'.$name,
                'multiple' => $multiple,
                'maxItems' => $multiple ? null : 1,
                'selected' => $this->selectedIds($arguments, $multiple),
            ]))
            ->action(function (array $arguments, RichEditor $component) use ($multiple): void {
                $items = $this->items($arguments['ids'] ?? []);

                if ($items->isEmpty()) {
                    return;
                }

                $replacing = (bool) ($arguments['replacing'] ?? false);
                $selection = $arguments['editorSelection'] ?? null;

                $command = match (true) {
                    $multiple && $replacing => EditorCommand::make('updateAttributes', arguments: ['mediaGallery', ['items' => $items->all()]]),
                    $multiple && filled($arguments['afterPosition'] ?? null) => EditorCommand::make('insertContentAt', arguments: [(int) $arguments['afterPosition'], ['type' => 'mediaGallery', 'attrs' => ['items' => $items->all()]]]),
                    $multiple => EditorCommand::make('insertContent', arguments: [['type' => 'mediaGallery', 'attrs' => ['items' => $items->all()]]]),
                    $replacing => EditorCommand::make('updateAttributes', arguments: ['image', $this->imageAttributes($items->first())]),
                    default => EditorCommand::make('insertContent', arguments: [['type' => 'image', 'attrs' => $this->imageAttributes($items->first())]]),
                };

                if ($replacing && is_array($selection) && ($selection['type'] ?? null) !== 'node') {
                    $selection['type'] = 'node';
                    $selection['anchor'] = ($selection['anchor'] ?? 1) - 1;
                    unset($selection['head']);
                }

                $component->runCommands([$command], editorSelection: $selection);
            });
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<int|string>
     */
    protected function selectedIds(array $arguments, bool $multiple): array
    {
        if (! ($arguments['replacing'] ?? false)) {
            return [];
        }

        $ids = $multiple
            ? array_column($arguments['items'] ?? [], 'id')
            : [$arguments['mediaId'] ?? null];

        return array_values(array_filter($ids, filled(...)));
    }

    /**
     * @param  list<int|string>  $ids
     * @return Collection<int, array{id: string, src: string, alt: ?string}>
     */
    protected function items(array $ids): Collection
    {
        $plugin = FilamentMediablePlugin::get();

        $media = $plugin->getModel()::query()
            ->with($plugin->getEagerLoad())
            ->whereKey($ids)
            ->get()
            ->keyBy(fn (Media $media): string => (string) $media->getKey());

        return collect($ids)
            ->map(fn (int|string $id): ?Media => $media->get((string) $id))
            ->filter()
            ->map(fn (Media $media): array => [
                'id' => (string) $media->getKey(),
                'src' => (string) $this->resolveSrc($media),
                'alt' => $this->resolveAlt($media),
            ])
            ->values();
    }

    /**
     * @param  array{id: string, src: string, alt: ?string}  $item
     * @return array{src: string, alt: ?string, mediaId: string}
     */
    protected function imageAttributes(array $item): array
    {
        return ['src' => $item['src'], 'alt' => $item['alt'], 'mediaId' => $item['id']];
    }
}
