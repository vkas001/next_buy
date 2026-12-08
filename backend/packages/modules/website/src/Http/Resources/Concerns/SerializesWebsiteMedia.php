<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Resources\Concerns;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Serializes Spatie media collections to public URLs. Only URLs are exposed —
 * never media ids, file paths, disks, or conversion internals.
 *
 * Used inside a JsonResource, so `$this->getMedia()` is delegated to the
 * underlying model.
 */
trait SerializesWebsiteMedia
{
    protected function mediaUrl(string $collection): ?string
    {
        $url = $this->getFirstMediaUrl($collection);

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * @return list<string>
     */
    protected function mediaUrls(string $collection): array
    {
        return $this->getMedia($collection)
            ->map(static fn (Media $media): string => $media->getUrl())
            ->values()
            ->all();
    }
}
