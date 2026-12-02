<?php

use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Plank\FilamentMediable\Livewire\MediaBrowser;
use Plank\FilamentMediable\RichEditor\MediaRichContentPlugin;
use Plank\FilamentMediable\Tests\Fixtures\BodyForm;
use Plank\FilamentMediable\Tests\Fixtures\TestMedia;

function roundTrip(string $html, ?MediaRichContentPlugin $plugin = null): string
{
    return RichContentRenderer::make($html)
        ->plugins([$plugin ?? MediaRichContentPlugin::make()])
        ->getEditor()
        ->setContent($html)
        ->getHtml();
}

function bodyMedia(string $filename, ?string $alt = null): TestMedia
{
    $media = TestMedia::query()->create([
        'disk' => 'media',
        'directory' => '',
        'filename' => $filename,
        'extension' => 'jpg',
        'mime_type' => 'image/jpeg',
        'aggregate_type' => 'image',
        'size' => 1000,
    ]);

    $media->translateOrNew('en')->title = ucfirst($filename);
    $media->save();

    return $media;
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    Storage::fake('media');
});

it('keeps data-media-id on a single image through the editor round trip', function () {
    $html = roundTrip('<p>Hello</p><img src="/a.webp" alt="A" data-media-id="abc-1"><p>End</p>');

    expect($html)->toContain('data-media-id="abc-1"')
        ->toContain('src="/a.webp"')
        ->toContain('alt="A"');
});

it('still parses images that have no media id', function () {
    expect(roundTrip('<img src="/legacy.jpg" title="T" alt="L">'))->toContain('src="/legacy.jpg"')->not->toContain('data-media-id');
});

it('round trips the legacy gallery markup with media ids', function () {
    $html = roundTrip('<div class="slider"><div class="bxslider"><div><img src="/a.webp" alt="A" data-media-id="u-1"></div><div><img src="/b.webp" alt="" data-media-id="u-2"></div></div></div>');

    expect($html)->toBe('<div class="slider"><div class="bxslider"><div><img src="/a.webp" alt="A" data-media-id="u-1"></div><div><img src="/b.webp" alt="" data-media-id="u-2"></div></div></div>');
});

it('parses a legacy gallery without media ids and drops captions and controls', function () {
    $html = roundTrip('<div class="slider"><div class="bxslider"><div><img src="/a.jpg" title="T" alt="A"><figcaption>cap</figcaption></div><div><img src="/b.jpg"></div></div><div class="bxslider-controls"><a href="#">Prev</a></div></div><p>After</p>');

    expect($html)->toBe('<div class="slider"><div class="bxslider"><div><img src="/a.jpg" alt="A"></div><div><img src="/b.jpg" alt=""></div></div></div><p>After</p>');
});

it('leaves other divs alone and escapes gallery attributes', function () {
    expect(roundTrip('<div class="other"><p>Text</p></div>'))->not->toContain('class="slider"');

    $document = RichContentRenderer::make('')->plugins([MediaRichContentPlugin::make()])->getEditor()->setContent([
        'type' => 'doc',
        'content' => [['type' => 'mediaGallery', 'attrs' => ['items' => [['id' => 'x"y', 'src' => '/a.jpg?"><script>', 'alt' => '"><b>']]]]],
    ])->getHtml();

    expect($document)->not->toContain('<script>')->not->toContain('<b>');
});

it('honours custom gallery classes', function () {
    $plugin = MediaRichContentPlugin::make()->galleryClasses('gallery', 'track');

    expect(roundTrip('<div class="gallery"><div class="track"><div><img src="/a.jpg" data-media-id="u-1"></div></div></div>', $plugin))
        ->toBe('<div class="gallery"><div class="track"><div><img src="/a.jpg" alt="" data-media-id="u-1"></div></div></div>');
});

it('registers both tools and the script assets with the gallery class options', function () {
    $plugin = MediaRichContentPlugin::make()->galleryClasses('gallery', 'track');

    expect(collect($plugin->getEditorTools())->map->getName()->all())->toBe(['mediaImage', 'mediaGallery'])
        ->and(collect($plugin->getEditorActions())->map->getName()->all())->toBe(['mediaImage', 'mediaGallery'])
        ->and($plugin->getTipTapJsExtensions())->toHaveCount(2)
        ->and($plugin->getTipTapJsExtensions()[0])->toContain('media-id.js')
        ->and($plugin->getTipTapJsExtensions()[1])->toContain('media-gallery.js')->toContain('wrapper=gallery')->toContain('track=track')
        ->and($plugin->getTipTapPhpExtensions())->toHaveCount(2);
});

it('mounts the picker actions and renders the browser view with the picked event listener', function () {
    $media = bodyMedia('hero');

    foreach (['mediaImage' => false, 'mediaGallery' => true] as $action => $multiple) {
        $component = Livewire::test(BodyForm::class)
            ->assertSeeHtml('aria-label="'.($multiple ? 'Insert gallery' : 'Insert image').'"')
            ->call('mountAction', $action, ['editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1]], ['schemaComponent' => 'form.body'])
            ->assertHasNoErrors();

        expect(collect($component->instance()->mountedActions)->pluck('name')->all())->toBe([$action]);
    }

    Route::get('/rich-editor-modal', fn () => view('filament-mediable::rich-editor.media-picker-modal', [
        'statePath' => 'data.body.media-mediaImage',
        'multiple' => false,
        'maxItems' => 1,
        'selected' => [],
    ]));

    $this->get('/rich-editor-modal')->assertOk()
        ->assertSee('media-picked.window', false)
        ->assertSee('callMountedAction', false)
        ->assertSee('media-browser', false);

    Livewire::test(MediaBrowser::class, ['statePath' => 'data.body.media-mediaImage'])->assertCanSeeTableRecords([$media]);
});

it('inserts a single image with its media id', function () {
    $media = bodyMedia('hero');

    Livewire::test(BodyForm::class)
        ->call('mountAction', 'mediaImage', ['editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1]], ['schemaComponent' => 'form.body'])
        ->callMountedAction(['ids' => [$media->getKey()]])
        ->assertDispatched('run-rich-editor-commands', fn (string $event, array $params): bool => $params['commands'][0]['name'] === 'insertContent'
            && $params['commands'][0]['arguments'][0]['type'] === 'image'
            && $params['commands'][0]['arguments'][0]['attrs']['mediaId'] === (string) $media->getKey()
            && str_contains($params['commands'][0]['arguments'][0]['attrs']['src'], 'hero.jpg'));
});

it('inserts a gallery keeping the picked order', function () {
    [$a, $b] = [bodyMedia('a'), bodyMedia('b')];

    Livewire::test(BodyForm::class)
        ->call('mountAction', 'mediaGallery', ['editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1]], ['schemaComponent' => 'form.body'])
        ->callMountedAction(['ids' => [$b->getKey(), $a->getKey()]])
        ->assertDispatched('run-rich-editor-commands', fn (string $event, array $params): bool => $params['commands'][0]['arguments'][0]['type'] === 'mediaGallery'
            && array_column($params['commands'][0]['arguments'][0]['attrs']['items'], 'id') === [(string) $b->getKey(), (string) $a->getKey()]);
});

it('replaces the selected image and gallery in place', function () {
    [$a, $b] = [bodyMedia('a'), bodyMedia('b')];
    $selection = ['type' => 'node', 'anchor' => 3];

    Livewire::test(BodyForm::class)
        ->call('mountAction', 'mediaImage', ['editorSelection' => $selection, 'replacing' => true, 'mediaId' => (string) $a->getKey()], ['schemaComponent' => 'form.body'])
        ->callMountedAction(['ids' => [$b->getKey()]])
        ->assertDispatched('run-rich-editor-commands', fn (string $event, array $params): bool => $params['commands'][0]['name'] === 'updateAttributes'
            && $params['commands'][0]['arguments'][0] === 'image'
            && $params['commands'][0]['arguments'][1]['mediaId'] === (string) $b->getKey()
            && $params['editorSelection'] === $selection);

    Livewire::test(BodyForm::class)
        ->call('mountAction', 'mediaGallery', ['editorSelection' => $selection, 'replacing' => true, 'items' => [['id' => (string) $a->getKey()]]], ['schemaComponent' => 'form.body'])
        ->callMountedAction(['ids' => [$a->getKey(), $b->getKey()]])
        ->assertDispatched('run-rich-editor-commands', fn (string $event, array $params): bool => $params['commands'][0]['name'] === 'updateAttributes'
            && $params['commands'][0]['arguments'][0] === 'mediaGallery'
            && count($params['commands'][0]['arguments'][1]['items']) === 2);
});

it('turns a text selection into a node selection when replacing an image', function () {
    $media = bodyMedia('a');

    Livewire::test(BodyForm::class)
        ->call('mountAction', 'mediaImage', ['editorSelection' => ['type' => 'text', 'anchor' => 4, 'head' => 4], 'replacing' => true], ['schemaComponent' => 'form.body'])
        ->callMountedAction(['ids' => [$media->getKey()]])
        ->assertDispatched('run-rich-editor-commands', fn (string $event, array $params): bool => $params['editorSelection'] === ['type' => 'node', 'anchor' => 3]);
});

it('uses custom src and alt resolvers and skips missing media', function () {
    $media = bodyMedia('hero');
    $plugin = MediaRichContentPlugin::make()
        ->srcUsing(fn ($media): string => '/cdn/'.$media->filename.'.webp')
        ->altUsing(fn ($media): string => 'Alt for '.$media->filename);

    $items = (new ReflectionMethod($plugin, 'items'))->invoke($plugin, [$media->getKey(), 'missing']);

    expect($items->all())->toBe([['id' => (string) $media->getKey(), 'src' => '/cdn/hero.webp', 'alt' => 'Alt for hero']]);
});

it('preselects the media being replaced in the picker', function () {
    $plugin = MediaRichContentPlugin::make();
    $method = new ReflectionMethod($plugin, 'selectedIds');

    expect($method->invoke($plugin, ['replacing' => true, 'mediaId' => 'a'], false))->toBe(['a'])
        ->and($method->invoke($plugin, ['replacing' => true, 'items' => [['id' => 'a'], ['id' => null], ['id' => 'b']]], true))->toBe(['a', 'b'])
        ->and($method->invoke($plugin, ['items' => [['id' => 'a']]], true))->toBe([]);
});

it('inserts a gallery after a selected image instead of replacing it', function () {
    [$a, $b] = [bodyMedia('a'), bodyMedia('b')];

    Livewire::test(BodyForm::class)
        ->call('mountAction', 'mediaGallery', ['editorSelection' => ['type' => 'node', 'anchor' => 3], 'replacing' => false, 'items' => [], 'afterPosition' => 4], ['schemaComponent' => 'form.body'])
        ->callMountedAction(['ids' => [$a->getKey(), $b->getKey()]])
        ->assertDispatched('run-rich-editor-commands', fn (string $event, array $params): bool => $params['commands'][0]['name'] === 'insertContentAt'
            && $params['commands'][0]['arguments'][0] === 4
            && $params['commands'][0]['arguments'][1]['type'] === 'mediaGallery');
});
