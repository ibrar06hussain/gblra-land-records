<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Parcel extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    public const TYPE_PARENT = 'parent_common_land';
    public const TYPE_CHILD = 'child_parcel';

    public const CLASSIFICATIONS = [
        'grazing_common' => 'Common / Shamlat Land',
        'residential' => 'Proposed Residential Plot',
        'agricultural' => 'Agricultural Plot',
        'commercial' => 'Commercial / Bazaar Plot',
        'road_pathway' => 'Road / Access Pathway',
        'public_facility' => 'Public Utility / Mosque / School',
        'common_utility' => 'Water Channel / Utility Reserve',
        'other' => 'Other Classification',
    ];

    public const SURVEY_STATUSES = [
        'draft' => 'Draft Digitized',
        'field_measured' => 'Field Measured',
        'verified_draft' => 'Verified Draft',
        'disputed_overlap' => 'Overlap / Geometry Issue',
        'provisional_allocated' => 'Provisional Beneficiary Assigned',
    ];

    protected $fillable = [
        'survey_project_id',
        'parent_parcel_id',
        'parcel_number',
        'parcel_type',
        'classification',
        'survey_status',
        'current_version_number',
        'geometry_geojson',
        'gis_area_sqm',
        'gis_area_sqft',
        'gis_area_sq_karam',
        'gis_perimeter_m',
        'gis_perimeter_ft',
        'gis_perimeter_karam',
        'gis_kanals',
        'gis_marlas',
        'gis_sarsahis',
        'gis_traditional_label',
        'gis_srid_used',
        'measurement_standard_id',
        'sanctioned_area_sqm',
        'sanctioned_traditional_label',
        'sanctioned_by',
        'sanctioned_at',
        'sanction_remarks',
        'is_geometry_valid',
        'validity_error',
        'is_within_parent',
        'has_overlap',
        'overlap_summary',
        'remarks',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'geometry_geojson' => 'array',
            'overlap_summary' => 'array',
            'gis_area_sqm' => 'float',
            'gis_area_sqft' => 'float',
            'gis_area_sq_karam' => 'float',
            'gis_perimeter_m' => 'float',
            'gis_perimeter_ft' => 'float',
            'gis_perimeter_karam' => 'float',
            'gis_kanals' => 'integer',
            'gis_marlas' => 'integer',
            'gis_sarsahis' => 'float',
            'gis_srid_used' => 'integer',
            'sanctioned_area_sqm' => 'float',
            'sanctioned_at' => 'datetime',
            'is_geometry_valid' => 'boolean',
            'is_within_parent' => 'boolean',
            'has_overlap' => 'boolean',
            'current_version_number' => 'integer',
        ];
    }

    public function surveyProject(): BelongsTo
    {
        return $this->belongsTo(SurveyProject::class);
    }

    public function parentParcel(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_parcel_id');
    }

    public function childParcels(): HasMany
    {
        return $this->hasMany(self::class, 'parent_parcel_id');
    }

    public function measurementStandard(): BelongsTo
    {
        return $this->belongsTo(MeasurementStandard::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ParcelGeometryVersion::class)->orderByDesc('version_number');
    }

    public function boundaryPoints(): HasMany
    {
        return $this->hasMany(BoundaryPoint::class)->orderBy('sequence_order')->orderBy('point_code');
    }

    public function fieldMeasurements(): HasMany
    {
        return $this->hasMany(FieldMeasurement::class)->orderBy('created_at');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ParcelBeneficiary::class)->with('beneficiary');
    }

    public function beneficiaries(): BelongsToMany
    {
        return $this->belongsToMany(Beneficiary::class, 'parcel_beneficiaries')
            ->withPivot(['id', 'share_numerator', 'share_denominator', 'share_percentage', 'allocation_status', 'is_legal_ownership', 'allocated_at', 'remarks'])
            ->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function sanctioner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sanctioned_by');
    }

    public function isParent(): bool
    {
        return $this->parcel_type === self::TYPE_PARENT;
    }
}
