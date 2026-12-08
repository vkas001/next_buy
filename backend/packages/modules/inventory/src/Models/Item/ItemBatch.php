<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ItemBatch extends Model
{
    use CompanyScoped, HasFactory;

    protected $table = 'item_batches';

    protected $fillable = [
        'item_id',
        'item_category_id',
        'item_unit_id',
        'batch_number',
        'manufacturing_date',
        'expiry_date',
        'quantity',
        'rate',
        'mrp',

        'remarks',
    ];
}
