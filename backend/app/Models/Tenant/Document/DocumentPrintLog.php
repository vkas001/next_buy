<?php

namespace App\Models\Tenant\Document;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPrintLog extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'sales_document_id',
        'document_template_id',
        'printed_by',
        'print_type',
        'copy_number',
        'rendered_html',
        'page_count',
        'paper_size',
        'duplex',
        'printed_at',
    ];

    protected $casts = [
        'duplex' => 'boolean',
        'printed_at' => 'datetime',
        'page_count' => 'integer',
        'copy_number' => 'integer',
    ];

    public function salesDocument(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class);
    }

    public function documentTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class);
    }

    public function printedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }
}
