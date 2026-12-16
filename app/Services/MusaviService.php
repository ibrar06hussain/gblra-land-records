<?php

namespace App\Services;

use App\Models\Parcel;
use App\Models\SurveyProject;

/**
 * Generates scale-verified printable Digital Musavi sheets for A4 and A3 paper sizes.
 *
 * All map geometry is projected into authoritative UTM metric coordinates (e.g., EPSG:32643)
 * and mapped mathematically to paper millimetres so printed scale matches ground distance:
 *   paper_mm = (ground_m * 1000) / scale_denominator
 */
class MusaviService
{
    /**
     * Standard ISO paper dimensions in millimetres (landscape orientation by default for cadastral maps).
     */
    public const PAPER_SPECS = [
        'A4_landscape' => ['label' => 'A4 Landscape (297 x 210 mm)', 'page_w_mm' => 297.0, 'page_h_mm' => 210.0, 'css_size' => 'A4 landscape', 'map_w_mm' => 271.0, 'map_h_mm' => 126.0],
        'A4_portrait'  => ['label' => 'A4 Portrait (210 x 297 mm)',  'page_w_mm' => 210.0, 'page_h_mm' => 297.0, 'css_size' => 'A4 portrait',  'map_w_mm' => 184.0, 'map_h_mm' => 195.0],
        'A3_landscape' => ['label' => 'A3 Landscape (420 x 297 mm)', 'page_w_mm' => 420.0, 'page_h_mm' => 297.0, 'css_size' => 'A3 landscape', 'map_w_mm' => 390.0, 'map_h_mm' => 205.0],
        'A3_portrait'  => ['label' => 'A3 Portrait (297 x 420 mm)',  'page_w_mm' => 297.0, 'page_h_mm' => 420.0, 'css_size' => 'A3 portrait',  'map_w_mm' => 271.0, 'map_h_mm' => 310.0],
    ];

    /**
     * Standard cadastral RF scale denominators supported for Musavi sheets.
     */
    public const STANDARD_SCALES = [250, 500, 1000, 1250, 1500, 2000, 2500, 5000, 10000];

    public function __construct(
        private readonly MeasurementService $measurementService,
    ) {}

    /**
     * Build the complete scale-verified Musavi rendering payload for Blade / SVG print output.
     */
    public function buildMusaviData(
        SurveyProject $project,
        string $paperKey = 'A4_landscape',
        ?int $requestedScale = null,
        string $lengthUnit = 'karam'
    ): array {
        $paperKey = array_key_exists($paperKey, self::PAPER_SPECS) ? $paperKey : 'A4_landscape';
        $paper = self::PAPER_SPECS[$paperKey];

        $metricSrid = (int) ($project->metric_srid ?: config('lrmis.spatial.metric_srid', 32643));
        $standard = $project->measurementStandard ?? $this->measurementService->resolveStandard();
        $parcels = $project->parcels()->with('allocations.beneficiary')->get();
        $points = $project->boundaryPoints()->get();

        $projectedParcels = [];
        $minE = INF;
        $maxE = -INF;
        $minN = INF;
        $maxN = -INF;

        foreach ($parcels as $parcel) {
            $ring = $parcel->geometry_geojson['coordinates'][0] ?? [];
            if (count($ring) < 4) {
                continue;
            }
            $utmRing = UtmProjectionHelper::projectRingToUtm($ring, $metricSrid);
            foreach ($utmRing as [$e, $n]) {
                $minE = min($minE, $e);
                $maxE = max($maxE, $e);
                $minN = min($minN, $n);
                $maxN = max($maxN, $n);
            }

            $segments = $this->measurementService->computeBoundarySegments($ring, $metricSrid, $standard);

            $projectedParcels[] = [
                'parcel' => $parcel,
                'utm_ring' => $utmRing,
                'segments' => $segments,
            ];
        }

        $projectedPoints = [];
        foreach ($points as $pt) {
            $utm = UtmProjectionHelper::lonLatToUtm((float) $pt->longitude, (float) $pt->latitude, $metricSrid);
            $minE = min($minE, $utm['easting']);
            $maxE = max($maxE, $utm['easting']);
            $minN = min($minN, $utm['northing']);
            $maxN = max($maxN, $utm['northing']);

            $projectedPoints[] = [
                'point' => $pt,
                'easting' => $utm['easting'],
                'northing' => $utm['northing'],
            ];
        }

        // Default extent if project has no geometries yet
        if (! is_finite($minE)) {
            $center = UtmProjectionHelper::lonLatToUtm(
                (float) config('lrmis.spatial.default_center.lon', 75.0833),
                (float) config('lrmis.spatial.default_center.lat', 34.7833),
                $metricSrid
            );
            $minE = $center['easting'] - 100;
            $maxE = $center['easting'] + 100;
            $minN = $center['northing'] - 75;
            $maxN = $center['northing'] + 75;
        }

        $extentWidthM = max(1.0, $maxE - $minE);
        $extentHeightM = max(1.0, $maxN - $minN);
        $centerE = ($minE + $maxE) / 2.0;
        $centerN = ($minN + $maxN) / 2.0;

        // Add 12% visual margin around cadastral extent for labels
        $paddedW = $extentWidthM * 1.12;
        $paddedH = $extentHeightM * 1.12;

        // Minimum exact scale denominator to fit inside map_w_mm x map_h_mm
        $requiredScaleX = ($paddedW * 1000.0) / $paper['map_w_mm'];
        $requiredScaleY = ($paddedH * 1000.0) / $paper['map_h_mm'];
        $minRequiredScale = max($requiredScaleX, $requiredScaleY);

        $recommendedScale = $this->pickStandardScale($minRequiredScale);
        $scaleDenominator = ($requestedScale !== null && $requestedScale >= 100 && $requestedScale <= 50000)
            ? $requestedScale
            : $recommendedScale;

        // Ground span actually covered by the printed map frame at the chosen RF scale
        $frameGroundWidthM = ($paper['map_w_mm'] * $scaleDenominator) / 1000.0;
        $frameGroundHeightM = ($paper['map_h_mm'] * $scaleDenominator) / 1000.0;
        $fitsPage = ($extentWidthM <= $frameGroundWidthM) && ($extentHeightM <= $frameGroundHeightM);

        $frameMinE = $centerE - ($frameGroundWidthM / 2.0);
        $frameMaxN = $centerN + ($frameGroundHeightM / 2.0);

        // Convert UTM metric coordinates into exact SVG millimetre coordinates (viewBox = "0 0 map_w_mm map_h_mm")
        $toPaper = static function (float $easting, float $northing) use ($frameMinE, $frameMaxN, $scaleDenominator): array {
            $xMm = (($easting - $frameMinE) * 1000.0) / $scaleDenominator;
            $yMm = (($frameMaxN - $northing) * 1000.0) / $scaleDenominator;

            return [round($xMm, 3), round($yMm, 3)];
        };

        $svgParcels = [];
        foreach ($projectedParcels as $item) {
            /** @var Parcel $parcel */
            $parcel = $item['parcel'];
            $utmRing = $item['utm_ring'];
            $paperPts = [];
            $sumX = 0.0;
            $sumY = 0.0;
            $vertexCount = count($utmRing) - 1;

            for ($i = 0; $i < $vertexCount; $i++) {
                [$px, $py] = $toPaper($utmRing[$i][0], $utmRing[$i][1]);
                $paperPts[] = [$px, $py];
                $sumX += $px;
                $sumY += $py;
            }

            $centroidX = $vertexCount > 0 ? round($sumX / $vertexCount, 2) : 0;
            $centroidY = $vertexCount > 0 ? round($sumY / $vertexCount, 2) : 0;

            $edgeLabels = [];
            foreach ($item['segments'] as $segIdx => $seg) {
                $p1 = $paperPts[$segIdx] ?? null;
                $p2 = $paperPts[($segIdx + 1) % $vertexCount] ?? null;
                if (! $p1 || ! $p2) {
                    continue;
                }
                $paperLenMm = hypot($p2[0] - $p1[0], $p2[1] - $p1[1]);
                $angleDeg = rad2deg(atan2($p2[1] - $p1[1], $p2[0] - $p1[0]));
                if ($angleDeg > 90) {
                    $angleDeg -= 180;
                } elseif ($angleDeg < -90) {
                    $angleDeg += 180;
                }

                $edgeText = match ($lengthUnit) {
                    'meters' => number_format($seg['meters'], 1).'m',
                    'feet' => number_format($seg['feet'], 1).'ft',
                    default => number_format($seg['karam'], 1).'K',
                };

                $edgeLabels[] = [
                    'x' => round(($p1[0] + $p2[0]) / 2.0, 2),
                    'y' => round(($p1[1] + $p2[1]) / 2.0, 2),
                    'angle' => round($angleDeg, 1),
                    'paper_len_mm' => round($paperLenMm, 2),
                    'text' => $edgeText,
                    'meters' => $seg['meters'],
                    'karam' => $seg['karam'],
                ];
            }

            $svgParcels[] = [
                'id' => $parcel->id,
                'parcel_number' => $parcel->parcel_number,
                'parcel_type' => $parcel->parcel_type,
                'classification' => $parcel->classification,
                'has_overlap' => (bool) $parcel->has_overlap,
                'traditional_area' => $parcel->gis_traditional_label,
                'area_sqm' => $parcel->gis_area_sqm,
                'points_attr' => implode(' ', array_map(static fn ($pt) => "{$pt[0]},{$pt[1]}", $paperPts)),
                'centroid_x' => $centroidX,
                'centroid_y' => $centroidY,
                'edge_labels' => $edgeLabels,
            ];
        }

        $svgPoints = [];
        foreach ($projectedPoints as $ptItem) {
            [$px, $py] = $toPaper($ptItem['easting'], $ptItem['northing']);
            $svgPoints[] = [
                'code' => $ptItem['point']->point_code,
                'type' => $ptItem['point']->point_type,
                'x' => $px,
                'y' => $py,
            ];
        }

        // Build exact graphical scale bar (target width ~40-60 mm on paper)
        $scaleBarMeters = $this->pickScaleBarMeters($scaleDenominator);
        $scaleBarWidthMm = round(($scaleBarMeters * 1000.0) / $scaleDenominator, 2);
        $scaleBarKaram = round($this->measurementService->convertLength($scaleBarMeters, 'meters', $standard)['karam'], 2);

        return [
            'project' => $project,
            'standard' => $standard,
            'paper_key' => $paperKey,
            'paper' => $paper,
            'length_unit' => $lengthUnit,
            'metric_srid' => $metricSrid,
            'scale_denominator' => $scaleDenominator,
            'recommended_scale' => $recommendedScale,
            'scale_label' => '1 : '.number_format($scaleDenominator),
            'cm_to_meters' => round($scaleDenominator / 100.0, 2),
            'extent_width_m' => round($extentWidthM, 2),
            'extent_height_m' => round($extentHeightM, 2),
            'frame_ground_width_m' => round($frameGroundWidthM, 2),
            'frame_ground_height_m' => round($frameGroundHeightM, 2),
            'fits_page' => $fitsPage,
            'scale_bar' => [
                'meters' => $scaleBarMeters,
                'karam' => $scaleBarKaram,
                'width_mm' => $scaleBarWidthMm,
            ],
            'svg_parcels' => $svgParcels,
            'svg_points' => $svgPoints,
            'disclaimer' => config('lrmis.pilot_disclaimer'),
        ];
    }

    private function pickStandardScale(float $minRequiredScale): int
    {
        foreach (self::STANDARD_SCALES as $candidate) {
            if ($candidate >= $minRequiredScale) {
                return $candidate;
            }
        }

        return (int) (ceil($minRequiredScale / 1000) * 1000);
    }

    private function pickScaleBarMeters(int $scaleDenominator): float
    {
        // Aim for ~40mm on printed page: 0.04 m * scaleDenominator
        $targetMeters = 0.04 * $scaleDenominator;
        $nice = [5, 10, 20, 25, 50, 100, 200, 250, 500, 1000];
        foreach ($nice as $val) {
            if ($val >= $targetMeters) {
                return (float) $val;
            }
        }

        return (float) round($targetMeters, -2);
    }
}
