<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Beneficiary extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'survey_project_id',
        'full_name',
        'father_or_husband_name',
        'cnic',
        'household_number',
        'phone',
        'village_mohalla',
        'remarks',
        'created_by',
    ];

    public function surveyProject(): BelongsTo
    {
        return $this->belongsTo(SurveyProject::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ParcelBeneficiary::class)->with('parcel');
    }

    public function parcels(): BelongsToMany
    {
        return $this->belongsToMany(Parcel::class, 'parcel_beneficiaries')
            ->withPivot(['id', 'share_numerator', 'share_denominator', 'share_percentage', 'allocation_status', 'is_legal_ownership', 'allocated_at', 'remarks'])
            ->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
