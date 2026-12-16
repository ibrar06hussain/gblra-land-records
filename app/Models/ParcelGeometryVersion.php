<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParcelGeometryVersion extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'parcel_id',
        'version_number',
        'geometry_geojson',
        'gis_area_sqm',
        'gis_perimeter_m',
        'gis_traditional_label',
        'change_reason',
        'changed_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'geometry_geojson' => 'array',
            'gis_area_sqm' => 'float',
            'gis_perimeter_m' => 'float',
            'version_number' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
