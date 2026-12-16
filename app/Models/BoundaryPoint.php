<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoundaryPoint extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    public const POINT_TYPES = [
        'boundary_pillar' => 'Boundary Pillar (Burji)',
        'corner_peg' => 'Corner Peg / Mark',
        'control_point' => 'Ground Control Point (GCP)',
        'benchmark' => 'Survey Benchmark',
    ];

    protected $fillable = [
        'survey_project_id',
        'parcel_id',
        'point_code',
        'point_type',
        'longitude',
        'latitude',
        'easting_m',
        'northing_m',
        'elevation_m',
        'sequence_order',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'longitude' => 'float',
            'latitude' => 'float',
            'easting_m' => 'float',
            'northing_m' => 'float',
            'elevation_m' => 'float',
            'sequence_order' => 'integer',
        ];
    }

    public function surveyProject(): BelongsTo
    {
        return $this->belongsTo(SurveyProject::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
