<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Orthomosaic extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    public const LAYER_TYPES = [
        'geotiff_cog' => 'GeoTIFF / COG (WebODM)',
        'xyz_tiles' => 'Local Raster XYZ/TMS Tiles',
        'image_overlay' => 'Georeferenced Raster Overlay (PNG/JPG + Bounds)',
    ];

    protected $fillable = [
        'survey_project_id',
        'name',
        'layer_type',
        'source_file_path',
        'source_original_filename',
        'source_file_size_bytes',
        'source_sha256',
        'tile_url_template',
        'tile_directory_path',
        'source_crs',
        'bounds_wgs84',
        'gsd_cm',
        'capture_date',
        'drone_platform',
        'processing_software',
        'provenance_notes',
        'is_visible_default',
        'opacity',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'bounds_wgs84' => 'array',
            'gsd_cm' => 'float',
            'capture_date' => 'date',
            'is_visible_default' => 'boolean',
            'opacity' => 'float',
            'source_file_size_bytes' => 'integer',
        ];
    }

    public function surveyProject(): BelongsTo
    {
        return $this->belongsTo(SurveyProject::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
