<?php

namespace Plank\FilamentMediable\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Plank\FilamentMediable\Contracts\BrowsesDirectories;
use Plank\Mediable\Helpers\File;
use Plank\Mediable\Media;

class RealDirectories implements BrowsesDirectories
{
    public function folders(string $model, string $disk, string $path): Collection
    {
        $query = $model::query()->whereIsOriginal()->where('disk', $disk);

        if ($path !== '') {
            $query->where(fn (Builder $query) => $query
                ->where('directory', $path)
                ->orWhereRaw("directory like ? escape '!'", [$this->escapeLike($path).'/%']));
        }

        $prefix = $path === '' ? '' : $path.'/';

        return $query->toBase()
            ->selectRaw('directory, count(*) as aggregate')
            ->groupBy('directory')
            ->get()
            ->filter(fn (object $row): bool => $row->directory !== $path && $row->directory !== '')
            ->groupBy(fn (object $row): string => explode('/', substr($row->directory, strlen($prefix)))[0])
            ->map(fn (Collection $rows, string $name): array => [
                'path' => $prefix.$name,
                'name' => $name,
                'count' => (int) $rows->sum('aggregate'),
            ])
            ->sortKeys()
            ->values();
    }

    public function media(string $model, string $disk, ?string $path = null): Builder
    {
        return $model::query()
            ->whereIsOriginal()
            ->where('disk', $disk)
            ->when($path !== null, fn (Builder $query) => $query->where('directory', $path));
    }

    public function directories(string $model, string $disk, ?string $search = null, int $limit = 50): array
    {
        return $model::query()
            ->toBase()
            ->where('disk', $disk)
            ->where('directory', '!=', '')
            ->when($search, fn ($query) => $query->whereRaw("directory like ? escape '!'", ['%'.$this->escapeLike($search).'%']))
            ->distinct()
            ->orderBy('directory')
            ->limit($limit)
            ->pluck('directory')
            ->map(fn (mixed $directory): string => (string) $directory)
            ->values()
            ->all();
    }

    public function move(Media $media, string $path): void
    {
        $path = File::sanitizePath($path);

        $media->move($path);

        foreach ($media->getAllVariants() as $variant) {
            $variant->move($path);
        }
    }

    protected function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
