<?php

namespace Plank\FilamentMediable\Contracts;

use Illuminate\Http\UploadedFile;
use Plank\Mediable\Media;

interface UploadsMedia
{
    public function __invoke(UploadedFile $file, string $directory = '', ?string $disk = null): Media;
}
