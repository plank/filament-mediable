<?php

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Plank\FilamentMediable\Contracts\BrowsesDirectories;
use Plank\FilamentMediable\FilamentMediablePlugin;
use Plank\FilamentMediable\Pages\MediaLibrary;
use Plank\FilamentMediable\Tests\Fixtures\TestMedia;
use Plank\Mediable\Media;

function storedMedia(string $directory, string $filename, ?TestMedia $original = null): TestMedia
{
    $media = TestMedia::query()->create([
        'disk' => 'media',
        'directory' => $directory,
        'filename' => $filename,
        'extension' => 'jpg',
        'mime_type' => 'image/jpeg',
        'aggregate_type' => 'image',
        'size' => 1000,
        'variant_name' => $original ? 'thumb' : null,
        'original_media_id' => $original?->getKey(),
    ]);

    Storage::disk('media')->put($media->getDiskPath(), 'x');

    return $media;
}

function attach(Media $media, string $type = 'post', int $id = 1): void
{
    DB::table('mediables')->insert(['media_id' => $media->getKey(), 'mediable_type' => $type, 'mediable_id' => $id, 'tag' => 'feature', 'order' => 1]);
}

function createStoredWithTitle(string $directory, string $filename, string $title): TestMedia
{
    $media = storedMedia($directory, $filename);
    $media->translateOrNew('en')->title = $title;
    $media->save();

    return $media;
}

function listedKeys($component): array
{
    return $component->instance()->getTableRecords()->keys()->all();
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    Storage::fake('media');
});

it('derives immediate sub-folders with recursive counts', function () {
    storedMedia('a', 'one');
    storedMedia('a/b', 'two');
    storedMedia('a/b/c', 'three');
    storedMedia('d', 'four');
    storedMedia('ab', 'five');
    storedMedia('a_b', 'six');

    $folders = fn (string $path) => app(BrowsesDirectories::class)
        ->folders(TestMedia::class, 'media', $path)
        ->mapWithKeys(fn (array $folder): array => [$folder['path'] => $folder['count']])
        ->all();

    expect($folders(''))->toBe(['a' => 3, 'a_b' => 1, 'ab' => 1, 'd' => 1])
        ->and($folders('a'))->toBe(['a/b' => 2])
        ->and($folders('a/b'))->toBe(['a/b/c' => 1])
        ->and($folders('a/b/c'))->toBe([])
        ->and($folders('a_'))->toBe([]);
});

it('does not count variants as files in a folder', function () {
    $original = storedMedia('a/b', 'one');
    storedMedia('a/b', 'one-thumb', $original);

    expect(app(BrowsesDirectories::class)->folders(TestMedia::class, 'media', 'a')->first()['count'])->toBe(1);
});

it('lists only the media in the current directory', function () {
    $inside = storedMedia('a', 'one');
    $nested = storedMedia('a/b', 'two');
    $root = storedMedia('', 'three');

    Livewire::test(MediaLibrary::class)
        ->assertCanSeeTableRecords([$root])
        ->assertCanNotSeeTableRecords([$inside, $nested])
        ->call('openDirectory', 'a')
        ->assertSet('directory', 'a')
        ->assertCanSeeTableRecords([$inside])
        ->assertCanNotSeeTableRecords([$nested, $root]);
});

it('reads the directory from the query string and builds breadcrumbs', function () {
    storedMedia('a/b', 'one');

    $component = Livewire::withQueryParams(['directory' => 'a/b'])->test(MediaLibrary::class);

    expect($component->instance()->breadcrumbs)->toBe([['name' => 'a', 'path' => 'a'], ['name' => 'b', 'path' => 'a/b']]);
});

it('searches all directories and shows where each match lives', function () {
    $inside = createStoredWithTitle('a', 'one', 'Parliament Hill');
    $outside = createStoredWithTitle('b/c', 'two', 'Parliament Square');
    $other = createStoredWithTitle('b', 'three', 'Niagara Falls');

    Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->searchTable('Parliament')
        ->assertCanSeeTableRecords([$inside, $outside])
        ->assertCanNotSeeTableRecords([$other])
        ->assertSee('b/c · image/jpeg')
        ->searchTable('')
        ->assertCanSeeTableRecords([$inside])
        ->assertCanNotSeeTableRecords([$outside, $other]);
});

it('shows folders in the table before the media', function () {
    storedMedia('a', 'one');
    storedMedia('b', 'two');
    $root = storedMedia('', 'three');

    $records = Livewire::test(MediaLibrary::class)
        ->assertCanSeeTableRecords([$root])
        ->assertSee('1 file')
        ->instance()->getTableRecords();

    expect($records->keys()->all())->toBe(['folder:a', 'folder:b', $root->getKey()])
        ->and($records->first())->toMatchArray(['path' => 'a', 'name' => 'a', 'count' => 1]);
});

it('hides folders while searching', function () {
    storedMedia('a', 'one');
    createStoredWithTitle('', 'two', 'Match');

    $records = Livewire::test(MediaLibrary::class)->searchTable('Match')->instance()->getTableRecords();

    expect($records->keys()->all())->toHaveCount(1)
        ->and($records->first())->toBeInstanceOf(TestMedia::class);
});

it('paginates folders and media as one list', function () {
    storedMedia('a', 'one');
    storedMedia('b', 'two');
    $first = storedMedia('', 'three');
    $second = storedMedia('', 'four');

    $component = Livewire::test(MediaLibrary::class)->set('tableRecordsPerPage', 3);

    expect($component->instance()->getTableRecords()->keys()->all())->toHaveCount(3)
        ->and($component->instance()->getTableRecords()->total())->toBe(4);

    $component->call('gotoPage', 2, 'tableRecordsPerPage');
});

it('opens a folder from its row action', function () {
    storedMedia('a/b', 'one');

    Livewire::test(MediaLibrary::class)
        ->callAction(TestAction::make('openFolder')->table('folder:a'))
        ->assertSet('directory', 'a');
});

it('does not allow folders to be selected or acted on', function () {
    storedMedia('a', 'one');

    Livewire::test(MediaLibrary::class)
        ->assertTableActionHidden('edit', 'folder:a')
        ->assertTableActionHidden('move', 'folder:a')
        ->assertTableActionHidden('delete', 'folder:a')
        ->assertTableActionVisible('openFolder', 'folder:a');
});

it('opens a new folder without storing it', function () {
    Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->callAction(TestAction::make('newFolder')->table(), ['name' => 'New Folder'])
        ->assertHasNoActionErrors()
        ->assertSet('directory', 'a/New-Folder');

    expect(TestMedia::query()->count())->toBe(0);
});

it('uploads into the current directory', function () {
    Livewire::withQueryParams(['directory' => 'a/b'])->test(MediaLibrary::class)
        ->callAction(TestAction::make('upload')->table(), ['files' => [UploadedFile::fake()->image('photo.jpg')]]);

    $media = TestMedia::query()->where('filename', 'photo')->first();

    expect($media->directory)->toBe('a/b');
    Storage::disk('media')->assertExists('a/b/photo.jpg');
});

it('moves the file, the row and the variants', function () {
    $original = storedMedia('a', 'photo');
    $variant = storedMedia('a', 'photo-thumb', $original);

    Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->callAction(TestAction::make('move')->table($original), ['directory' => 'x/y z'])
        ->assertHasNoActionErrors();

    expect($original->fresh()->directory)->toBe('x/y-z')
        ->and($variant->fresh()->directory)->toBe('x/y-z');
    Storage::disk('media')->assertExists(['x/y-z/photo.jpg', 'x/y-z/photo-thumb.jpg']);
    Storage::disk('media')->assertMissing(['a/photo.jpg', 'a/photo-thumb.jpg']);
});

it('moves to the root', function () {
    $media = storedMedia('a', 'photo');

    Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->callAction(TestAction::make('move')->table($media), ['directory' => '/']);

    expect($media->fresh()->directory)->toBe('');
    Storage::disk('media')->assertExists('photo.jpg');
});

it('moves media in bulk and reports conflicts', function () {
    $first = storedMedia('a', 'one');
    $second = storedMedia('a', 'two');
    storedMedia('b', 'two');

    $component = Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->selectTableRecords([$first->getKey(), $second->getKey()])
        ->callAction(TestAction::make('bulkMove')->table()->bulk(), ['directory' => 'b']);

    expect($first->fresh()->directory)->toBe('b')
        ->and($second->fresh()->directory)->toBe('a');

    $component->assertNotified('Moved 1, 1 failed because a file already exists there');
});

it('offers existing directories and a typed new path when moving', function () {
    storedMedia('a', 'one');
    storedMedia('abc', 'two');

    $directories = app(BrowsesDirectories::class);

    expect($directories->directories(TestMedia::class, 'media', 'b'))->toBe(['abc']);

    $options = fn (?string $search) => (new ReflectionMethod(MediaLibrary::class, 'directoryOptions'))
        ->invoke(new MediaLibrary, $search);

    expect($options(null))->toBe(['/' => '/ (root)', 'a' => 'a', 'abc' => 'abc'])
        ->and($options('new dir'))->toBe(['new-dir' => 'New folder: new-dir']);
});

it('offers the current folder as a move destination even when it holds no media', function () {
    storedMedia('a', 'one');

    $options = fn (?string $search) => (new ReflectionMethod(MediaLibrary::class, 'directoryOptions'))
        ->invoke(Livewire::withQueryParams(['directory' => 'fresh'])->test(MediaLibrary::class)->instance(), $search);

    expect($options(null))->toBe(['/' => '/ (root)', 'a' => 'a', 'fresh' => 'fresh'])
        ->and($options('fresh'))->toBe(['fresh' => 'fresh'])
        ->and($options('zzz'))->toBe(['zzz' => 'New folder: zzz']);
});

it('refuses to delete media attached to content', function () {
    $media = storedMedia('a', 'one');
    attach($media, 'App\\Models\\Article', 3);

    Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->mountAction(TestAction::make('delete')->table($media))
        ->assertMountedActionModalSee('1x Article')
        ->assertMountedActionModalDontSee('App\\Models\\Article');

    Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->callAction(TestAction::make('delete')->table($media), ['deleteAttached' => false]);

    expect($media->fresh())->not->toBeNull();
    Storage::disk('media')->assertExists('a/one.jpg');
});

it('detaches and deletes media attached to content', function () {
    $media = storedMedia('a', 'one');
    attach($media);

    Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->callAction(TestAction::make('delete')->table($media), ['deleteAttached' => true]);

    expect(TestMedia::query()->count())->toBe(0)
        ->and(DB::table('mediables')->count())->toBe(0);
    Storage::disk('media')->assertMissing('a/one.jpg');
});

it('deletes variant files with their original', function () {
    $original = storedMedia('a', 'photo');
    storedMedia('a', 'photo-thumb', $original);

    Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->callAction(TestAction::make('delete')->table($original));

    expect(TestMedia::query()->count())->toBe(0);
    Storage::disk('media')->assertMissing(['a/photo.jpg', 'a/photo-thumb.jpg']);
});

it('deletes in bulk and keeps attached media', function () {
    $free = storedMedia('a', 'one');
    $attached = storedMedia('a', 'two');
    attach($attached);

    Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->selectTableRecords([$free->getKey(), $attached->getKey()])
        ->callAction(TestAction::make('bulkDelete')->table()->bulk(), []);

    expect($free->fresh())->toBeNull()
        ->and($attached->fresh())->not->toBeNull();
});

it('reads folders through the contract so another implementation can replace it', function () {
    app()->bind(BrowsesDirectories::class, fn () => new class implements BrowsesDirectories
    {
        public function folders(string $model, string $disk, string $path): Collection
        {
            return collect([['path' => 'virtual', 'name' => 'Virtual', 'count' => 7]]);
        }

        public function media(string $model, string $disk, ?string $path = null): Builder
        {
            return $model::query()->where('filename', 'fake-only');
        }

        public function directories(string $model, string $disk, ?string $search = null, int $limit = 50): array
        {
            return [];
        }

        public function move(Media $media, string $path): void {}
    });

    $real = storedMedia('', 'real');
    $fake = storedMedia('elsewhere', 'fake-only');

    Livewire::test(MediaLibrary::class)
        ->assertSee('Virtual')
        ->assertSee('7 files')
        ->assertCanSeeTableRecords([$fake])
        ->assertCanNotSeeTableRecords([$real]);
});

it('previews with the callback and eager loads relations', function () {
    $original = storedMedia('', 'photo');
    storedMedia('', 'photo-thumb', $original);

    $plugin = FilamentMediablePlugin::get()
        ->previewUsing(fn (Media $media): string => 'https://cdn.test/'.$media->filename)
        ->eagerLoad(['variants']);

    expect($plugin->getPreviewUrl($original))->toBe('https://cdn.test/photo');

    $component = Livewire::test(MediaLibrary::class)->assertCanSeeTableRecords([$original]);

    expect($component->instance()->getTableRecords()->first()->relationLoaded('variants'))->toBeTrue();
});

it('previews with the original url by default', function () {
    $media = storedMedia('a', 'photo');

    expect(FilamentMediablePlugin::get()->getPreviewUrl($media))->toBe($media->getUrl());
});

it('lists the records of the folder after opening it', function () {
    $root = storedMedia('', 'root');
    $inside = storedMedia('a', 'inside');

    $component = Livewire::test(MediaLibrary::class);

    expect(listedKeys($component))->toBe(['folder:a', $root->getKey()]);

    $component->callAction(TestAction::make('openFolder')->table('folder:a'));

    expect(listedKeys($component))->toBe([$inside->getKey()]);

    $component->call('openDirectory', '');

    expect(listedKeys($component))->toBe(['folder:a', $root->getKey()]);
});

it('removes a deleted record from the listed records', function () {
    $keep = storedMedia('a', 'keep');
    $gone = storedMedia('a', 'gone');

    $component = Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class);

    expect(listedKeys($component))->toContain($gone->getKey());

    $component->callAction(TestAction::make('delete')->table($gone));

    expect(listedKeys($component))->toBe([$keep->getKey()]);
});

it('removes bulk deleted records from the listed records', function () {
    $keep = storedMedia('a', 'keep');
    $first = storedMedia('a', 'one');
    $second = storedMedia('a', 'two');

    $component = Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->selectTableRecords([$first->getKey(), $second->getKey()])
        ->callAction(TestAction::make('bulkDelete')->table()->bulk(), []);

    expect(listedKeys($component))->toBe([$keep->getKey()]);
});

it('removes moved records from the listed records', function () {
    $keep = storedMedia('a', 'keep');
    $moved = storedMedia('a', 'moved');

    $component = Livewire::withQueryParams(['directory' => 'a'])->test(MediaLibrary::class)
        ->callAction(TestAction::make('move')->table($moved), ['directory' => 'b']);

    expect(listedKeys($component))->toBe([$keep->getKey()]);
});

it('uses edit for media and open for folders as the click action', function () {
    $media = storedMedia('', 'one');
    storedMedia('a', 'two');

    $table = Livewire::test(MediaLibrary::class)->instance()->getTable();

    expect($table->getRecordAction($media))->toBe('edit')
        ->and($table->getRecordAction(['path' => 'a']))->toBe('openFolder');
});
