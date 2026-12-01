<?php

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Plank\FilamentMediable\Contracts\UploadsMedia;
use Plank\FilamentMediable\Pages\MediaLibrary;
use Plank\FilamentMediable\Tests\Fixtures\TestMedia;
use Plank\Mediable\Media;

function createMedia(string $filename, array $titles = [], array $attributes = []): TestMedia
{
    $media = TestMedia::query()->create($attributes + [
        'disk' => 'media',
        'directory' => '',
        'filename' => $filename,
        'extension' => 'jpg',
        'mime_type' => 'image/jpeg',
        'aggregate_type' => 'image',
        'size' => 1000,
    ]);

    foreach ($titles as $locale => $title) {
        $media->translateOrNew($locale)->title = $title;
    }

    $media->save();

    return $media;
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    Storage::fake('media');
});

it('lists original media only', function () {
    $original = createMedia('original', ['en' => 'Original']);
    $variant = createMedia('original-thumb', ['en' => 'Variant'], [
        'variant_name' => 'thumb',
        'original_media_id' => $original->getKey(),
    ]);

    Livewire::test(MediaLibrary::class)
        ->assertCanSeeTableRecords([$original])
        ->assertCanNotSeeTableRecords([$variant]);
});

it('searches by the title in any locale', function () {
    $english = createMedia('one', ['en' => 'Parliament Hill']);
    $french = createMedia('two', ['fr' => 'Colline du Parlement']);
    $other = createMedia('three', ['en' => 'Niagara Falls']);

    Livewire::test(MediaLibrary::class)
        ->searchTable('Parlement')
        ->assertCanSeeTableRecords([$french])
        ->assertCanNotSeeTableRecords([$english, $other])
        ->searchTable('Parliament')
        ->assertCanSeeTableRecords([$english])
        ->assertCanNotSeeTableRecords([$french, $other]);
});

it('uploads every file through the upload contract', function () {
    $calls = new ArrayObject;

    app()->bind(UploadsMedia::class, fn () => new class($calls) implements UploadsMedia
    {
        public function __construct(public ArrayObject $calls) {}

        public function __invoke(UploadedFile $file, string $directory = '', ?string $disk = null): Media
        {
            $this->calls[] = [$file->getClientOriginalName(), $directory, $disk];

            return createMedia('uploaded-'.count($this->calls));
        }
    });

    Livewire::test(MediaLibrary::class)
        ->callAction(TestAction::make('upload')->table(), [
            'files' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])
        ->assertHasNoActionErrors();

    expect($calls->getArrayCopy())->toBe([['a.jpg', '', 'media'], ['b.jpg', '', 'media']])
        ->and(TestMedia::query()->count())->toBe(2);
});

it('uploads with the Mediable uploader by default', function () {
    Livewire::test(MediaLibrary::class)
        ->callAction(TestAction::make('upload')->table(), [
            'files' => [UploadedFile::fake()->image('photo.jpg')],
        ]);

    expect(TestMedia::query()->where('filename', 'photo')->exists())->toBeTrue();
});

it('edits the translated metadata for every locale', function () {
    $media = createMedia('one', ['en' => 'Before']);

    Livewire::test(MediaLibrary::class)
        ->callAction(TestAction::make('edit')->table($media), [
            'en' => ['title' => 'After', 'caption' => 'A caption'],
            'fr' => ['title' => 'Apres', 'caption' => null],
        ])
        ->assertHasNoActionErrors();

    $media = $media->fresh();

    expect($media->translate('en')->title)->toBe('After')
        ->and($media->translate('en')->caption)->toBe('A caption')
        ->and($media->translate('fr')->title)->toBe('Apres');
});

it('skips locales left blank when editing', function () {
    $media = createMedia('one', ['en' => 'Before']);

    Livewire::test(MediaLibrary::class)
        ->callAction(TestAction::make('edit')->table($media), [
            'en' => ['title' => 'After', 'caption' => null],
            'fr' => ['title' => null, 'caption' => null],
        ]);

    expect($media->fresh()->hasTranslation('fr'))->toBeFalse();
});
