<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivot model for `package_feature_pivot`, exposing the per-package feature
 * `limits` JSON as an array so `Package::getFeatureLimit()` can read keys
 * without string-offset access.
 */
class PackageFeaturePivot extends Pivot
{
    protected $table = 'package_feature_pivot';

    protected $casts = [
        'limits' => 'array',
    ];
}
