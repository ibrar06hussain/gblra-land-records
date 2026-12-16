<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldMeasurement extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    public const CATEGORIES = [
        'boundary_segment' => 'Boundary Segment Length',
        'rectangular_area' => 'Rectangular Area (Length x Width)',
        'triangular_area' => 'Triangular Area (3 Sides / Heron or Base x Height)',
        'diagonal_check' => 'Diagonal Check Measurement',
        'total_area_override' => 'Manual Field Area Note',
    ];

    public const METHODS = [
        'measuring_tape' => 'Measuring Tape (Feeta)',
        'zarib_chain' => 'Zarib / Chain',
        'total_station' => 'Total Station',
        'gnss_rtk' => 'DGPS / GNSS RTK',
        'orthomosaic_digitized' => 'Orthomosaic Digitized Check',
    ];

    public const INPUT_UNITS = [
        'karam' => 'Karam',
        'feet' => 'Feet',
        'meters' => 'Metres',
    ];

    protected $fillable = [
        'parcel_id',
        'from_point_ref',
        'to_point_ref',
        'measurement_category',
        'measurement_method',
        'input_unit',
        'measured_length',
        'length_meters',
        'length_feet',
        'length_karam',
        'dim_a',
        'dim_b',
        'dim_c',
        'computed_area_sqm',
        'computed_area_sqft',
        'computed_traditional_label',
        'measured_at',
        'measured_by_name',
        'remarks',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'measured_length' => 'float',
            'length_meters' => 'float',
            'length_feet' => 'float',
            'length_karam' => 'float',
            'dim_a' => 'float',
            'dim_b' => 'float',
            'dim_c' => 'float',
            'computed_area_sqm' => 'float',
            'computed_area_sqft' => 'float',
            'measured_at' => 'date',
        ];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
