<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SurveyProject extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    public const STATUSES = [
        'draft' => 'Draft',
        'in_progress' => 'Survey In Progress',
        'under_review' => 'Under Verification',
        'pilot_verified' => 'Pilot Draft Verified (Non-Legal)',
    ];

    protected $fillable = [
        'project_code',
        'title',
        'district',
        'tehsil',
        'mouza',
        'patwar_circle',
        'khasra_block',
        'target_area_kanals',
        'metric_srid',
        'measurement_standard_id',
        'survey_date',
        'surveyor_name',
        'verifier_name',
        'status',
        'remarks',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'target_area_kanals' => 'float',
            'metric_srid' => 'integer',
            'survey_date' => 'date',
        ];
    }

    public function measurementStandard(): BelongsTo
    {
        return $this->belongsTo(MeasurementStandard::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function orthomosaics(): HasMany
    {
        return $this->hasMany(Orthomosaic::class)->latest();
    }

    public function parcels(): HasMany
    {
        return $this->hasMany(Parcel::class)->orderByRaw("CASE WHEN parcel_type = 'parent_common_land' THEN 0 ELSE 1 END")->orderBy('parcel_number');
    }

    public function parentParcel(): HasOne
    {
        return $this->hasOne(Parcel::class)->where('parcel_type', Parcel::TYPE_PARENT);
    }

    public function childParcels(): HasMany
    {
        return $this->hasMany(Parcel::class)->where('parcel_type', Parcel::TYPE_CHILD)->orderBy('parcel_number');
    }

    public function boundaryPoints(): HasMany
    {
        return $this->hasMany(BoundaryPoint::class)->orderBy('point_code');
    }

    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class)->orderBy('full_name');
    }
}
