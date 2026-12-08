<?php

namespace Ibiz\Modules\Accounting\Models;

use App\Traits\TenantScoped;
use Database\Factories\Tenant\Accounting\AccountGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AccountGroup extends Model
{
    use HasFactory, SoftDeletes;

    /** @use HasFactory<AccountGroupFactory> */
    use TenantScoped;

    protected bool $needsDescendantUpdate = false;

    protected ?string $oldPathForUpdate = null;

    protected $fillable = [
        'name',
        'alias',
        'code',
        'description',
        'group_nature',
        'normal_balance_type',
        'parent_id',
        'path',
        'depth',
        'display_order',
        'is_system',
        'is_default',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_default' => 'boolean',
    ];

    /**
     * AccountGroup belongs to a branch
     */
    protected static function booted()
    {
        static::creating(function ($group) {
            // Set a temporary path, will be fixed after creation
            $group->path = 'pending';
            $group->depth = $group->parent_id ?
                static::find($group->parent_id)->depth + 1 : 0;
        });

        static::created(function ($group) {
            // Now we have ID, rebuild the correct path
            $group->path = $group->parent_id ?
                static::find($group->parent_id)->path.$group->id.'/' :
                '/'.$group->id.'/';
            $group->saveQuietly(); // Save without triggering events again
        });

        static::updating(function ($group) {
            if ($group->isDirty('parent_id')) {
                $oldParentId = $group->getOriginal('parent_id');
                $newParentId = $group->parent_id;

                // Skip circular check if path hasn't been computed yet
                // (e.g., global groups being adopted by a new company)
                if (! $group->path || $group->path === 'pending') {
                    return;
                }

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

                // Queue or handle descendant updates after save
                $group->needsDescendantUpdate = true;
                $group->oldPathForUpdate = $oldPath;
            }
        });

        static::updated(function ($group) {
            if ($group->needsDescendantUpdate) {
                $group->updateDescendantsPaths($group->oldPathForUpdate);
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

    // Helper method for safe saving without events
    public function saveQuietly(array $options = []): bool
    {
        return static::withoutEvents(function () use ($options) {
            return $this->save($options);
        });
    }

    // Relationships
    public function parent()
    {
        return $this->belongsTo(AccountGroup::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(AccountGroup::class, 'parent_id')
            ->orderBy('display_order')
            ->orderBy('name');
    }

    /**
     * Accounts (ledgers) that belong directly to this group.
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class, 'account_group_id')
            ->orderBy('name');
    }

    public function allDescendants()
    {
        return static::where('path', 'LIKE', $this->path.'%')
            ->where('id', '!=', $this->id)
            ->orderBy('path');
    }

    public function allAncestors()
    {
        $ids = explode('/', trim($this->path, '/'));
        array_pop($ids); // Remove self

        return static::whereIn('id', $ids)->orderBy('depth');
    }

    // Scopes for hierarchical queries
    public function scopeRoots($query)
    {
        return $query->whereNull('parent_id');
    }

    public function scopeSiblings($query, $includeSelf = false)
    {
        $query->where('parent_id', $this->parent_id);

        if (! $includeSelf) {
            $query->where('id', '!=', $this->id);
        }

        return $query;
    }

    public function scopeSubtreeOf($query, $groupId)
    {
        $group = static::find($groupId);
        if ($group && $group->path) {
            return $query->where('path', 'LIKE', $group->path.'%');
        }

        return $query;
    }

    // Helper methods
    public function isAncestorOf($group)
    {
        return str_starts_with($group->path, $this->path) && $this->id != $group->id;
    }

    public function getFormattedPathAttribute()
    {
        $names = [];
        $ancestors = $this->allAncestors()->get();

        foreach ($ancestors as $ancestor) {
            $names[] = $ancestor->name;
        }
        $names[] = $this->name;

        return implode(' → ', $names);
    }

    public function getLevelAttribute()
    {
        return $this->depth;
    }

    public function getIndentedNameAttribute()
    {
        return str_repeat('—', $this->depth).($this->depth > 0 ? ' ' : '').$this->name;
    }
}
