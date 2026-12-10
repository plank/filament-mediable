<?php

namespace Plank\FilamentMediable\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Plank\Mediable\Media;

interface BrowsesDirectories
{
    /**
     * @param  class-string<Media>  $model
     * @return Collection<int, array{path: string, name: string, count: int}>
     */
    public function folders(string $model, string $disk, string $path): Collection;

    /**
     * @param  class-string<Media>  $model
     * @return Builder<Media>
     */
    public function media(string $model, string $disk, ?string $path = null): Builder;

    /**
     * @param  class-string<Media>  $model
     * @return array<int, string>
     */
    public function directories(string $model, string $disk, ?string $search = null, int $limit = 50): array;

    public function move(Media $media, string $path): void;
}
