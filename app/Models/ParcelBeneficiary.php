<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParcelBeneficiary extends Model
{
    use HasUuids;

    protected $table = 'parcel_beneficiaries';
    protected $keyType = 'string';
    public $incrementing = false;

    public const ALLOCATION_STATUSES = [
        'provisional' => 'Provisional (Proposed Only)',
        'proposed_reviewed' => 'Provisional — Reviewed by Girdawar',
        'held_pending_verification' => 'Held Pending Verification',
    ];

    protected $fillable = [
        'parcel_id',
        'beneficiary_id',
        'share_numerator',
        'share_denominator',
        'share_percentage',
        'allocation_status',
        'is_legal_ownership',
        'allocated_at',
        'remarks',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'share_numerator' => 'float',
            'share_denominator' => 'float',
            'share_percentage' => 'float',
            'is_legal_ownership' => 'boolean',
            'allocated_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // Hard pilot safeguard: provisional beneficiary allocations NEVER create legal ownership.
        static::saving(function (self $model): void {
            $model->is_legal_ownership = false;
        });
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function shareFractionLabel(): string
    {
        $num = rtrim(rtrim(number_format((float) $this->share_numerator, 4, '.', ''), '0'), '.');
        $den = rtrim(rtrim(number_format((float) $this->share_denominator, 4, '.', ''), '0'), '.');

        return "{$num}/{$den}";
    }
}
