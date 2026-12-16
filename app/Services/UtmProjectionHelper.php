<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Exact WGS84 (EPSG:4326) to UTM Projected Coordinates helper (e.g., EPSG:32643 = UTM Zone 43N).
 *
 * Used for:
 *  - Authoritative UTM projection when generating scale-true Digital Musavi SVGs.
 *  - Non-PostGIS test environments (SQLite in-memory) so official area/distance tests never fall back to EPSG:3857.
 *
 * On PostgreSQL + PostGIS, server-side ST_Transform(..., srid) is always authoritative.
 */
class UtmProjectionHelper
{
    private const WGS84_A = 6378137.0;
    private const WGS84_F = 1 / 298.257223563;
    private const UTM_K0 = 0.9996;

    /**
     * Guard against Web Mercator (EPSG:3857) ever being used for cadastral area/distance calculations.
     */
    public static function assertValidMetricSrid(int $srid): void
    {
        if ($srid === 3857 || $srid === 900913 || $srid === 4326) {
            throw new InvalidArgumentException(
                "SRID {$srid} is forbidden for official cadastral measurements. Use a projected metric CRS such as EPSG:32643 (UTM Zone 43N)."
            );
        }
    }

    /**
     * Extract UTM zone & hemisphere from EPSG code (32601-32660 North, 32701-32760 South).
     *
     * @return array{zone: int, northern: bool}
     */
    public static function parseUtmSrid(int $srid): array
    {
        self::assertValidMetricSrid($srid);

        if ($srid >= 32601 && $srid <= 32660) {
            return ['zone' => $srid - 32600, 'northern' => true];
        }

        if ($srid >= 32701 && $srid <= 32760) {
            return ['zone' => $srid - 32700, 'northern' => false];
        }

        // Default to UTM Zone 43N (Minimarg, District Astore, Gilgit-Baltistan)
        return ['zone' => 43, 'northern' => true];
    }

    /**
     * Project WGS84 (lon, lat in degrees) to UTM (easting, northing in metres).
     *
     * @return array{easting: float, northing: float}
     */
    public static function lonLatToUtm(float $lon, float $lat, int $srid = 32643): array
    {
        $meta = self::parseUtmSrid($srid);
        $zone = $meta['zone'];
        $northern = $meta['northern'];

        $a = self::WGS84_A;
        $f = self::WGS84_F;
        $e2 = $f * (2.0 - $f);
        $ePrime2 = $e2 / (1.0 - $e2);
        $k0 = self::UTM_K0;

        $latRad = deg2rad($lat);
        $lonRad = deg2rad($lon);
        $lonOriginDeg = ($zone - 1) * 6 - 180 + 3;
        $lonOriginRad = deg2rad($lonOriginDeg);

        $sinLat = sin($latRad);
        $cosLat = cos($latRad);
        $tanLat = tan($latRad);

        $n = $a / sqrt(1.0 - $e2 * $sinLat * $sinLat);
        $t = $tanLat * $tanLat;
        $c = $ePrime2 * $cosLat * $cosLat;
        $aTerm = $cosLat * ($lonRad - $lonOriginRad);

        $e4 = $e2 * $e2;
        $e6 = $e4 * $e2;

        $m = $a * (
            (1.0 - $e2 / 4.0 - 3.0 * $e4 / 64.0 - 5.0 * $e6 / 256.0) * $latRad
            - (3.0 * $e2 / 8.0 + 3.0 * $e4 / 32.0 + 45.0 * $e6 / 1024.0) * sin(2.0 * $latRad)
            + (15.0 * $e4 / 256.0 + 45.0 * $e6 / 1024.0) * sin(4.0 * $latRad)
            - (35.0 * $e6 / 3072.0) * sin(6.0 * $latRad)
        );

        $easting = $k0 * $n * (
            $aTerm
            + (1.0 - $t + $c) * pow($aTerm, 3) / 6.0
            + (5.0 - 18.0 * $t + $t * $t + 72.0 * $c - 58.0 * $ePrime2) * pow($aTerm, 5) / 120.0
        ) + 500000.0;

        $northing = $k0 * (
            $m + $n * $tanLat * (
                ($aTerm * $aTerm) / 2.0
                + (5.0 - $t + 9.0 * $c + 4.0 * $c * $c) * pow($aTerm, 4) / 24.0
                + (61.0 - 58.0 * $t + $t * $t + 600.0 * $c - 330.0 * $ePrime2) * pow($aTerm, 6) / 720.0
            )
        );

        if (! $northern) {
            $northing += 10000000.0;
        }

        return [
            'easting' => $easting,
            'northing' => $northing,
        ];
    }

    /**
     * Project UTM (easting, northing in metres) back to WGS84 (lon, lat in degrees).
     *
     * @return array{lon: float, lat: float}
     */
    public static function utmToLonLat(float $easting, float $northing, int $srid = 32643): array
    {
        $meta = self::parseUtmSrid($srid);
        $zone = $meta['zone'];
        $northern = $meta['northern'];

        $a = self::WGS84_A;
        $f = self::WGS84_F;
        $e2 = $f * (2.0 - $f);
        $ePrime2 = $e2 / (1.0 - $e2);
        $e1 = (1.0 - sqrt(1.0 - $e2)) / (1.0 + sqrt(1.0 - $e2));
        $k0 = self::UTM_K0;

        $x = $easting - 500000.0;
        $y = $northern ? $northing : ($northing - 10000000.0);

        $m = $y / $k0;
        $e4 = $e2 * $e2;
        $e6 = $e4 * $e2;

        $mu = $m / ($a * (1.0 - $e2 / 4.0 - 3.0 * $e4 / 64.0 - 5.0 * $e6 / 256.0));

        $phi1 = $mu
            + (3.0 * $e1 / 2.0 - 27.0 * pow($e1, 3) / 32.0) * sin(2.0 * $mu)
            + (21.0 * $e1 * $e1 / 16.0 - 55.0 * pow($e1, 4) / 32.0) * sin(4.0 * $mu)
            + (151.0 * pow($e1, 3) / 96.0) * sin(6.0 * $mu)
            + (1097.0 * pow($e1, 4) / 512.0) * sin(8.0 * $mu);

        $sinPhi1 = sin($phi1);
        $cosPhi1 = cos($phi1);
        $tanPhi1 = tan($phi1);

        $n1 = $a / sqrt(1.0 - $e2 * $sinPhi1 * $sinPhi1);
        $t1 = $tanPhi1 * $tanPhi1;
        $c1 = $ePrime2 * $cosPhi1 * $cosPhi1;
        $r1 = $a * (1.0 - $e2) / pow(1.0 - $e2 * $sinPhi1 * $sinPhi1, 1.5);
        $d = $x / ($n1 * $k0);

        $latRad = $phi1 - ($n1 * $tanPhi1 / $r1) * (
            ($d * $d) / 2.0
            - (5.0 + 3.0 * $t1 + 10.0 * $c1 - 4.0 * $c1 * $c1 - 9.0 * $ePrime2) * pow($d, 4) / 24.0
            + (61.0 + 90.0 * $t1 + 298.0 * $c1 + 45.0 * $t1 * $t1 - 252.0 * $ePrime2 - 3.0 * $c1 * $c1) * pow($d, 6) / 720.0
        );

        $lonOriginDeg = ($zone - 1) * 6 - 180 + 3;
        $lonRad = deg2rad($lonOriginDeg) + (
            $d
            - (1.0 + 2.0 * $t1 + $c1) * pow($d, 3) / 6.0
            + (5.0 - 2.0 * $c1 + 28.0 * $t1 - 3.0 * $c1 * $c1 + 8.0 * $ePrime2 + 24.0 * $t1 * $t1) * pow($d, 5) / 120.0
        ) / $cosPhi1;

        return [
            'lon' => rad2deg($lonRad),
            'lat' => rad2deg($latRad),
        ];
    }

    /**
     * Project an outer ring of [lon, lat] vertices into UTM [easting, northing] points.
     *
     * @param  array<int, array<int, float>>  $ring
     * @return array<int, array{0: float, 1: float}>
     */
    public static function projectRingToUtm(array $ring, int $srid = 32643): array
    {
        $projected = [];
        foreach ($ring as $coord) {
            $utm = self::lonLatToUtm((float) $coord[0], (float) $coord[1], $srid);
            $projected[] = [$utm['easting'], $utm['northing']];
        }

        return $projected;
    }

    /**
     * Compute planar polygon area in sq metres from a closed UTM ring via Shoelace formula.
     *
     * @param  array<int, array{0: float, 1: float}>  $utmRing
     */
    public static function ringAreaSqMeters(array $utmRing): float
    {
        $count = count($utmRing);
        if ($count < 4) {
            return 0.0;
        }

        $sum = 0.0;
        for ($i = 0; $i < $count - 1; $i++) {
            $sum += ($utmRing[$i][0] * $utmRing[$i + 1][1]) - ($utmRing[$i + 1][0] * $utmRing[$i][1]);
        }

        return abs($sum) / 2.0;
    }

    /**
     * Compute planar perimeter in metres from a closed UTM ring.
     *
     * @param  array<int, array{0: float, 1: float}>  $utmRing
     */
    public static function ringPerimeterMeters(array $utmRing): float
    {
        $count = count($utmRing);
        if ($count < 2) {
            return 0.0;
        }

        $total = 0.0;
        for ($i = 0; $i < $count - 1; $i++) {
            $total += hypot($utmRing[$i + 1][0] - $utmRing[$i][0], $utmRing[$i + 1][1] - $utmRing[$i][1]);
        }

        return $total;
    }
}
