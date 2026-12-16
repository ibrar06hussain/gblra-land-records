<?php

namespace App\Services;

use App\Models\Parcel;
use App\Models\ParcelGeometryVersion;
use App\Models\SurveyProject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Handles transactional parcel persistence, PostGIS spatial synchronization,
 * geometry versioning, overlap detection, parent containment, and unallocated land reconciliation.
 */
class CadastralSpatialService
{
    public function __construct(
        private readonly MeasurementService $measurementService,
        private readonly AuditService $auditService,
    ) {}

    /**
     * Create a new parcel (parent common land or child plot) with transactional versioning & spatial checks.
     */
    public function createParcel(SurveyProject $project, array $attributes, User $actor): Parcel
    {
        $normalizedGeoJson = $this->measurementService->normalizeGeoJsonPolygon($attributes['geometry_geojson']);
        $standard = $project->measurementStandard ?? $this->measurementService->resolveStandard();
        $metricSrid = (int) ($project->metric_srid ?: config('lrmis.spatial.metric_srid', 32643));

        $measurement = $this->measurementService->measurePolygonGeoJson($normalizedGeoJson, $metricSrid, $standard);

        return DB::transaction(function () use ($project, $attributes, $actor, $normalizedGeoJson, $standard, $metricSrid, $measurement): Parcel {
            $parcelType = $attributes['parcel_type'] ?? Parcel::TYPE_CHILD;

            if ($parcelType === Parcel::TYPE_PARENT) {
                $existingParent = $project->parentParcel()->first();
                if ($existingParent) {
                    throw new InvalidArgumentException(
                        "Survey project already has a parent common land boundary ({$existingParent->parcel_number}). Edit the existing parent boundary instead."
                    );
                }
            }

            $parentId = null;
            if ($parcelType === Parcel::TYPE_CHILD) {
                $parentId = $attributes['parent_parcel_id'] ?? $project->parentParcel()->value('id');
            }

            $parcel = Parcel::create([
                'survey_project_id' => $project->id,
                'parent_parcel_id' => $parentId,
                'parcel_number' => trim((string) $attributes['parcel_number']),
                'parcel_type' => $parcelType,
                'classification' => $attributes['classification'] ?? ($parcelType === Parcel::TYPE_PARENT ? 'grazing_common' : 'residential'),
                'survey_status' => $attributes['survey_status'] ?? 'draft',
                'current_version_number' => 1,
                'geometry_geojson' => $normalizedGeoJson,
                'gis_area_sqm' => $measurement['area']['sq_meters'],
                'gis_area_sqft' => $measurement['area']['sq_feet'],
                'gis_area_sq_karam' => $measurement['area']['sq_karam'],
                'gis_perimeter_m' => $measurement['perimeter']['meters'],
                'gis_perimeter_ft' => $measurement['perimeter']['feet'],
                'gis_perimeter_karam' => $measurement['perimeter']['karam'],
                'gis_kanals' => $measurement['area']['kanals'],
                'gis_marlas' => $measurement['area']['marlas'],
                'gis_sarsahis' => $measurement['area']['sarsahis'],
                'gis_traditional_label' => $measurement['area']['traditional_label'],
                'gis_srid_used' => $metricSrid,
                'measurement_standard_id' => $standard->id,
                'is_geometry_valid' => $measurement['is_valid'],
                'validity_error' => $measurement['validity_error'],
                'remarks' => $attributes['remarks'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $version = ParcelGeometryVersion::create([
                'id' => (string) Str::uuid(),
                'parcel_id' => $parcel->id,
                'version_number' => 1,
                'geometry_geojson' => $normalizedGeoJson,
                'gis_area_sqm' => $measurement['area']['sq_meters'],
                'gis_perimeter_m' => $measurement['perimeter']['meters'],
                'gis_traditional_label' => $measurement['area']['traditional_label'],
                'change_reason' => $attributes['change_reason'] ?? 'Initial digitization',
                'changed_by' => $actor->id,
                'created_at' => now(),
            ]);

            $this->syncPostGisColumns($parcel, $version, $normalizedGeoJson, $metricSrid);

            // If a parent boundary was added after child parcels existed, link them automatically
            if ($parcel->isParent()) {
                $project->childParcels()->whereNull('parent_parcel_id')->update(['parent_parcel_id' => $parcel->id]);
            }

            $this->evaluateProjectSpatialIntegrity($project);

            $this->auditService->log(
                'parcel.created',
                "Created {$parcel->parcel_type} {$parcel->parcel_number} ({$parcel->gis_traditional_label}) in project {$project->project_code}",
                $parcel,
                null,
                [
                    'parcel_number' => $parcel->parcel_number,
                    'parcel_type' => $parcel->parcel_type,
                    'gis_area_sqm' => $parcel->gis_area_sqm,
                    'gis_traditional_label' => $parcel->gis_traditional_label,
                    'version' => 1,
                ],
                $actor->id
            );

            return $parcel->fresh();
        });
    }

    /**
     * Update an existing parcel's metadata and/or geometry (creating a new immutable geometry version when geometry changes).
     */
    public function updateParcel(Parcel $parcel, array $attributes, User $actor): Parcel
    {
        $project = $parcel->surveyProject;
        $standard = $project->measurementStandard ?? $this->measurementService->resolveStandard();
        $metricSrid = (int) ($project->metric_srid ?: config('lrmis.spatial.metric_srid', 32643));

        $oldSnapshot = [
            'parcel_number' => $parcel->parcel_number,
            'classification' => $parcel->classification,
            'survey_status' => $parcel->survey_status,
            'version' => $parcel->current_version_number,
            'gis_area_sqm' => $parcel->gis_area_sqm,
            'gis_traditional_label' => $parcel->gis_traditional_label,
        ];

        $geometryChanged = false;
        $normalizedGeoJson = $parcel->geometry_geojson;
        $measurement = null;

        if (isset($attributes['geometry_geojson']) && is_array($attributes['geometry_geojson'])) {
            $normalizedGeoJson = $this->measurementService->normalizeGeoJsonPolygon($attributes['geometry_geojson']);
            $geometryChanged = json_encode($normalizedGeoJson) !== json_encode($parcel->geometry_geojson);
            if ($geometryChanged) {
                $measurement = $this->measurementService->measurePolygonGeoJson($normalizedGeoJson, $metricSrid, $standard);
            }
        }

        return DB::transaction(function () use ($parcel, $project, $attributes, $actor, $oldSnapshot, $geometryChanged, $normalizedGeoJson, $measurement, $standard, $metricSrid): Parcel {
            $updateData = [
                'parcel_number' => isset($attributes['parcel_number']) ? trim((string) $attributes['parcel_number']) : $parcel->parcel_number,
                'classification' => $attributes['classification'] ?? $parcel->classification,
                'survey_status' => $attributes['survey_status'] ?? $parcel->survey_status,
                'remarks' => array_key_exists('remarks', $attributes) ? $attributes['remarks'] : $parcel->remarks,
                'updated_by' => $actor->id,
            ];

            if (array_key_exists('sanctioned_area_sqm', $attributes)) {
                $sanctionedSqM = $attributes['sanctioned_area_sqm'] !== null && $attributes['sanctioned_area_sqm'] !== ''
                    ? (float) $attributes['sanctioned_area_sqm']
                    : null;
                $updateData['sanctioned_area_sqm'] = $sanctionedSqM;
                $updateData['sanctioned_traditional_label'] = $sanctionedSqM !== null
                    ? $this->measurementService->convertAreaFromSqMeters($sanctionedSqM, $standard)['traditional_label']
                    : null;
                $updateData['sanctioned_by'] = $sanctionedSqM !== null ? $actor->id : null;
                $updateData['sanctioned_at'] = $sanctionedSqM !== null ? now() : null;
                $updateData['sanction_remarks'] = $attributes['sanction_remarks'] ?? $parcel->sanction_remarks;
            }

            $version = null;
            if ($geometryChanged && $measurement !== null) {
                $nextVersion = (int) $parcel->current_version_number + 1;
                $updateData = array_merge($updateData, [
                    'current_version_number' => $nextVersion,
                    'geometry_geojson' => $normalizedGeoJson,
                    'gis_area_sqm' => $measurement['area']['sq_meters'],
                    'gis_area_sqft' => $measurement['area']['sq_feet'],
                    'gis_area_sq_karam' => $measurement['area']['sq_karam'],
                    'gis_perimeter_m' => $measurement['perimeter']['meters'],
                    'gis_perimeter_ft' => $measurement['perimeter']['feet'],
                    'gis_perimeter_karam' => $measurement['perimeter']['karam'],
                    'gis_kanals' => $measurement['area']['kanals'],
                    'gis_marlas' => $measurement['area']['marlas'],
                    'gis_sarsahis' => $measurement['area']['sarsahis'],
                    'gis_traditional_label' => $measurement['area']['traditional_label'],
                    'gis_srid_used' => $metricSrid,
                    'measurement_standard_id' => $standard->id,
                    'is_geometry_valid' => $measurement['is_valid'],
                    'validity_error' => $measurement['validity_error'],
                ]);

                $parcel->update($updateData);

                $version = ParcelGeometryVersion::create([
                    'id' => (string) Str::uuid(),
                    'parcel_id' => $parcel->id,
                    'version_number' => $nextVersion,
                    'geometry_geojson' => $normalizedGeoJson,
                    'gis_area_sqm' => $measurement['area']['sq_meters'],
                    'gis_perimeter_m' => $measurement['perimeter']['meters'],
                    'gis_traditional_label' => $measurement['area']['traditional_label'],
                    'change_reason' => $attributes['change_reason'] ?? 'Boundary updated in GIS workstation',
                    'changed_by' => $actor->id,
                    'created_at' => now(),
                ]);

                $this->syncPostGisColumns($parcel, $version, $normalizedGeoJson, $metricSrid);
                $this->evaluateProjectSpatialIntegrity($project);
            } else {
                $parcel->update($updateData);
            }

            $this->auditService->log(
                $geometryChanged ? 'parcel.geometry_updated' : 'parcel.updated',
                ($geometryChanged ? "Updated geometry (v{$parcel->current_version_number}) for" : 'Updated metadata for')." parcel {$parcel->parcel_number}",
                $parcel,
                $oldSnapshot,
                [
                    'parcel_number' => $parcel->parcel_number,
                    'classification' => $parcel->classification,
                    'survey_status' => $parcel->survey_status,
                    'version' => $parcel->current_version_number,
                    'gis_area_sqm' => $parcel->gis_area_sqm,
                    'gis_traditional_label' => $parcel->gis_traditional_label,
                ],
                $actor->id
            );

            return $parcel->fresh();
        });
    }

    /**
     * Delete a parcel and re-evaluate project spatial integrity.
     */
    public function deleteParcel(Parcel $parcel, User $actor): void
    {
        $project = $parcel->surveyProject;
        $snapshot = [
            'parcel_number' => $parcel->parcel_number,
            'parcel_type' => $parcel->parcel_type,
            'gis_area_sqm' => $parcel->gis_area_sqm,
        ];

        DB::transaction(function () use ($parcel, $project, $actor, $snapshot): void {
            $parcelNumber = $parcel->parcel_number;
            $parcel->delete();
            $this->evaluateProjectSpatialIntegrity($project);

            $this->auditService->log(
                'parcel.deleted',
                "Deleted parcel {$parcelNumber} from project {$project->project_code}",
                null,
                $snapshot,
                null,
                $actor->id
            );
        });
    }

    /**
     * Evaluate overlap detection, parent containment, and unallocated / gap area across the project.
     * Uses authoritative PostGIS spatial operations on PostgreSQL.
     */
    public function evaluateProjectSpatialIntegrity(SurveyProject $project): array
    {
        $metricSrid = (int) ($project->metric_srid ?: config('lrmis.spatial.metric_srid', 32643));
        $standard = $project->measurementStandard ?? $this->measurementService->resolveStandard();
        $overlapTol = (float) config('lrmis.spatial.overlap_tolerance_sqm', 0.05);
        $containTol = (float) config('lrmis.spatial.containment_tolerance_m', 0.05);

        $parent = $project->parentParcel()->first();
        $children = $project->childParcels()->get();

        $overlapMap = [];
        $overlappingPairs = [];
        $outsideParent = [];
        $invalidParcels = [];

        foreach ($children as $child) {
            $overlapMap[$child->id] = [];
            if (! $child->is_geometry_valid) {
                $invalidParcels[] = [
                    'parcel_id' => $child->id,
                    'parcel_number' => $child->parcel_number,
                    'error' => $child->validity_error,
                ];
            }
        }
        if ($parent && ! $parent->is_geometry_valid) {
            $invalidParcels[] = [
                'parcel_id' => $parent->id,
                'parcel_number' => $parent->parcel_number,
                'error' => $parent->validity_error,
            ];
        }

        if ($this->measurementService->isPostGisConnection()) {
            // 1. Authoritative PostGIS overlap detection using GIST spatial index
            $overlaps = DB::select(
                'SELECT
                    a.id AS a_id,
                    a.parcel_number AS a_number,
                    b.id AS b_id,
                    b.parcel_number AS b_number,
                    ST_Area(ST_Intersection(a.geom_metric, b.geom_metric)) AS overlap_sqm
                FROM parcels a
                JOIN parcels b
                    ON a.survey_project_id = b.survey_project_id
                    AND a.id < b.id
                WHERE a.survey_project_id = ?
                    AND a.parcel_type = ?
                    AND b.parcel_type = ?
                    AND a.geom_metric IS NOT NULL
                    AND b.geom_metric IS NOT NULL
                    AND ST_Intersects(a.geom_metric, b.geom_metric)
                    AND ST_Area(ST_Intersection(a.geom_metric, b.geom_metric)) > CAST(? AS double precision)',
                [$project->id, Parcel::TYPE_CHILD, Parcel::TYPE_CHILD, $overlapTol]
            );

            foreach ($overlaps as $ov) {
                $areaSqM = round((float) $ov->overlap_sqm, 4);
                $conv = $this->measurementService->convertAreaFromSqMeters($areaSqM, $standard);
                $pair = [
                    'parcel_a_id' => $ov->a_id,
                    'parcel_a_number' => $ov->a_number,
                    'parcel_b_id' => $ov->b_id,
                    'parcel_b_number' => $ov->b_number,
                    'overlap_sqm' => $areaSqM,
                    'overlap_traditional' => $conv['traditional_label'],
                ];
                $overlappingPairs[] = $pair;
                $overlapMap[$ov->a_id][] = [
                    'with_parcel_id' => $ov->b_id,
                    'with_parcel_number' => $ov->b_number,
                    'overlap_sqm' => $areaSqM,
                    'overlap_traditional' => $conv['traditional_label'],
                ];
                $overlapMap[$ov->b_id][] = [
                    'with_parcel_id' => $ov->a_id,
                    'with_parcel_number' => $ov->a_number,
                    'overlap_sqm' => $areaSqM,
                    'overlap_traditional' => $conv['traditional_label'],
                ];
            }

            // 2. Authoritative PostGIS parent containment check
            if ($parent) {
                $containRows = DB::select(
                    'SELECT
                        c.id,
                        c.parcel_number,
                        ST_CoveredBy(c.geom_metric, ST_Buffer(p.geom_metric, CAST(? AS double precision))) AS is_within,
                        ST_Area(ST_Difference(c.geom_metric, p.geom_metric)) AS outside_sqm
                    FROM parcels c
                    JOIN parcels p ON p.id = ?
                    WHERE c.survey_project_id = ?
                        AND c.parcel_type = ?
                        AND c.geom_metric IS NOT NULL
                        AND p.geom_metric IS NOT NULL',
                    [$containTol, $parent->id, $project->id, Parcel::TYPE_CHILD]
                );

                foreach ($containRows as $row) {
                    $within = (bool) $row->is_within;
                    Parcel::where('id', $row->id)->update(['is_within_parent' => $within]);
                    if (! $within) {
                        $outsideSqM = round((float) $row->outside_sqm, 4);
                        $outsideParent[] = [
                            'parcel_id' => $row->id,
                            'parcel_number' => $row->parcel_number,
                            'outside_sqm' => $outsideSqM,
                            'outside_traditional' => $this->measurementService->convertAreaFromSqMeters($outsideSqM, $standard)['traditional_label'],
                        ];
                    }
                }
            }
        } else {
            // Non-PostGIS test fallback using projected UTM Zone 43N geometry (NEVER Web Mercator)
            $childUtmRings = [];
            foreach ($children as $child) {
                $childUtmRings[$child->id] = UtmProjectionHelper::projectRingToUtm(
                    $child->geometry_geojson['coordinates'][0],
                    $metricSrid
                );
            }

            $parentUtmRing = $parent
                ? UtmProjectionHelper::projectRingToUtm($parent->geometry_geojson['coordinates'][0], $metricSrid)
                : null;

            $childList = $children->values();
            $count = $childList->count();

            for ($i = 0; $i < $count; $i++) {
                $a = $childList[$i];
                $ringA = $childUtmRings[$a->id];

                // Parent containment check (vertices + edge midpoints within parent polygon or tolerance)
                if ($parentUtmRing !== null) {
                    $within = $this->isRingContainedInPolygon($ringA, $parentUtmRing, $containTol);
                    $a->update(['is_within_parent' => $within]);
                    if (! $within) {
                        $outsideParent[] = [
                            'parcel_id' => $a->id,
                            'parcel_number' => $a->parcel_number,
                            'outside_sqm' => null,
                            'outside_traditional' => 'Extends beyond parent boundary',
                        ];
                    }
                } else {
                    $a->update(['is_within_parent' => null]);
                }

                // Pairwise overlap check
                for ($j = $i + 1; $j < $count; $j++) {
                    $b = $childList[$j];
                    $ringB = $childUtmRings[$b->id];
                    $overlapSqM = $this->estimatePolygonOverlapSqM($ringA, $ringB);

                    if ($overlapSqM > $overlapTol) {
                        $overlapSqM = round($overlapSqM, 4);
                        $conv = $this->measurementService->convertAreaFromSqMeters($overlapSqM, $standard);
                        $overlappingPairs[] = [
                            'parcel_a_id' => $a->id,
                            'parcel_a_number' => $a->parcel_number,
                            'parcel_b_id' => $b->id,
                            'parcel_b_number' => $b->parcel_number,
                            'overlap_sqm' => $overlapSqM,
                            'overlap_traditional' => $conv['traditional_label'],
                        ];
                        $overlapMap[$a->id][] = [
                            'with_parcel_id' => $b->id,
                            'with_parcel_number' => $b->parcel_number,
                            'overlap_sqm' => $overlapSqM,
                            'overlap_traditional' => $conv['traditional_label'],
                        ];
                        $overlapMap[$b->id][] = [
                            'with_parcel_id' => $a->id,
                            'with_parcel_number' => $a->parcel_number,
                            'overlap_sqm' => $overlapSqM,
                            'overlap_traditional' => $conv['traditional_label'],
                        ];
                    }
                }
            }
        }

        // Persist overlap state back onto child parcels
        foreach ($children as $child) {
            $childOverlaps = $overlapMap[$child->id] ?? [];
            $hasOverlap = count($childOverlaps) > 0;
            $update = [
                'has_overlap' => $hasOverlap,
                'overlap_summary' => $hasOverlap ? $childOverlaps : null,
            ];
            if ($hasOverlap && $child->survey_status === 'draft') {
                $update['survey_status'] = 'disputed_overlap';
            }
            $child->update($update);
        }

        return $this->buildReconciliationSummary($project, $overlappingPairs, $outsideParent, $invalidParcels);
    }

    /**
     * Compute parent vs child area reconciliation & unallocated / gap land geometry.
     */
    public function getProjectReconciliation(SurveyProject $project): array
    {
        return $this->evaluateProjectSpatialIntegrity($project);
    }

    private function buildReconciliationSummary(
        SurveyProject $project,
        array $overlappingPairs,
        array $outsideParent,
        array $invalidParcels
    ): array {
        $standard = $project->measurementStandard ?? $this->measurementService->resolveStandard();
        $parent = $project->parentParcel()->first();
        $children = $project->childParcels()->get();

        $parentAreaSqM = $parent ? (float) $parent->gis_area_sqm : 0.0;
        $childrenGrossSqM = (float) $children->sum('gis_area_sqm');
        $totalOverlapSqM = array_sum(array_column($overlappingPairs, 'overlap_sqm'));

        $unallocatedGeoJson = null;
        $unallocatedSqM = max(0.0, $parentAreaSqM - max(0.0, $childrenGrossSqM - $totalOverlapSqM));
        $netAllocatedSqM = max(0.0, $parentAreaSqM - $unallocatedSqM);

        if ($parent && $this->measurementService->isPostGisConnection()) {
            $diffRow = DB::selectOne(
                'WITH child_union AS (
                    SELECT ST_UnaryUnion(ST_Collect(geom_metric)) AS u
                    FROM parcels
                    WHERE survey_project_id = ? AND parcel_type = ? AND geom_metric IS NOT NULL
                ),
                gap AS (
                    SELECT
                        CASE
                            WHEN child_union.u IS NULL THEN p.geom_metric
                            ELSE ST_Difference(p.geom_metric, child_union.u)
                        END AS gap_metric,
                        CASE
                            WHEN child_union.u IS NULL THEN 0
                            ELSE ST_Area(ST_Intersection(p.geom_metric, child_union.u))
                        END AS net_alloc_sqm
                    FROM parcels p, child_union
                    WHERE p.id = ?
                )
                SELECT
                    COALESCE(ST_Area(gap_metric), 0) AS unallocated_sqm,
                    COALESCE(net_alloc_sqm, 0) AS net_alloc_sqm,
                    CASE
                        WHEN gap_metric IS NOT NULL AND NOT ST_IsEmpty(gap_metric)
                        THEN ST_AsGeoJSON(ST_Transform(gap_metric, 4326))
                        ELSE NULL
                    END AS gap_geojson
                FROM gap',
                [$project->id, Parcel::TYPE_CHILD, $parent->id]
            );

            if ($diffRow) {
                $unallocatedSqM = max(0.0, (float) $diffRow->unallocated_sqm);
                $netAllocatedSqM = max(0.0, (float) $diffRow->net_alloc_sqm);
                $unallocatedGeoJson = $diffRow->gap_geojson ? json_decode($diffRow->gap_geojson, true) : null;
            }
        }

        $allocatedPct = $parentAreaSqM > 0 ? round(($netAllocatedSqM / $parentAreaSqM) * 100.0, 2) : 0.0;
        $unallocatedPct = $parentAreaSqM > 0 ? round(($unallocatedSqM / $parentAreaSqM) * 100.0, 2) : 0.0;

        return [
            'has_parent' => $parent !== null,
            'parent_parcel' => $parent,
            'child_count' => $children->count(),
            'parent_area' => $this->measurementService->convertAreaFromSqMeters($parentAreaSqM, $standard),
            'children_gross_area' => $this->measurementService->convertAreaFromSqMeters($childrenGrossSqM, $standard),
            'net_allocated_area' => $this->measurementService->convertAreaFromSqMeters($netAllocatedSqM, $standard),
            'overlap_area' => $this->measurementService->convertAreaFromSqMeters($totalOverlapSqM, $standard),
            'unallocated_area' => $this->measurementService->convertAreaFromSqMeters($unallocatedSqM, $standard),
            'allocated_percentage' => $allocatedPct,
            'unallocated_percentage' => $unallocatedPct,
            'overlapping_pairs' => $overlappingPairs,
            'outside_parent_parcels' => $outsideParent,
            'invalid_parcels' => $invalidParcels,
            'unallocated_geojson' => $unallocatedGeoJson,
            'is_clean' => count($overlappingPairs) === 0 && count($outsideParent) === 0 && count($invalidParcels) === 0,
        ];
    }

    /**
     * Synchronize native PostGIS geometry columns (SRID 4326 + metric UTM SRID) when running on PostgreSQL.
     */
    private function syncPostGisColumns(Parcel $parcel, ParcelGeometryVersion $version, array $geoJson, int $metricSrid): void
    {
        if (! $this->measurementService->isPostGisConnection()) {
            return;
        }

        $jsonStr = json_encode($geoJson, JSON_THROW_ON_ERROR);

        DB::statement(
            'UPDATE parcels
             SET geom_wgs84 = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326),
                 geom_metric = ST_Transform(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), CAST(? AS integer))
             WHERE id = ?',
            [$jsonStr, $jsonStr, $metricSrid, $parcel->id]
        );

        DB::statement(
            'UPDATE parcel_geometry_versions
             SET geom_wgs84 = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326),
                 geom_metric = ST_Transform(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), CAST(? AS integer))
             WHERE id = ?',
            [$jsonStr, $jsonStr, $metricSrid, $version->id]
        );
    }

    /**
     * Check whether every vertex & edge midpoint of child UTM ring lies inside or within tolerance of parent UTM ring.
     */
    private function isRingContainedInPolygon(array $childRing, array $parentRing, float $toleranceM): bool
    {
        $n = count($childRing) - 1;
        for ($i = 0; $i < $n; $i++) {
            $p = $childRing[$i];
            if (! $this->pointInOrNearPolygon($p, $parentRing, $toleranceM)) {
                return false;
            }
            $next = $childRing[$i + 1];
            $mid = [($p[0] + $next[0]) / 2.0, ($p[1] + $next[1]) / 2.0];
            if (! $this->pointInOrNearPolygon($mid, $parentRing, $toleranceM)) {
                return false;
            }
        }

        return true;
    }

    private function pointInOrNearPolygon(array $pt, array $ring, float $toleranceM): bool
    {
        if ($this->pointInPolygon($pt, $ring)) {
            return true;
        }

        // Check distance to each parent boundary edge (snapped edge tolerance)
        $n = count($ring) - 1;
        for ($i = 0; $i < $n; $i++) {
            if ($this->distancePointToSegment($pt, $ring[$i], $ring[$i + 1]) <= $toleranceM) {
                return true;
            }
        }

        return false;
    }

    private function pointInPolygon(array $pt, array $ring): bool
    {
        $inside = false;
        $x = $pt[0];
        $y = $pt[1];
        $n = count($ring) - 1;

        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $xi = $ring[$i][0];
            $yi = $ring[$i][1];
            $xj = $ring[$j][0];
            $yj = $ring[$j][1];

            $intersect = (($yi > $y) !== ($yj > $y))
                && ($x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 1e-12) + $xi);
            if ($intersect) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private function distancePointToSegment(array $p, array $a, array $b): float
    {
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $lenSq = $dx * $dx + $dy * $dy;
        if ($lenSq < 1e-12) {
            return hypot($p[0] - $a[0], $p[1] - $a[1]);
        }

        $t = max(0.0, min(1.0, (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $lenSq));
        $projX = $a[0] + $t * $dx;
        $projY = $a[1] + $t * $dy;

        return hypot($p[0] - $projX, $p[1] - $projY);
    }

    /**
     * Sutherland-Hodgman polygon intersection (exact for convex polygons, plus grid-sampling fallback for concave overlaps)
     * used ONLY in non-PostGIS test environments.
     */
    private function estimatePolygonOverlapSqM(array $ringA, array $ringB): float
    {
        $bboxA = $this->ringBbox($ringA);
        $bboxB = $this->ringBbox($ringB);

        $minX = max($bboxA[0], $bboxB[0]);
        $minY = max($bboxA[1], $bboxB[1]);
        $maxX = min($bboxA[2], $bboxB[2]);
        $maxY = min($bboxA[3], $bboxB[3]);

        if ($maxX <= $minX || $maxY <= $minY) {
            return 0.0;
        }

        // Exact Sutherland-Hodgman clipping for convex clip polygon (covers rectangles & typical cadastral plots exactly)
        if ($this->isConvexRing($ringB)) {
            $clipped = $this->sutherlandHodgmanClip($ringA, $ringB);
            if (count($clipped) >= 3) {
                $clipped[] = $clipped[0];

                return UtmProjectionHelper::ringAreaSqMeters($clipped);
            }

            return 0.0;
        }

        // Deterministic fine-grid integration over overlapping bbox for concave test polygons
        $steps = 40;
        $dx = ($maxX - $minX) / $steps;
        $dy = ($maxY - $minY) / $steps;
        $hits = 0;

        for ($ix = 0; $ix < $steps; $ix++) {
            $x = $minX + ($ix + 0.5) * $dx;
            for ($iy = 0; $iy < $steps; $iy++) {
                $y = $minY + ($iy + 0.5) * $dy;
                if ($this->pointInPolygon([$x, $y], $ringA) && $this->pointInPolygon([$x, $y], $ringB)) {
                    $hits++;
                }
            }
        }

        return $hits * $dx * $dy;
    }

    private function ringBbox(array $ring): array
    {
        $xs = array_column($ring, 0);
        $ys = array_column($ring, 1);

        return [min($xs), min($ys), max($xs), max($ys)];
    }

    private function isConvexRing(array $ring): bool
    {
        $pts = array_slice($ring, 0, count($ring) - 1);
        $n = count($pts);
        if ($n < 3) {
            return false;
        }
        $sign = 0;
        for ($i = 0; $i < $n; $i++) {
            $a = $pts[$i];
            $b = $pts[($i + 1) % $n];
            $c = $pts[($i + 2) % $n];
            $cross = ($b[0] - $a[0]) * ($c[1] - $b[1]) - ($b[1] - $a[1]) * ($c[0] - $b[0]);
            if (abs($cross) > 1e-7) {
                $curSign = $cross > 0 ? 1 : -1;
                if ($sign === 0) {
                    $sign = $curSign;
                } elseif ($sign !== $curSign) {
                    return false;
                }
            }
        }

        return true;
    }

    private function sutherlandHodgmanClip(array $subjectClosed, array $clipClosed): array
    {
        $output = array_slice($subjectClosed, 0, count($subjectClosed) - 1);
        $clip = array_slice($clipClosed, 0, count($clipClosed) - 1);

        // Ensure clip polygon is counter-clockwise
        $signedArea = 0.0;
        $m = count($clip);
        for ($i = 0; $i < $m; $i++) {
            $j = ($i + 1) % $m;
            $signedArea += ($clip[$i][0] * $clip[$j][1]) - ($clip[$j][0] * $clip[$i][1]);
        }
        if ($signedArea < 0) {
            $clip = array_reverse($clip);
        }

        for ($i = 0; $i < $m; $i++) {
            $cp1 = $clip[$i];
            $cp2 = $clip[($i + 1) % $m];
            $input = $output;
            $output = [];
            if (empty($input)) {
                break;
            }
            $s = $input[count($input) - 1];
            foreach ($input as $e) {
                if ($this->isInsideClipEdge($e, $cp1, $cp2)) {
                    if (! $this->isInsideClipEdge($s, $cp1, $cp2)) {
                        $output[] = $this->computeLineIntersection($s, $e, $cp1, $cp2);
                    }
                    $output[] = $e;
                } elseif ($this->isInsideClipEdge($s, $cp1, $cp2)) {
                    $output[] = $this->computeLineIntersection($s, $e, $cp1, $cp2);
                }
                $s = $e;
            }
        }

        return $output;
    }

    private function isInsideClipEdge(array $p, array $cp1, array $cp2): bool
    {
        return (($cp2[0] - $cp1[0]) * ($p[1] - $cp1[1]) - ($cp2[1] - $cp1[1]) * ($p[0] - $cp1[0])) >= -1e-9;
    }

    private function computeLineIntersection(array $s, array $e, array $cp1, array $cp2): array
    {
        $dc = [$cp1[0] - $cp2[0], $cp1[1] - $cp2[1]];
        $dp = [$s[0] - $e[0], $s[1] - $e[1]];
        $n1 = $cp1[0] * $cp2[1] - $cp1[1] * $cp2[0];
        $n2 = $s[0] * $e[1] - $s[1] * $e[0];
        $denom = $dc[0] * $dp[1] - $dc[1] * $dp[0];
        if (abs($denom) < 1e-12) {
            return $e;
        }

        return [
            ($n1 * $dp[0] - $n2 * $dc[0]) / $denom,
            ($n1 * $dp[1] - $n2 * $dc[1]) / $denom,
        ];
    }
}
