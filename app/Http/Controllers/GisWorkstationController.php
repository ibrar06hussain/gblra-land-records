<?php

namespace App\Http\Controllers;

use App\Models\BoundaryPoint;
use App\Models\Parcel;
use App\Models\SurveyProject;
use App\Services\AuditService;
use App\Services\CadastralSpatialService;
use App\Services\GeoExportService;
use App\Services\MeasurementService;
use App\Services\UtmProjectionHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

class GisWorkstationController extends Controller
{
    public function __construct(
        private readonly MeasurementService $measurementService,
        private readonly CadastralSpatialService $spatialService,
        private readonly GeoExportService $geoExportService,
        private readonly AuditService $auditService,
    ) {}

    public function show(SurveyProject $project): View
    {
        $project->load(['measurementStandard', 'orthomosaics', 'parcels', 'boundaryPoints']);

        return view('gis.workstation', [
            'project' => $project,
            'classifications' => Parcel::CLASSIFICATIONS,
            'surveyStatuses' => Parcel::SURVEY_STATUSES,
            'pointTypes' => BoundaryPoint::POINT_TYPES,
            'defaultCenter' => config('lrmis.spatial.default_center'),
        ]);
    }

    /**
     * Full GIS workspace JSON state (parcels with edge segments, boundary points, orthomosaics, reconciliation).
     */
    public function workspaceData(SurveyProject $project): JsonResponse
    {
        $project->load(['measurementStandard', 'orthomosaics', 'parcels.allocations.beneficiary', 'boundaryPoints']);
        $standard = $project->measurementStandard ?? $this->measurementService->resolveStandard();
        $metricSrid = (int) ($project->metric_srid ?: config('lrmis.spatial.metric_srid', 32643));

        $reconciliation = $this->spatialService->getProjectReconciliation($project);

        $parcelsPayload = $project->parcels->map(function (Parcel $parcel) use ($metricSrid, $standard) {
            $ring = $parcel->geometry_geojson['coordinates'][0] ?? [];
            $segments = $this->measurementService->computeBoundarySegments($ring, $metricSrid, $standard);

            return [
                'id' => $parcel->id,
                'parcel_number' => $parcel->parcel_number,
                'parcel_type' => $parcel->parcel_type,
                'classification' => $parcel->classification,
                'classification_label' => Parcel::CLASSIFICATIONS[$parcel->classification] ?? $parcel->classification,
                'survey_status' => $parcel->survey_status,
                'status_label' => Parcel::SURVEY_STATUSES[$parcel->survey_status] ?? $parcel->survey_status,
                'current_version_number' => $parcel->current_version_number,
                'geometry' => $parcel->geometry_geojson,
                'gis_area_sqm' => (float) $parcel->gis_area_sqm,
                'gis_area_sqft' => (float) $parcel->gis_area_sqft,
                'gis_area_sq_karam' => (float) $parcel->gis_area_sq_karam,
                'gis_perimeter_m' => (float) $parcel->gis_perimeter_m,
                'gis_perimeter_ft' => (float) $parcel->gis_perimeter_ft,
                'gis_perimeter_karam' => (float) $parcel->gis_perimeter_karam,
                'gis_kanals' => (int) $parcel->gis_kanals,
                'gis_marlas' => (int) $parcel->gis_marlas,
                'gis_sarsahis' => (float) $parcel->gis_sarsahis,
                'gis_traditional_label' => $parcel->gis_traditional_label,
                'sanctioned_area_sqm' => $parcel->sanctioned_area_sqm !== null ? (float) $parcel->sanctioned_area_sqm : null,
                'sanctioned_traditional_label' => $parcel->sanctioned_traditional_label,
                'is_geometry_valid' => (bool) $parcel->is_geometry_valid,
                'validity_error' => $parcel->validity_error,
                'is_within_parent' => $parcel->is_within_parent,
                'has_overlap' => (bool) $parcel->has_overlap,
                'overlap_summary' => $parcel->overlap_summary ?? [],
                'remarks' => $parcel->remarks,
                'segments' => $segments,
                'beneficiaries' => $parcel->allocations->map(fn ($a) => [
                    'name' => $a->beneficiary?->full_name,
                    'share' => $a->shareFractionLabel(),
                    'status' => $a->allocation_status,
                ])->values(),
                'detail_url' => route('parcels.show', $parcel),
                'field_book_url' => route('reports.field-book.parcel', $parcel),
            ];
        })->values();

        $pointsPayload = $project->boundaryPoints->map(fn (BoundaryPoint $pt) => [
            'id' => $pt->id,
            'point_code' => $pt->point_code,
            'point_type' => $pt->point_type,
            'point_type_label' => BoundaryPoint::POINT_TYPES[$pt->point_type] ?? $pt->point_type,
            'parcel_id' => $pt->parcel_id,
            'longitude' => (float) $pt->longitude,
            'latitude' => (float) $pt->latitude,
            'easting_m' => $pt->easting_m,
            'northing_m' => $pt->northing_m,
            'elevation_m' => $pt->elevation_m,
            'description' => $pt->description,
        ])->values();

        $orthosPayload = $project->orthomosaics->map(fn ($o) => [
            'id' => $o->id,
            'name' => $o->name,
            'layer_type' => $o->layer_type,
            'source_crs' => $o->source_crs,
            'bounds_wgs84' => $o->bounds_wgs84,
            'gsd_cm' => $o->gsd_cm,
            'capture_date' => optional($o->capture_date)->format('Y-m-d'),
            'drone_platform' => $o->drone_platform,
            'processing_software' => $o->processing_software,
            'is_visible_default' => (bool) $o->is_visible_default,
            'opacity' => (float) $o->opacity,
            'file_url' => $o->source_file_path ? route('orthomosaics.file', $o) : null,
            'tile_url' => $o->layer_type === 'xyz_tiles'
                ? ($o->tile_url_template ?: route('orthomosaics.tile', ['orthomosaic' => $o->id, 'z' => '{z}', 'x' => '{x}', 'y' => '{y}']))
                : null,
        ])->values();

        return response()->json([
            'project' => [
                'id' => $project->id,
                'project_code' => $project->project_code,
                'title' => $project->title,
                'district' => $project->district,
                'tehsil' => $project->tehsil,
                'mouza' => $project->mouza,
                'metric_srid' => $metricSrid,
                'standard' => [
                    'code' => $standard->code,
                    'version' => $standard->version,
                    'karam_feet' => $standard->karam_feet,
                    'karam_meters' => $standard->karam_meters,
                    'sarsahi_per_marla' => $standard->sarsahi_per_marla,
                    'marla_per_kanal' => $standard->marla_per_kanal,
                ],
            ],
            'parcels' => $parcelsPayload,
            'boundary_points' => $pointsPayload,
            'orthomosaics' => $orthosPayload,
            'reconciliation' => [
                'has_parent' => $reconciliation['has_parent'],
                'child_count' => $reconciliation['child_count'],
                'parent_area' => $reconciliation['parent_area'],
                'children_gross_area' => $reconciliation['children_gross_area'],
                'net_allocated_area' => $reconciliation['net_allocated_area'],
                'overlap_area' => $reconciliation['overlap_area'],
                'unallocated_area' => $reconciliation['unallocated_area'],
                'allocated_percentage' => $reconciliation['allocated_percentage'],
                'unallocated_percentage' => $reconciliation['unallocated_percentage'],
                'overlapping_pairs' => $reconciliation['overlapping_pairs'],
                'outside_parent_parcels' => $reconciliation['outside_parent_parcels'],
                'invalid_parcels' => $reconciliation['invalid_parcels'],
                'unallocated_geojson' => $reconciliation['unallocated_geojson'],
                'is_clean' => $reconciliation['is_clean'],
            ],
        ]);
    }

    /**
     * Authoritative server-side live preview of polygon measurements before saving.
     */
    public function previewMeasurement(Request $request, SurveyProject $project): JsonResponse
    {
        $payload = $request->validate([
            'geometry_geojson' => ['required', 'array'],
        ]);

        try {
            $standard = $project->measurementStandard ?? $this->measurementService->resolveStandard();
            $metricSrid = (int) ($project->metric_srid ?: config('lrmis.spatial.metric_srid', 32643));
            $result = $this->measurementService->measurePolygonGeoJson($payload['geometry_geojson'], $metricSrid, $standard);

            return response()->json($result);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Register a boundary point / pillar on the map.
     */
    public function storeBoundaryPoint(Request $request, SurveyProject $project): JsonResponse
    {
        $data = $request->validate([
            'point_code' => ['required', 'string', 'max:50'],
            'point_type' => ['required', 'in:'.implode(',', array_keys(BoundaryPoint::POINT_TYPES))],
            'parcel_id' => ['nullable', 'uuid', 'exists:parcels,id'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'elevation_m' => ['nullable', 'numeric', 'between:-500,9000'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        if ($project->boundaryPoints()->where('point_code', $data['point_code'])->exists()) {
            return response()->json(['message' => "Point code '{$data['point_code']}' already exists in this project."], 422);
        }

        $metricSrid = (int) ($project->metric_srid ?: config('lrmis.spatial.metric_srid', 32643));
        $utm = UtmProjectionHelper::lonLatToUtm((float) $data['longitude'], (float) $data['latitude'], $metricSrid);

        $point = DB::transaction(function () use ($project, $data, $utm, $metricSrid, $request) {
            $pt = BoundaryPoint::create([
                'survey_project_id' => $project->id,
                'parcel_id' => $data['parcel_id'] ?? null,
                'point_code' => trim($data['point_code']),
                'point_type' => $data['point_type'],
                'longitude' => $data['longitude'],
                'latitude' => $data['latitude'],
                'easting_m' => round($utm['easting'], 4),
                'northing_m' => round($utm['northing'], 4),
                'elevation_m' => $data['elevation_m'] ?? null,
                'description' => $data['description'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            if ($this->measurementService->isPostGisConnection()) {
                DB::statement(
                    'UPDATE boundary_points
                     SET geom_wgs84 = ST_SetSRID(ST_MakePoint(CAST(? AS double precision), CAST(? AS double precision)), 4326),
                         geom_metric = ST_Transform(ST_SetSRID(ST_MakePoint(CAST(? AS double precision), CAST(? AS double precision)), 4326), CAST(? AS integer))
                     WHERE id = ?',
                    [$pt->longitude, $pt->latitude, $pt->longitude, $pt->latitude, $metricSrid, $pt->id]
                );
            }

            $this->auditService->log(
                'boundary_point.created',
                "Registered boundary point {$pt->point_code} in project {$project->project_code}",
                $pt,
                null,
                $pt->only(['point_code', 'point_type', 'longitude', 'latitude', 'easting_m', 'northing_m'])
            );

            return $pt;
        });

        return response()->json(['point' => $point], 201);
    }

    public function destroyBoundaryPoint(Request $request, BoundaryPoint $boundaryPoint): JsonResponse
    {
        $code = $boundaryPoint->point_code;
        $boundaryPoint->delete();

        $this->auditService->log('boundary_point.deleted', "Deleted boundary point {$code}");

        return response()->json(['status' => 'deleted']);
    }

    /**
     * Import validated GeoJSON polygons into the survey project.
     */
    public function importGeoJson(Request $request, SurveyProject $project): JsonResponse
    {
        $maxKb = (int) config('lrmis.storage.max_geojson_mb', 20) * 1024;
        $request->validate([
            'geojson_file' => ['required', 'file', "max:{$maxKb}"],
            'import_as' => ['nullable', 'in:child_parcel,parent_common_land'],
        ]);

        $raw = file_get_contents($request->file('geojson_file')->getRealPath());
        $decoded = json_decode((string) $raw, true);

        if (! is_array($decoded)) {
            return response()->json(['message' => 'Uploaded file is not valid JSON / GeoJSON.'], 422);
        }

        try {
            $features = $this->geoExportService->parseImportedGeoJson($decoded);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $importAs = $request->input('import_as', Parcel::TYPE_CHILD);
        $created = [];
        $errors = [];

        $nextSeq = $project->parcels()->count() + 1;

        foreach ($features as $idx => $feat) {
            $props = $feat['properties'];
            $parcelType = ($idx === 0 && $importAs === Parcel::TYPE_PARENT)
                ? Parcel::TYPE_PARENT
                : ($props['parcel_type'] ?? Parcel::TYPE_CHILD);

            if (! in_array($parcelType, [Parcel::TYPE_PARENT, Parcel::TYPE_CHILD], true)) {
                $parcelType = Parcel::TYPE_CHILD;
            }

            $baseNumber = isset($props['parcel_number']) && trim((string) $props['parcel_number']) !== ''
                ? trim((string) $props['parcel_number'])
                : ($parcelType === Parcel::TYPE_PARENT ? 'PARENT-001' : sprintf('IMP-%03d', $nextSeq++));

            // Guarantee unique parcel number within project
            $parcelNumber = $baseNumber;
            $suffix = 1;
            while ($project->parcels()->where('parcel_number', $parcelNumber)->exists()) {
                $parcelNumber = "{$baseNumber}-{$suffix}";
                $suffix++;
            }

            $classification = $props['classification'] ?? ($parcelType === Parcel::TYPE_PARENT ? 'grazing_common' : 'residential');
            if (! array_key_exists($classification, Parcel::CLASSIFICATIONS)) {
                $classification = 'other';
            }

            try {
                $parcel = $this->spatialService->createParcel($project, [
                    'parcel_number' => $parcelNumber,
                    'parcel_type' => $parcelType,
                    'classification' => $classification,
                    'survey_status' => 'draft',
                    'geometry_geojson' => $feat['geometry'],
                    'change_reason' => 'Imported from GeoJSON file',
                    'remarks' => $props['remarks'] ?? 'Imported via GIS Workstation GeoJSON upload',
                ], $request->user());
                $created[] = $parcel->parcel_number;
            } catch (InvalidArgumentException $e) {
                $errors[] = "Feature #{$idx} ({$parcelNumber}): ".$e->getMessage();
            }
        }

        $this->auditService->log(
            'geojson.imported',
            'Imported '.count($created)." parcel(s) from GeoJSON into project {$project->project_code}",
            $project,
            null,
            ['created' => $created, 'errors' => $errors]
        );

        return response()->json([
            'imported_count' => count($created),
            'created' => $created,
            'errors' => $errors,
        ]);
    }
}
