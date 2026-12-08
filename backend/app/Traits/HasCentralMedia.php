<?php

namespace App\Traits;

use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\FileAdder;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

trait HasCentralMedia
{
    use InteractsWithMedia;

    protected function getCentralConnectionName(): string
    {
        return (string) config('tenancy.database.central_connection', 'central');
    }

    /**
     * Ensure media is stored in central database and filesystem.
     */
    public function registerMediaCollections(): void
    {
        // Set the connection to central for media operations
        $this->setConnection($this->getCentralConnectionName());
    }

    /**
     * Override the addMedia method to ensure it uses central connection.
     */
    public function addMedia($file): FileAdder
    {
        // Temporarily switch to central connection
        $originalConnection = $this->getConnectionName();
        $this->setConnection($this->getCentralConnectionName());

        $fileAdder = parent::addMedia($file);

        // Restore original connection
        $this->setConnection($originalConnection);

        return $fileAdder;
    }
}
