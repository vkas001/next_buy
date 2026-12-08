<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolFeeStructureLine extends Model
{
    use CompanyScoped;

    protected $fillable = ['structure_id', 'fee_head_id', 'amount_minor'];

    protected $casts = [
        'structure_id' => 'integer',
        'fee_head_id' => 'integer',
        'amount_minor' => 'integer',
    ];

    public function structure(): BelongsTo
    {
        return $this->belongsTo(SchoolFeeStructure::class, 'structure_id');
    }

    public function feeHead(): BelongsTo
    {
        return $this->belongsTo(SchoolFeeHead::class, 'fee_head_id');
    }
}
