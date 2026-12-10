<?php

namespace Plank\FilamentMediable\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Plank\Mediable\Media;

class DeleteMedia
{
    /**
     * @param  Collection<array-key, Media>  $media
     * @return array{deleted: int, skipped: int}
     */
    public function __invoke(Collection $media, bool $deleteAttached = false): array
    {
        $attached = $this->attachedIds($media);
        $deleted = 0;
        $skipped = 0;

        foreach ($media as $item) {
            $isAttached = in_array((string) $item->getKey(), $attached, true);

            if ($isAttached && ! $deleteAttached) {
                $skipped++;

                continue;
            }

            if ($isAttached) {
                $this->table()->where('media_id', $item->getKey())->delete();
            }

            $item->variants()->get()->each->delete();
            $item->delete();
            $deleted++;
        }

        return ['deleted' => $deleted, 'skipped' => $skipped];
    }

    /**
     * @param  Collection<array-key, Media>  $media
     * @return array<string, int>
     */
    public function attachments(Collection $media): array
    {
        return $this->table()
            ->whereIn('media_id', $media->map(fn (Media $item): mixed => $item->getKey())->all())
            ->selectRaw('mediable_type, count(*) as aggregate')
            ->groupBy('mediable_type')
            ->pluck('aggregate', 'mediable_type')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * @param  Collection<array-key, Media>  $media
     * @return array<int, string>
     */
    protected function attachedIds(Collection $media): array
    {
        return $this->table()
            ->whereIn('media_id', $media->map(fn (Media $item): mixed => $item->getKey())->all())
            ->distinct()
            ->pluck('media_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->values()
            ->all();
    }

    protected function table(): Builder
    {
        return DB::connection(config('mediable.connection_name'))->table(config('mediable.mediables_table', 'mediables'));
    }
}
