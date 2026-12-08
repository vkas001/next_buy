<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Models\Brand;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Spatie\MediaLibrary\HasMedia;

/**
 * Shared media upload/delete endpoint for inventory entities that own images.
 *
 * The media row is written on the owning model's connection (tier-aware), so
 * brand/group/type/item/variant images stay in the company database.
 */
class MediaController extends Controller
{
    /** @var array<string, class-string<Model&HasMedia>> */
    private const MODELS = [
        'items' => Item::class,
        'item-variants' => ItemVariant::class,
        'brands' => Brand::class,
        'item-groups' => ItemGroup::class,
        'item-types' => ItemType::class,
    ];

    /** @var array<string, string> */
    private const COLLECTIONS = [
        'items' => 'gallery',
        'item-variants' => 'gallery',
        'brands' => 'logo',
        'item-groups' => 'image',
        'item-types' => 'image',
    ];

    public function store(Request $request, string $type, string $id): JsonResponse
    {
        $model = $this->resolve($type, $id);
        $collection = (string) $request->input('collection', self::COLLECTIONS[$type]);

        $request->validate([
            'file' => ['required', 'file', 'image', 'max:5120'],
        ]);

        $media = $model->addMediaFromRequest('file')->toMediaCollection($collection);

        return response()->json([
            'success' => true,
            'message' => 'Image uploaded successfully',
            'data' => [
                'id' => $media->id,
                'name' => $media->name,
                'url' => $media->getUrl(),
                'thumb' => $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : $media->getUrl(),
            ],
        ], 201);
    }

    public function destroy(string $type, string $id, string $media): JsonResponse
    {
        $model = $this->resolve($type, $id);
        $mediaItem = $model->media()->whereKey($media)->firstOrFail();

        $mediaItem->delete();

        return response()->json([
            'success' => true,
            'message' => 'Image removed successfully',
        ]);
    }

    /**
     * @return Model&HasMedia
     */
    private function resolve(string $type, string $id): Model
    {
        if (! isset(self::MODELS[$type])) {
            throw new RuntimeException('Unsupported media owner: '.$type);
        }

        $class = self::MODELS[$type];

        return $class::query()->findOrFail($id);
    }
}
