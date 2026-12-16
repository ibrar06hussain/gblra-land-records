<?php

namespace App\Services;

use App\Models\Parcel;
use App\Models\SurveyProject;

/**
 * Generates parcel-wise Field Book measurement sheets.
 *
 * Strictly preserves provenance:
 *  - Original field measurements (manual tape/chain/total-station entries)
 *  - Authoritative GIS-calculated measurements (UTM projected CRS)
 *  - Sanctioned measurements (if explicitly recorded)
 * Never invents or fabricates missing measurements.
 */
class FieldBookService
{
    public function __construct(
        private readonly MeasurementService $measurementService,
    ) {}

    public function buildParcelSheet(Parcel $parcel): array
    {
        $parcel->loadMissing([
            'surveyProject.measurementStandard',
            'boundaryPoints',
            'fieldMeasurements.recorder',
            'allocations.beneficiary',
            'versions.changer',
            'sanctioner',
        ]);

        $project = $parcel->surveyProject;
        $standard = $parcel->measurementStandard ?? $project->measurementStandard ?? $this->measurementService->resolveStandard();
        $metricSrid = (int) ($parcel->gis_srid_used ?: $project->metric_srid ?: config('lrmis.spatial.metric_srid', 32643));

        $ring = $parcel->geometry_geojson['coordinates'][0] ?? [];
        $gisSegments = $this->measurementService->computeBoundarySegments($ring, $metricSrid, $standard);

        return [
            'parcel' => $parcel,
            'project' => $project,
            'standard' => $standard,
            'gis_segments' => $gisSegments,
            'field_measurements' => $parcel->fieldMeasurements,
            'has_field_measurements' => $parcel->fieldMeasurements->isNotEmpty(),
            'has_sanctioned_measurement' => $parcel->sanctioned_area_sqm !== null,
            'boundary_points' => $parcel->boundaryPoints,
            'allocations' => $parcel->allocations,
            'versions' => $parcel->versions,
            'disclaimer' => config('lrmis.pilot_disclaimer'),
        ];
    }

    public function buildProjectFieldBook(SurveyProject $project): array
    {
        $parcels = $project->parcels()
            ->with([
                'surveyProject.measurementStandard',
                'measurementStandard',
                'boundaryPoints',
                'fieldMeasurements.recorder',
                'allocations.beneficiary',
                'versions.changer',
                'sanctioner',
            ])
            ->get();

        $sheets = [];
        foreach ($parcels as $parcel) {
            $sheets[] = $this->buildParcelSheet($parcel);
        }

        return [
            'project' => $project,
            'standard' => $project->measurementStandard ?? $this->measurementService->resolveStandard(),
            'sheets' => $sheets,
            'disclaimer' => config('lrmis.pilot_disclaimer'),
        ];
    }
}
