<?php

namespace Plank\FilamentMediable\Actions;

use Illuminate\Http\UploadedFile;
use Plank\FilamentMediable\Contracts\UploadsMedia;
use Plank\Mediable\Facades\MediaUploader;
use Plank\Mediable\Media;

class UploadWithMediaUploader implements UploadsMedia
{
    public function __invoke(UploadedFile $file, string $directory = '', ?string $disk = null): Media
    {
        return MediaUploader::fromSource($file)
            ->toDestination($disk ?? config('mediable.default_disk'), $directory)
            ->upload();
    }
}
