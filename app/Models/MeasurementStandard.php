<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MeasurementStandard extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'code',
        'name',
        'version',
        'karam_feet',
        'feet_per_meter',
        'karam_meters',
        'sq_feet_per_sq_karam',
        'sq_karam_per_sarsahi',
        'sarsahi_per_marla',
        'marla_per_kanal',
        'sq_meters_per_sarsahi',
        'sq_meters_per_marla',
        'sq_meters_per_kanal',
        'is_default',
        'is_active',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'karam_feet' => 'float',
            'feet_per_meter' => 'float',
            'karam_meters' => 'float',
            'sq_feet_per_sq_karam' => 'float',
            'sq_karam_per_sarsahi' => 'float',
            'sarsahi_per_marla' => 'float',
            'marla_per_kanal' => 'float',
            'sq_meters_per_sarsahi' => 'float',
            'sq_meters_per_marla' => 'float',
            'sq_meters_per_kanal' => 'float',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function surveyProjects(): HasMany
    {
        return $this->hasMany(SurveyProject::class);
    }

    public static function getDefault(): self
    {
        $standard = self::query()
            ->where('is_default', true)
            ->where('is_active', true)
            ->first()
            ?? self::query()->where('is_active', true)->first();

        if ($standard) {
            return $standard;
        }

        $cfg = config('lrmis.default_standard');
        $karamFeet = (float) ($cfg['karam_feet'] ?? 5.5);
        $feetPerMeter = 1 / 0.3048;
        $karamMeters = $karamFeet * 0.3048;
        $sqFeetPerSqKaram = $karamFeet * $karamFeet;
        $sarsahiPerMarla = (float) ($cfg['sarsahi_per_marla'] ?? 9.0);
        $marlaPerKanal = (float) ($cfg['marla_per_kanal'] ?? 20.0);
        $sqMetersPerSarsahi = $karamMeters * $karamMeters;
        $sqMetersPerMarla = $sqMetersPerSarsahi * $sarsahiPerMarla;
        $sqMetersPerKanal = $sqMetersPerMarla * $marlaPerKanal;

        return self::create([
            'code' => $cfg['code'] ?? 'GB-STD-5.5FT-V1',
            'name' => $cfg['name'] ?? 'GB / Traditional Revenue Standard (5.5 ft Karam)',
            'version' => $cfg['version'] ?? '1.0',
            'karam_feet' => $karamFeet,
            'feet_per_meter' => $feetPerMeter,
            'karam_meters' => $karamMeters,
            'sq_feet_per_sq_karam' => $sqFeetPerSqKaram,
            'sq_karam_per_sarsahi' => 1.0,
            'sarsahi_per_marla' => $sarsahiPerMarla,
            'marla_per_kanal' => $marlaPerKanal,
            'sq_meters_per_sarsahi' => $sqMetersPerSarsahi,
            'sq_meters_per_marla' => $sqMetersPerMarla,
            'sq_meters_per_kanal' => $sqMetersPerKanal,
            'is_default' => true,
            'is_active' => true,
            'notes' => '1 Karam = 5.5 ft (1.6764 m); 1 Sarsahi = 1 sq Karam (30.25 sq ft); 1 Marla = 9 Sarsahi (272.25 sq ft); 1 Kanal = 20 Marla (5,445 sq ft).',
        ]);
    }
}
