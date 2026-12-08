<?php

namespace App\Traits;

use App\Models\Media;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\MediaLibrary\InteractsWithMedia;

trait HasTenantMedia
{
    use InteractsWithMedia;

    /**
     * Resolve the media relation on the owning model's connection so media rows
     * live in the same database tier as the model (company DB for company-scoped
     * models), not the central default connection.
     *
     * The connection-aware {@see Media} model handles the queued /
     * standalone case; this guarantees it for `::on('company')` writes too.
     */
    public function media(): MorphMany
    {
        $relation = $this->morphMany(config('media-library.media_model'), 'model');

        $relation->getRelated()->setConnection($this->getConnectionName());

        return $relation;
    }
}
