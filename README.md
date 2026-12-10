# Filament Mediable

A Filament plugin for managing `plank/laravel-mediable` media.

## Rich editor images and galleries

The package ships a `RichContentPlugin` that adds two toolbar tools to Filament's `RichEditor`. Both open the media picker in a modal.

- `mediaImage` inserts a single image, `<img src alt data-media-id>`.
- `mediaGallery` inserts several images as `<div class="slider"><div class="bxslider"><div><img src alt data-media-id></div>…</div></div>`.

Select an inserted image or gallery and click its tool again to replace it. Clicking the gallery tool while an image is selected inserts the gallery after the image. Press Delete to remove it.

```php
use Filament\Forms\Components\RichEditor;
use Plank\FilamentMediable\RichEditor\MediaRichContentPlugin;

RichEditor::make('body')
    ->plugins([MediaRichContentPlugin::make()])
    ->toolbarButtons([
        ['bold', 'italic', 'link'],
        ['mediaImage', 'mediaGallery'],
    ]);
```

The plugin accepts hooks for the stored markup:

```php
MediaRichContentPlugin::make()
    ->srcUsing(fn (Media $media): ?string => $media->findVariant('medium')?->getUrl() ?? $media->getUrl())
    ->altUsing(fn (Media $media): ?string => $media->alt)
    ->galleryClasses(wrapper: 'slider', track: 'bxslider');
```

`srcUsing` and `altUsing` run when an image is inserted. Defaults are the original file URL and the media's `alt` attribute. Galleries parse and render the same classes in the editor and in the saved HTML.

The editor extensions are plain ES modules registered with `FilamentAsset`, so there is no build step. Publish them with:

```bash
php artisan filament:assets
```

Rich editor state must be stored as HTML, not JSON. Only `data-media-id` and `src` and `alt` are stored; captions and credits belong to the media record. Gallery slides keep no captions of their own, and `figcaption` or slider controls in legacy markup are dropped when an article is saved from the editor.
