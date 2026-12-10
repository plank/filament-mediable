<?php

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Plank\FilamentMediable\Livewire\MediaBrowser;
use Plank\FilamentMediable\Tests\Fixtures\PostForm;
use Plank\FilamentMediable\Tests\Fixtures\TestMedia;
use Plank\FilamentMediable\Tests\Fixtures\TestPost;

function pickerMedia(string $filename, string $directory = ''): TestMedia
{
    $media = TestMedia::query()->create([
        'disk' => 'media',
        'directory' => $directory,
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

function attachedIds(TestPost $post, string $tag): array
{
    return $post->fresh()->media()->wherePivot('tag', $tag)->get()->modelKeys();
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    Storage::fake('media');
    PostForm::$saveUsing = null;
});

it('hydrates from the existing attachments in order', function () {
    [$a, $b, $c] = [pickerMedia('a'), pickerMedia('b'), pickerMedia('c')];
    $post = TestPost::query()->create();
    $post->attachMedia([$c->getKey(), $a->getKey()], 'feature');
    $post->attachMedia($b, 'social');

    Livewire::test(PostForm::class, ['post' => $post, 'multiple' => true])
        ->assertSchemaStateSet(['feature' => [$c->getKey(), $a->getKey()]])
        ->assertSee('C')
        ->assertSee('A');
});

it('attaches a single selection after the record is created', function () {
    $media = pickerMedia('hero');

    Livewire::test(PostForm::class)
        ->set('data.feature', [$media->getKey()])
        ->call('save');

    expect(attachedIds(TestPost::query()->firstOrFail(), 'feature'))->toBe([$media->getKey()]);
});

it('saves multiple selections preserving order', function () {
    [$a, $b, $c] = [pickerMedia('a'), pickerMedia('b'), pickerMedia('c')];

    Livewire::test(PostForm::class, ['multiple' => true])
        ->set('data.feature', [$c->getKey(), $a->getKey(), $b->getKey()])
        ->call('save');

    expect(attachedIds(TestPost::query()->firstOrFail(), 'feature'))->toBe([$c->getKey(), $a->getKey(), $b->getKey()]);
});

it('replaces and removes attachments without touching other tags', function () {
    [$a, $b] = [pickerMedia('a'), pickerMedia('b')];
    $post = TestPost::query()->create();
    $post->attachMedia($a, 'feature');
    $post->attachMedia($a, 'social');

    $component = Livewire::test(PostForm::class, ['post' => $post])
        ->set('data.feature', [$b->getKey()])
        ->call('save');

    expect(attachedIds($post, 'feature'))->toBe([$b->getKey()]);

    $component->set('data.feature', [])->call('save');

    expect(attachedIds($post, 'feature'))->toBe([])
        ->and(attachedIds($post, 'social'))->toBe([$a->getKey()]);
});

it('rejects more selections than allowed', function () {
    [$a, $b] = [pickerMedia('a'), pickerMedia('b')];

    Livewire::test(PostForm::class, ['multiple' => true, 'maxItems' => 1])
        ->set('data.feature', [$a->getKey(), $b->getKey()])
        ->call('save')
        ->assertHasErrors(['data.feature']);

    expect(TestPost::query()->count())->toBe(0);

    Livewire::test(PostForm::class)
        ->set('data.feature', [$a->getKey(), $b->getKey()])
        ->call('save')
        ->assertHasErrors(['data.feature']);
});

it('lets the app take over saving', function () {
    $media = pickerMedia('hero');
    $received = [];
    PostForm::$saveUsing = function (TestPost $record, array $ids, string $tag) use (&$received): void {
        $received = [$record->exists, $ids, $tag];
    };

    Livewire::test(PostForm::class)
        ->set('data.feature', [$media->getKey()])
        ->call('save');

    expect($received)->toBe([true, [$media->getKey()], 'feature'])
        ->and(attachedIds(TestPost::query()->firstOrFail(), 'feature'))->toBe([]);
});

it('renders a choose button bound to the field and opens the browser in its modal', function () {
    $media = pickerMedia('hero');

    Livewire::test(PostForm::class)
        ->assertSeeHtml("mountAction('chooseMedia'")
        ->assertSeeHtml('schemaComponent')
        ->mountAction(TestAction::make('chooseMedia')->schemaComponent('form.feature'))
        ->assertHasNoErrors();

    Route::get('/picker-modal', fn () => view('filament-mediable::forms.media-picker-modal', [
        'statePath' => 'data.feature',
        'multiple' => false,
        'maxItems' => 1,
        'selected' => [],
    ]));

    $this->get('/picker-modal')->assertOk()->assertSee('media-browser', false);

    Livewire::test(MediaBrowser::class, ['statePath' => 'data.feature'])
        ->assertCanSeeTableRecords([$media]);
});

it('renders a remove button with a valid expression for each selected media', function () {
    $media = pickerMedia('hero');
    $post = TestPost::query()->create();
    $post->attachMedia($media, 'feature');

    Livewire::test(PostForm::class, ['post' => $post])
        ->assertSeeHtml("remove('{$media->getKey()}')");
});

it('selects a single media and returns it', function () {
    $media = pickerMedia('hero');

    Livewire::test(MediaBrowser::class, ['statePath' => 'data.feature'])
        ->callTableAction('select', $media)
        ->assertDispatched('media-picked', statePath: 'data.feature', ids: [$media->getKey()]);
});

it('toggles multiple selections and confirms them', function () {
    [$a, $b, $c] = [pickerMedia('a'), pickerMedia('b'), pickerMedia('c')];

    Livewire::test(MediaBrowser::class, ['statePath' => 'data.feature', 'multiple' => true, 'maxItems' => 2])
        ->callTableAction('select', $a)
        ->callTableAction('select', $b)
        ->assertNotDispatched('media-picked')
        ->callTableAction('select', $c)
        ->assertSet('selected', [$a->getKey(), $b->getKey()])
        ->callTableAction('select', $a)
        ->assertSet('selected', [$b->getKey()])
        ->call('confirm')
        ->assertDispatched('media-picked', statePath: 'data.feature', ids: [$b->getKey()]);
});

it('shows no library management actions in selection mode', function () {
    pickerMedia('hero');

    $table = Livewire::test(MediaBrowser::class, ['statePath' => 'data.feature'])->instance()->getTable();

    expect(collect(['delete', 'move', 'edit'])->map(fn (string $name) => $table->getAction($name)))->each->toBeNull()
        ->and($table->getFlatBulkActions())->toBeEmpty();
});

it('navigates folders and searches inside the picker', function () {
    $root = pickerMedia('root');
    $nested = pickerMedia('nested', 'a');

    Livewire::test(MediaBrowser::class, ['statePath' => 'data.feature'])
        ->assertCanSeeTableRecords([$root])
        ->assertCanNotSeeTableRecords([$nested])
        ->call('openDirectory', 'a')
        ->assertCanSeeTableRecords([$nested])
        ->assertCanNotSeeTableRecords([$root])
        ->call('openDirectory', '')
        ->searchTable('Nested')
        ->assertCanSeeTableRecords([$nested])
        ->assertCanNotSeeTableRecords([$root]);
});

it('lists uploads made in the picker straight away', function () {
    $component = Livewire::test(MediaBrowser::class, ['statePath' => 'data.feature']);

    $component->callAction(TestAction::make('upload')->table(), ['files' => [UploadedFile::fake()->image('fresh.jpg')]]);

    $uploaded = TestMedia::query()->where('filename', 'fresh')->firstOrFail();

    $component->assertCanSeeTableRecords([$uploaded])
        ->callTableAction('select', $uploaded)
        ->assertDispatched('media-picked', statePath: 'data.feature', ids: [$uploaded->getKey()]);
});

it('selects and confirms a media uploaded in single mode', function () {
    $component = Livewire::test(MediaBrowser::class, ['statePath' => 'data.feature']);

    $component->callAction(TestAction::make('upload')->table(), ['files' => UploadedFile::fake()->image('fresh.jpg')]);

    $uploaded = TestMedia::query()->where('filename', 'fresh')->firstOrFail();

    $component->assertSet('selected', [$uploaded->getKey()])
        ->assertDispatched('media-picked', statePath: 'data.feature', ids: [$uploaded->getKey()]);
});

it('adds uploads to the selection in multiple mode without confirming', function () {
    $existing = pickerMedia('existing');

    $component = Livewire::test(MediaBrowser::class, ['statePath' => 'data.feature', 'multiple' => true, 'selected' => [$existing->getKey()]]);

    $component->callAction(TestAction::make('upload')->table(), ['files' => [UploadedFile::fake()->image('one.jpg'), UploadedFile::fake()->image('two.jpg')]]);

    $ids = TestMedia::query()->whereIn('filename', ['one', 'two'])->orderBy('filename')->get()->modelKeys();

    $component->assertSet('selected', [$existing->getKey(), ...$ids])
        ->assertNotDispatched('media-picked');
});

it('stops adding uploads at the item limit and warns', function () {
    $component = Livewire::test(MediaBrowser::class, ['statePath' => 'data.feature', 'multiple' => true, 'maxItems' => 1]);

    $component->callAction(TestAction::make('upload')->table(), ['files' => [UploadedFile::fake()->image('one.jpg'), UploadedFile::fake()->image('two.jpg')]]);

    expect($component->get('selected'))->toHaveCount(1);
    $component->assertNotified('You can select up to 1 items');
});
