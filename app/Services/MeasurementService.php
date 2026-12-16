<?php

namespace App\Services;

use App\Models\MeasurementStandard;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Authoritative Cadastral Measurement Engine.
 *
 * Supports:
 *  - Square metres, square feet, Karam, Square Karam, Sarsahi, Marla, Kanal
 *  - Horizontal distance and perimeter
 *  - Rectangular and triangular (3-side Heron & base-height) area calculations
 *  - Configurable, versioned MeasurementStandard records
 *  - Server-side PostGIS ST_Area / ST_Perimeter / ST_Distance in projected UTM CRS (NEVER EPSG:3857)
 */
class MeasurementService
{
    public const METERS_PER_FOOT = 0.3048;

    public function resolveStandard(?MeasurementStandard $standard = null): MeasurementStandard
    {
        return $standard ?? MeasurementStandard::getDefault();
    }

    /**
     * Convert a linear length between meters, feet, and karam using the given standard.
     *
     * @return array{meters: float, feet: float, karam: float, standard_code: string, standard_version: string}
     */
    public function convertLength(float $value, string $fromUnit = 'meters', ?MeasurementStandard $standard = null): array
    {
        if ($value < 0) {
            throw new InvalidArgumentException('Length measurement cannot be negative.');
        }

        $std = $this->resolveStandard($standard);
        $karamMeters = $std->karam_feet * self::METERS_PER_FOOT;

        $meters = match (strtolower(trim($fromUnit))) {
            'm', 'meter', 'meters', 'metre', 'metres' => $value,
            'ft', 'foot', 'feet' => $value * self::METERS_PER_FOOT,
            'k', 'karam', 'karams' => $value * $karamMeters,
            default => throw new InvalidArgumentException("Unsupported length unit: {$fromUnit}"),
        };

        $feet = $meters / self::METERS_PER_FOOT;
        $karam = $karamMeters > 0 ? ($meters / $karamMeters) : 0.0;

        return [
            'meters' => round($meters, 4),
            'feet' => round($feet, 4),
            'karam' => round($karam, 4),
            'standard_code' => $std->code,
            'standard_version' => $std->version,
        ];
    }

    /**
     * Convert area from square metres into all metric, imperial, and traditional GB/revenue units.
     *
     * @return array{
     *   sq_meters: float,
     *   sq_feet: float,
     *   sq_karam: float,
     *   sarsahi_total: float,
     *   marla_total: float,
     *   kanal_total: float,
     *   kanals: int,
     *   marlas: int,
     *   sarsahis: float,
     *   traditional_label: string,
     *   standard_code: string,
     *   standard_version: string
     * }
     */
    public function convertAreaFromSqMeters(float $sqMeters, ?MeasurementStandard $standard = null): array
    {
        if ($sqMeters < 0) {
            throw new InvalidArgumentException('Area cannot be negative.');
        }

        $std = $this->resolveStandard($standard);

        $sqMetersPerSqFoot = self::METERS_PER_FOOT * self::METERS_PER_FOOT; // 0.09290304 exact
        $sqFeet = $sqMeters / $sqMetersPerSqFoot;

        $karamMeters = $std->karam_feet * self::METERS_PER_FOOT;
        $sqMetersPerSqKaram = $karamMeters * $karamMeters;
        $sqKaram = $sqMeters / $sqMetersPerSqKaram;

        $sqKaramPerSarsahi = max(0.000001, (float) $std->sq_karam_per_sarsahi);
        $sarsahiPerMarla = max(0.000001, (float) $std->sarsahi_per_marla);
        $marlaPerKanal = max(0.000001, (float) $std->marla_per_kanal);

        $sarsahiTotal = $sqKaram / $sqKaramPerSarsahi;
        $marlaTotal = $sarsahiTotal / $sarsahiPerMarla;
        $kanalTotal = $marlaTotal / $marlaPerKanal;

        // Decompose into Kanal - Marla - Sarsahi with clean rollover rounding
        $totalSarsahiRounded = round($sarsahiTotal, 2);
        $sarsahiPerKanal = $sarsahiPerMarla * $marlaPerKanal;

        $kanals = (int) floor(($totalSarsahiRounded + 1e-9) / $sarsahiPerKanal);
        $remAfterKanal = $totalSarsahiRounded - ($kanals * $sarsahiPerKanal);

        $marlas = (int) floor(($remAfterKanal + 1e-9) / $sarsahiPerMarla);
        $sarsahis = round($remAfterKanal - ($marlas * $sarsahiPerMarla), 2);

        if ($sarsahis >= $sarsahiPerMarla) {
            $sarsahis = round($sarsahis - $sarsahiPerMarla, 2);
            $marlas++;
        }
        if ($marlas >= (int) round($marlaPerKanal)) {
            $marlas -= (int) round($marlaPerKanal);
            $kanals++;
        }
        if ($sarsahis < 0.0) {
            $sarsahis = 0.0;
        }

        $sarsahiFormatted = number_format($sarsahis, 2, '.', '');
        $traditionalLabel = "{$kanals}K - {$marlas}M - {$sarsahiFormatted}S";

        return [
            'sq_meters' => round($sqMeters, 4),
            'sq_feet' => round($sqFeet, 4),
            'sq_karam' => round($sqKaram, 4),
            'sarsahi_total' => round($sarsahiTotal, 4),
            'marla_total' => round($marlaTotal, 4),
            'kanal_total' => round($kanalTotal, 6),
            'kanals' => $kanals,
            'marlas' => $marlas,
            'sarsahis' => $sarsahis,
            'traditional_label' => $traditionalLabel,
            'standard_code' => $std->code,
            'standard_version' => $std->version,
        ];
    }

    /**
     * Calculate rectangular area (length * width) in given input unit.
     */
    public function calculateRectangularArea(
        float $length,
        float $width,
        string $unit = 'karam',
        ?MeasurementStandard $standard = null
    ): array {
        if ($length <= 0 || $width <= 0) {
            throw new InvalidArgumentException('Rectangle length and width must be positive numbers.');
        }

        $lenM = $this->convertLength($length, $unit, $standard)['meters'];
        $widM = $this->convertLength($width, $unit, $standard)['meters'];
        $areaSqM = $lenM * $widM;

        return array_merge(
            $this->convertAreaFromSqMeters($areaSqM, $standard),
            [
                'method' => 'rectangular',
                'input_unit' => $unit,
                'length_m' => $lenM,
                'width_m' => $widM,
            ]
        );
    }

    /**
     * Calculate triangular area using Heron's formula from three side lengths (a, b, c).
     */
    public function calculateTriangularAreaBySides(
        float $sideA,
        float $sideB,
        float $sideC,
        string $unit = 'karam',
        ?MeasurementStandard $standard = null
    ): array {
        if ($sideA <= 0 || $sideB <= 0 || $sideC <= 0) {
            throw new InvalidArgumentException('All three triangle sides must be positive.');
        }

        $a = $this->convertLength($sideA, $unit, $standard)['meters'];
        $b = $this->convertLength($sideB, $unit, $standard)['meters'];
        $c = $this->convertLength($sideC, $unit, $standard)['meters'];

        if (($a + $b) <= $c || ($a + $c) <= $b || ($b + $c) <= $a) {
            throw new InvalidArgumentException('Invalid triangle dimensions: side lengths violate the triangle inequality.');
        }

        $s = ($a + $b + $c) / 2.0;
        $areaSqM = sqrt(max(0.0, $s * ($s - $a) * ($s - $b) * ($s - $c)));

        return array_merge(
            $this->convertAreaFromSqMeters($areaSqM, $standard),
            [
                'method' => 'triangular_heron',
                'input_unit' => $unit,
                'side_a_m' => $a,
                'side_b_m' => $b,
                'side_c_m' => $c,
            ]
        );
    }

    /**
     * Calculate triangular area using (base * height) / 2.
     */
    public function calculateTriangularAreaByBaseHeight(
        float $base,
        float $height,
        string $unit = 'karam',
        ?MeasurementStandard $standard = null
    ): array {
        if ($base <= 0 || $height <= 0) {
            throw new InvalidArgumentException('Triangle base and height must be positive.');
        }

        $b = $this->convertLength($base, $unit, $standard)['meters'];
        $h = $this->convertLength($height, $unit, $standard)['meters'];
        $areaSqM = 0.5 * $b * $h;

        return array_merge(
            $this->convertAreaFromSqMeters($areaSqM, $standard),
            [
                'method' => 'triangular_base_height',
                'input_unit' => $unit,
                'base_m' => $b,
                'height_m' => $h,
            ]
        );
    }

    /**
     * Calculate horizontal distance between two WGS84 points using authoritative projected CRS (UTM 43N).
     */
    public function calculateHorizontalDistance(
        float $lon1,
        float $lat1,
        float $lon2,
        float $lat2,
        int $metricSrid = 32643,
        ?MeasurementStandard $standard = null
    ): array {
        UtmProjectionHelper::assertValidMetricSrid($metricSrid);

        if ($this->isPostGisConnection()) {
            $row = DB::selectOne(
                'SELECT ST_Distance(
                    ST_Transform(ST_SetSRID(ST_MakePoint(CAST(? AS double precision), CAST(? AS double precision)), 4326), CAST(? AS integer)),
                    ST_Transform(ST_SetSRID(ST_MakePoint(CAST(? AS double precision), CAST(? AS double precision)), 4326), CAST(? AS integer))
                ) AS dist_m',
                [$lon1, $lat1, $metricSrid, $lon2, $lat2, $metricSrid]
            );
            $distMeters = (float) ($row->dist_m ?? 0.0);
        } else {
            $p1 = UtmProjectionHelper::lonLatToUtm($lon1, $lat1, $metricSrid);
            $p2 = UtmProjectionHelper::lonLatToUtm($lon2, $lat2, $metricSrid);
            $distMeters = hypot($p2['easting'] - $p1['easting'], $p2['northing'] - $p1['northing']);
        }

        return array_merge(
            $this->convertLength($distMeters, 'meters', $standard),
            ['srid_used' => $metricSrid]
        );
    }

    /**
     * Authoritatively measure a WGS84 GeoJSON Polygon in the project's projected metric CRS.
     * Uses server-side PostGIS ST_Area / ST_Perimeter / ST_IsValid on PostgreSQL.
     * NEVER computes area from Web Mercator (EPSG:3857).
     *
     * @return array{
     *   area: array,
     *   perimeter: array,
     *   is_valid: bool,
     *   validity_error: ?string,
     *   srid_used: int,
     *   engine: string,
     *   segments: array<int, array>
     * }
     */
    public function measurePolygonGeoJson(
        array $geoJson,
        int $metricSrid = 32643,
        ?MeasurementStandard $standard = null
    ): array {
        UtmProjectionHelper::assertValidMetricSrid($metricSrid);
        $normalized = $this->normalizeGeoJsonPolygon($geoJson);
        $std = $this->resolveStandard($standard);

        if ($this->isPostGisConnection()) {
            $jsonStr = json_encode($normalized, JSON_THROW_ON_ERROR);
            $row = DB::selectOne(
                'WITH g AS (
                    SELECT ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) AS wgs84
                ),
                m AS (
                    SELECT wgs84, ST_Transform(wgs84, CAST(? AS integer)) AS metric FROM g
                )
                SELECT
                    ST_IsValid(metric) AS is_valid,
                    ST_IsValidReason(metric) AS valid_reason,
                    ST_Area(metric) AS area_sqm,
                    ST_Perimeter(metric) AS perimeter_m
                FROM m',
                [$jsonStr, $metricSrid]
            );

            $isValid = (bool) ($row->is_valid ?? false);
            $validReason = $isValid ? null : (string) ($row->valid_reason ?? 'Invalid geometry');
            $areaSqM = max(0.0, (float) ($row->area_sqm ?? 0.0));
            $perimeterM = max(0.0, (float) ($row->perimeter_m ?? 0.0));
            $engine = 'postgis';
        } else {
            $outerRing = $normalized['coordinates'][0];
            $utmOuter = UtmProjectionHelper::projectRingToUtm($outerRing, $metricSrid);

            $validity = $this->checkRingValidityFallback($utmOuter);
            $isValid = $validity['is_valid'];
            $validReason = $validity['error'];

            $areaSqM = UtmProjectionHelper::ringAreaSqMeters($utmOuter);
            $perimeterM = UtmProjectionHelper::ringPerimeterMeters($utmOuter);

            // Subtract interior hole areas if present
            for ($h = 1; $h < count($normalized['coordinates']); $h++) {
                $holeUtm = UtmProjectionHelper::projectRingToUtm($normalized['coordinates'][$h], $metricSrid);
                $areaSqM = max(0.0, $areaSqM - UtmProjectionHelper::ringAreaSqMeters($holeUtm));
                $perimeterM += UtmProjectionHelper::ringPerimeterMeters($holeUtm);
            }

            $engine = 'utm_transverse_mercator_fallback';
        }

        $segments = $this->computeBoundarySegments($normalized['coordinates'][0], $metricSrid, $std);

        return [
            'area' => $this->convertAreaFromSqMeters($areaSqM, $std),
            'perimeter' => $this->convertLength($perimeterM, 'meters', $std),
            'is_valid' => $isValid,
            'validity_error' => $validReason,
            'srid_used' => $metricSrid,
            'engine' => $engine,
            'segments' => $segments,
        ];
    }

    /**
     * Compute vertex-to-vertex horizontal boundary segment lengths for Field Book & Musavi labels.
     *
     * @param  array<int, array<int, float>>  $wgs84Ring
     * @return array<int, array{
     *   index: int,
     *   from_ref: string,
     *   to_ref: string,
     *   from_lon: float,
     *   from_lat: float,
     *   to_lon: float,
     *   to_lat: float,
     *   meters: float,
     *   feet: float,
     *   karam: float
     * }>
     */
    public function computeBoundarySegments(
        array $wgs84Ring,
        int $metricSrid = 32643,
        ?MeasurementStandard $standard = null
    ): array {
        $segments = [];
        $count = count($wgs84Ring);
        if ($count < 4) {
            return $segments;
        }

        $vertexCount = $count - 1;
        for ($i = 0; $i < $vertexCount; $i++) {
            $from = $wgs84Ring[$i];
            $to = $wgs84Ring[$i + 1];
            $nextIdx = ($i + 1) % $vertexCount;

            $dist = $this->calculateHorizontalDistance(
                (float) $from[0],
                (float) $from[1],
                (float) $to[0],
                (float) $to[1],
                $metricSrid,
                $standard
            );

            $segments[] = [
                'index' => $i + 1,
                'from_ref' => 'P'.($i + 1),
                'to_ref' => 'P'.($nextIdx + 1),
                'from_lon' => (float) $from[0],
                'from_lat' => (float) $from[1],
                'to_lon' => (float) $to[0],
                'to_lat' => (float) $to[1],
                'meters' => $dist['meters'],
                'feet' => $dist['feet'],
                'karam' => $dist['karam'],
            ];
        }

        return $segments;
    }

    /**
     * Validate and normalize a GeoJSON Polygon geometry (ensure closed rings and valid WGS84 range).
     */
    public function normalizeGeoJsonPolygon(array $geoJson): array
    {
        if (($geoJson['type'] ?? null) === 'Feature' && isset($geoJson['geometry'])) {
            $geoJson = $geoJson['geometry'];
        }

        if (($geoJson['type'] ?? null) !== 'Polygon' || empty($geoJson['coordinates']) || ! is_array($geoJson['coordinates'])) {
            throw new InvalidArgumentException('Parcel geometry must be a valid GeoJSON Polygon.');
        }

        $rings = [];
        foreach ($geoJson['coordinates'] as $ringIndex => $ring) {
            if (! is_array($ring) || count($ring) < 3) {
                throw new InvalidArgumentException("Polygon ring #{$ringIndex} must contain at least 3 vertices.");
            }

            $cleanRing = [];
            foreach ($ring as $pt) {
                if (! is_array($pt) || count($pt) < 2) {
                    throw new InvalidArgumentException('Each coordinate must be a [longitude, latitude] pair.');
                }
                $lon = (float) $pt[0];
                $lat = (float) $pt[1];

                // Reject projected Web Mercator coordinates mistakenly sent as lon/lat
                if ($lon < -180.0 || $lon > 180.0 || $lat < -90.0 || $lat > 90.0) {
                    throw new InvalidArgumentException(
                        "Coordinates ({$lon}, {$lat}) are outside WGS84 geographic bounds. Never submit EPSG:3857 Web Mercator coordinates directly."
                    );
                }
                $cleanRing[] = [round($lon, 8), round($lat, 8)];
            }

            // Ensure linear ring is closed
            $first = $cleanRing[0];
            $last = $cleanRing[count($cleanRing) - 1];
            if ($first[0] !== $last[0] || $first[1] !== $last[1]) {
                $cleanRing[] = $first;
            }

            if (count($cleanRing) < 4) {
                throw new InvalidArgumentException('A closed polygon ring requires at least 4 coordinates (3 distinct points).');
            }

            $rings[] = $cleanRing;
        }

        return [
            'type' => 'Polygon',
            'coordinates' => $rings,
        ];
    }

    public function isPostGisConnection(): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        try {
            $res = DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'postgis') AS has_postgis");

            return (bool) ($res->has_postgis ?? false);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Detect self-intersecting rings when running without PostGIS (SQLite tests).
     *
     * @param  array<int, array{0: float, 1: float}>  $utmRing
     * @return array{is_valid: bool, error: ?string}
     */
    private function checkRingValidityFallback(array $utmRing): array
    {
        $n = count($utmRing) - 1;
        if ($n < 3) {
            return ['is_valid' => false, 'error' => 'Too few vertices for a polygon'];
        }

        if (UtmProjectionHelper::ringAreaSqMeters($utmRing) <= 1e-6) {
            return ['is_valid' => false, 'error' => 'Degenerate polygon with zero area'];
        }

        for ($i = 0; $i < $n; $i++) {
            $a1 = $utmRing[$i];
            $a2 = $utmRing[$i + 1];

            for ($j = $i + 2; $j < $n; $j++) {
                // Skip adjacent edges sharing the wrap-around vertex
                if ($i === 0 && $j === $n - 1) {
                    continue;
                }

                $b1 = $utmRing[$j];
                $b2 = $utmRing[$j + 1];

                if ($this->segmentsProperlyIntersect($a1, $a2, $b1, $b2)) {
                    return ['is_valid' => false, 'error' => 'Self-intersection detected between boundary edges'];
                }
            }
        }

        return ['is_valid' => true, 'error' => null];
    }

    private function segmentsProperlyIntersect(array $p1, array $p2, array $q1, array $q2): bool
    {
        $o1 = $this->orientation($p1, $p2, $q1);
        $o2 = $this->orientation($p1, $p2, $q2);
        $o3 = $this->orientation($q1, $q2, $p1);
        $o4 = $this->orientation($q1, $q2, $p2);

        return ($o1 * $o2 < 0) && ($o3 * $o4 < 0);
    }

    private function orientation(array $a, array $b, array $c): float
    {
        $val = ($b[0] - $a[0]) * ($c[1] - $a[1]) - ($b[1] - $a[1]) * ($c[0] - $a[0]);
        if (abs($val) < 1e-9) {
            return 0.0;
        }

        return $val > 0 ? 1.0 : -1.0;
    }
}
