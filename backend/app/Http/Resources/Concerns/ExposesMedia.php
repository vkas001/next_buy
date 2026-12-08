<?php

declare(strict_types=1);

namespace App\Http\Resources\Concerns;

use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Exposes Spatie media collections through API resources.
 *
 * Media rows live in the same database tier as the owning model (see the
 * tier-aware App\Models\Media), so `getFirstMedia()/getMedia()` resolve on the
 * model's connection automatically.
 */
trait ExposesMedia
{
    protected function mediaUrl(string $collection, string $conversion = ''): ?string
    {
        $model = $this->resource;

        if (! $model instanceof HasMedia) {
            return null;
        }

        $media = $model->getFirstMedia($collection);

        if ($media === null) {
            return null;
        }

        if ($conversion !== '' && $media->hasGeneratedConversion($conversion)) {
            return $media->getUrl($conversion);
        }

        return $media->getUrl();
    }

    /**
     * @return array{id: int|string, name: string, url: string, thumb: string}|null
     */
    protected function mediaFirst(string $collection): ?array
    {
        $model = $this->resource;

        if (! $model instanceof HasMedia) {
            return null;
        }

        $media = $model->getFirstMedia($collection);

        if ($media === null) {
            return null;
        }

        return [
            'id' => $media->id,
            'name' => (string) $media->name,
            'url' => $media->getUrl(),
            'thumb' => $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : $media->getUrl(),
        ];
    }

    /**
     * @return array<int, array{id: int|string, name: string, file_name: string, url: string, thumb: string}>
     */
    protected function mediaGallery(string $collection): array
    {
        $model = $this->resource;

        if (! $model instanceof HasMedia) {
            return [];
        }

        return $model->getMedia($collection)
            ->map(static fn (Media $media): array => [
                'id' => $media->id,
                'name' => (string) $media->name,
                'file_name' => (string) $media->file_name,
                'url' => $media->getUrl(),
                'thumb' => $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : $media->getUrl(),
            ])
            ->values()
            ->all();
    }
}
