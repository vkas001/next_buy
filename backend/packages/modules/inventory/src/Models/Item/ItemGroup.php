<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use App\Traits\HasTenantMedia;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;

class ItemGroup extends Model implements HasMedia
{
    use CompanyScoped, HasFactory, HasTenantMedia, SoftDeletes;

    protected bool $needsDescendantUpdate = false;

    protected ?string $oldPathForUpdate = null;

    protected $fillable = [
        'name',
        'alias',
        'print_name',
        'code',
        'description',
        'parent_id',
        'tax_category_id',
        'is_primary',
        'is_default',
        'is_system',
        'is_active',
        'display_order',
        'metadata',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'is_default' => 'boolean',
        'is_system' => 'boolean',
        'is_active' => 'boolean',
        'display_order' => 'integer',
        'depth' => 'integer',
        'metadata' => 'array',
    ];

    protected static function booted()
    {
        parent::booted(); // Good practice to always call the parent

        static::creating(function ($group) {
            // Set temporary values, will be fixed after creation
            $group->path = 'pending';
            $group->depth = $group->parent_id ?
                static::find($group->parent_id)->depth + 1 : 0;
        });

        static::created(function ($group) {
            // Now we have ID, rebuild correct path
            if ($group->parent_id) {
                $parent = static::find($group->parent_id);
                $group->path = $parent->path.$group->id.'/';
            } else {
                $group->path = '/'.$group->id.'/';
            }
            $group->saveQuietly();
        });

        static::updating(function ($group) {
            if ($group->isDirty('parent_id')) {
                $oldParentId = $group->getOriginal('parent_id');
                $newParentId = $group->parent_id;

                // Prevent circular references
                if ($newParentId && $group->isDescendantOf($newParentId)) {
                    throw new \Exception('Cannot set parent that creates a circular reference');
                }

                // Recalculate path and depth
                $oldPath = $group->getOriginal('path');

                if ($newParentId) {
                    $parent = static::find($newParentId);
                    $group->path = $parent->path.$group->id.'/';
                    $group->depth = $parent->depth + 1;
                } else {
                    $group->path = '/'.$group->id.'/';
                    $group->depth = 0;
                }

                // Queue descendant updates
                $group->needsDescendantUpdate = true;
                $group->oldPathForUpdate = $oldPath;
            }
        });

        static::updated(function ($group) {
            if ($group->needsDescendantUpdate) {
                $group->updateDescendantsPaths($group->oldPathForUpdate);
            }
        });

        static::deleting(function ($group) {
            // Option 1: Move children to parent
            if ($group->parent_id) {
                $group->children()->update(['parent_id' => $group->parent_id]);
            } else {
                // Option 2: Or make children root level
                $group->children()->update(['parent_id' => null]);
            }

            // Option 3: Cascade delete (uncomment if needed)
            // $group->children()->delete();
        });
    }

    public function updateDescendantsPaths($oldPath)
    {
        $newPath = $this->path;
        $depthDiff = $this->depth - $this->getOriginal('depth');

        if (! $oldPath || ! $newPath || $oldPath === $newPath) {
            return;
        }

        // Use chunk for large datasets
        static::where('path', 'LIKE', $oldPath.'%')
            ->where('id', '!=', $this->id)
            ->chunk(100, function ($descendants) use ($oldPath, $newPath, $depthDiff) {
                foreach ($descendants as $descendant) {
                    $descendant->path = str_replace($oldPath, $newPath, $descendant->path);
                    $descendant->depth += $depthDiff;
                    $descendant->saveQuietly();
                }
            });
    }

    public function isDescendantOf($parentId)
    {
        if (! $parentId) {
            return false;
        }

        $parent = static::find($parentId);
        if (! $parent) {
            return false;
        }

        return str_starts_with($this->path ?? '', $parent->path);
    }

    public function saveQuietly(array $options = []): bool
    {
        return static::withoutEvents(function () use ($options) {
            return $this->save($options);
        });
    }

    // Relationships
    public function parent()
    {
        return $this->belongsTo(ItemGroup::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(ItemGroup::class, 'parent_id')->orderBy('display_order');
    }

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class);
    }

    public function items()
    {
        return $this->hasMany(Item::class, 'item_group_id');
    }

    // Helper methods
    public function getFullPathAttribute()
    {
        if (! $this->path) {
            return $this->name;
        }

        $ids = array_filter(explode('/', $this->path), fn ($v) => $v !== '');
        $names = static::whereIn('id', $ids)->orderBy('depth')->pluck('name')->toArray();
        $names[] = $this->name;

        return implode(' > ', $names);
    }

    public function scopeRoots($query)
    {
        return $query->whereNull('parent_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('depth')->orderBy('display_order')->orderBy('name');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml']);
    }

    public function registerMediaConversions($media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(200)
            ->height(200)
            ->sharpen(10)
            ->performOnCollections('image');
    }
}
