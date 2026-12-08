<?php

namespace Ibiz\Modules\Masters\Models;

use App\Models\Tenant\Terminal\Terminal;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A document number counter for one scope: numbering type + branch + terminal +
 * fiscal year + series. `scope_key` is a deterministic digest of those
 * dimensions so DB-level uniqueness holds even when the nullable scope columns
 * are NULL (MySQL treats NULLs as distinct in unique indexes).
 */
class DocumentNumberSequence extends Model
{
    use CompanyScoped;
    use HasFactory;

    protected $fillable = [
        'numbering_type_id',
        'branch_id',
        'terminal_id',
        'fiscal_year_id',
        'series',
        'scope_key',
        'prefix',
        'suffix',
        'sequence_format',
        'next_number',
        'padding',
        'reset_period',
        'last_generated_no',
        'is_locked',
        'is_active',
    ];

    protected $casts = [
        'is_locked' => 'boolean',
        'is_active' => 'boolean',
        'next_number' => 'integer',
        'padding' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $sequence): void {
            $sequence->scope_key = self::scopeKeyFor(
                (int) $sequence->numbering_type_id,
                $sequence->branch_id,
                $sequence->terminal_id,
                $sequence->fiscal_year_id,
                $sequence->series,
            );
        });
    }

    /** Deterministic digest of the scope tuple (kept under 191 chars). */
    public static function scopeKeyFor(
        int $numberingTypeId,
        int|string|null $branchId,
        int|string|null $terminalId,
        int|string|null $fiscalYearId,
        ?string $series,
    ): string {
        return implode(':', [
            $numberingTypeId,
            (int) ($branchId ?? 0),
            (int) ($terminalId ?? 0),
            (int) ($fiscalYearId ?? 0),
            (string) ($series ?? ''),
        ]);
    }

    public function numberingType(): BelongsTo
    {
        return $this->belongsTo(NumberingType::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(DocumentNumberEvent::class, 'sequence_id');
    }
}
