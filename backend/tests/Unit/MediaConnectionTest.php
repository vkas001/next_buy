<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Media;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use Tests\TestCase;

/**
 * Guards the tier-aware media wiring: the configured media model is our
 * subclass, and a company-scoped model's media relation resolves on the
 * company connection (so media rows don't leak into the central DB).
 */
class MediaConnectionTest extends TestCase
{
    public function test_media_model_is_the_tier_aware_subclass(): void
    {
        $this->assertSame(Media::class, config('media-library.media_model'));
        $this->assertSame(Media::class, config('media-library.temporary_upload_model'));
        $this->assertTrue(is_subclass_of(Media::class, SpatieMedia::class));
    }

    public function test_media_relation_uses_the_owning_models_connection(): void
    {
        $item = new Item;
        $item->setConnection('company');

        $this->assertSame('company', $item->media()->getRelated()->getConnectionName());
    }
}
