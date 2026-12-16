<?php

namespace App\Services;

use App\Models\Parcel;
use App\Models\SurveyProject;
use InvalidArgumentException;

class GeoExportService
{
    public function __construct(
        private readonly MeasurementService $measurementService,
    ) {}

    /**
     * Build a GeoJSON FeatureCollection for a survey project (parcels + optional boundary points).
     */
    public function buildProjectGeoJson(SurveyProject $project, bool $includeBoundaryPoints = true): array
    {
        $parcels = $project->parcels()->with(['allocations.beneficiary', 'measurementStandard'])->get();
        $features = [];

        foreach ($parcels as $parcel) {
            $beneficiaryNames = $parcel->allocations
                ->map(fn ($alloc) => $alloc->beneficiary?->full_name.' ('.$alloc->shareFractionLabel().' — PROVISIONAL)')
                ->filter()
                ->values()
                ->all();

            $features[] = [
                'type' => 'Feature',
                'id' => $parcel->id,
                'geometry' => $parcel->geometry_geojson,
                'properties' => [
                    'feature_kind' => 'parcel',
                    'parcel_id' => $parcel->id,
                    'parcel_number' => $parcel->parcel_number,
                    'parcel_type' => $parcel->parcel_type,
                    'classification' => $parcel->classification,
                    'survey_status' => $parcel->survey_status,
                    'version' => $parcel->current_version_number,
                    'gis_area_sqm' => (float) $parcel->gis_area_sqm,
                    'gis_area_sqft' => (float) $parcel->gis_area_sqft,
                    'gis_area_sq_karam' => (float) $parcel->gis_area_sq_karam,
                    'gis_perimeter_m' => (float) $parcel->gis_perimeter_m,
                    'gis_perimeter_karam' => (float) $parcel->gis_perimeter_karam,
                    'gis_traditional_area' => $parcel->gis_traditional_label,
                    'gis_srid_used' => (int) $parcel->gis_srid_used,
                    'sanctioned_area_sqm' => $parcel->sanctioned_area_sqm !== null ? (float) $parcel->sanctioned_area_sqm : null,
                    'sanctioned_traditional_area' => $parcel->sanctioned_traditional_label,
                    'is_geometry_valid' => (bool) $parcel->is_geometry_valid,
                    'is_within_parent' => $parcel->is_within_parent,
                    'has_overlap' => (bool) $parcel->has_overlap,
                    'provisional_beneficiaries' => $beneficiaryNames,
                    'legal_status_notice' => 'PROVISIONAL PILOT RECORD — NOT LEGAL OWNERSHIP',
                    'project_code' => $project->project_code,
                    'district' => $project->district,
                    'tehsil' => $project->tehsil,
                    'mouza' => $project->mouza,
                ],
            ];
        }

        if ($includeBoundaryPoints) {
            foreach ($project->boundaryPoints()->get() as $pt) {
                $features[] = [
                    'type' => 'Feature',
                    'id' => $pt->id,
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [(float) $pt->longitude, (float) $pt->latitude],
                    ],
                    'properties' => [
                        'feature_kind' => 'boundary_point',
                        'point_id' => $pt->id,
                        'point_code' => $pt->point_code,
                        'point_type' => $pt->point_type,
                        'easting_m' => $pt->easting_m,
                        'northing_m' => $pt->northing_m,
                        'elevation_m' => $pt->elevation_m,
                        'description' => $pt->description,
                    ],
                ];
            }
        }

        return [
            'type' => 'FeatureCollection',
            'name' => $project->project_code,
            'metadata' => [
                'application' => config('lrmis.app_title'),
                'project_code' => $project->project_code,
                'project_title' => $project->title,
                'district' => $project->district,
                'tehsil' => $project->tehsil,
                'mouza' => $project->mouza,
                'storage_crs' => 'EPSG:4326',
                'measurement_crs' => 'EPSG:'.$project->metric_srid,
                'measurement_standard' => $project->measurementStandard?->code,
                'exported_at' => now()->toIso8601String(),
                'disclaimer' => config('lrmis.pilot_disclaimer'),
            ],
            'features' => $features,
        ];
    }

    /**
     * Build a standards-compliant OGC KML 2.2 document for a survey project.
     */
    public function buildProjectKml(SurveyProject $project): string
    {
        $parcels = $project->parcels()->with('allocations.beneficiary')->get();
        $points = $project->boundaryPoints()->get();

        $esc = static fn (?string $val): string => htmlspecialchars((string) $val, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $xml = [];
        $xml[] = '<?xml version="1.0" encoding="UTF-8"?>';
        $xml[] = '<kml xmlns="http://www.opengis.net/kml/2.2">';
        $xml[] = '  <Document>';
        $xml[] = '    <name>'.$esc($project->project_code.' - '.$project->title).'</name>';
        $xml[] = '    <description>'.$esc(
            "District: {$project->district}, Tehsil: {$project->tehsil}, Mouza: {$project->mouza}. ".
            config('lrmis.pilot_disclaimer')
        ).'</description>';

        // Styles for parent boundary, child parcel, overlap warning, and boundary points
        $xml[] = '    <Style id="parentBoundaryStyle"><LineStyle><color>ff0000cc</color><width>3</width></LineStyle><PolyStyle><color>220000cc</color></PolyStyle></Style>';
        $xml[] = '    <Style id="childParcelStyle"><LineStyle><color>ff1565c0</color><width>2</width></LineStyle><PolyStyle><color>5542a5f5</color></PolyStyle></Style>';
        $xml[] = '    <Style id="overlapParcelStyle"><LineStyle><color>ff0000ff</color><width>2.5</width></LineStyle><PolyStyle><color>660000ff</color></PolyStyle></Style>';
        $xml[] = '    <Style id="pointStyle"><IconStyle><scale>0.8</scale></IconStyle></Style>';

        $xml[] = '    <Folder>';
        $xml[] = '      <name>Cadastral Parcels (Provisional Draft)</name>';

        foreach ($parcels as $parcel) {
            $styleUrl = $parcel->isParent()
                ? '#parentBoundaryStyle'
                : ($parcel->has_overlap ? '#overlapParcelStyle' : '#childParcelStyle');

            $beneficiaries = $parcel->allocations
                ->map(fn ($a) => ($a->beneficiary?->full_name ?? 'Unknown').' ('.$a->shareFractionLabel().', Provisional)')
                ->implode('; ');

            $desc = "Parcel No: {$parcel->parcel_number}\n"
                ."Type: {$parcel->parcel_type}\n"
                ."Classification: {$parcel->classification}\n"
                ."Status: {$parcel->survey_status}\n"
                ."GIS Area (Traditional): {$parcel->gis_traditional_label}\n"
                ."GIS Area (Metric): {$parcel->gis_area_sqm} sq m ({$parcel->gis_area_sqft} sq ft)\n"
                ."GIS Perimeter: {$parcel->gis_perimeter_m} m ({$parcel->gis_perimeter_karam} karam)\n"
                ."Version: v{$parcel->current_version_number}\n"
                ."Provisional Beneficiaries: ".($beneficiaries !== '' ? $beneficiaries : 'None assigned')."\n"
                ."Notice: DRAFT / PROVISIONAL ONLY — NOT LEGAL OWNERSHIP";

            $outerRing = $parcel->geometry_geojson['coordinates'][0] ?? [];
            $coordTokens = [];
            foreach ($outerRing as $pt) {
                $coordTokens[] = sprintf('%.8f,%.8f,0', (float) $pt[0], (float) $pt[1]);
            }

            $xml[] = '      <Placemark>';
            $xml[] = '        <name>'.$esc($parcel->parcel_number.' ('.$parcel->gis_traditional_label.')').'</name>';
            $xml[] = '        <description>'.$esc($desc).'</description>';
            $xml[] = '        <styleUrl>'.$styleUrl.'</styleUrl>';
            $xml[] = '        <ExtendedData>';
            $xml[] = '          <Data name="parcel_id"><value>'.$esc($parcel->id).'</value></Data>';
            $xml[] = '          <Data name="parcel_number"><value>'.$esc($parcel->parcel_number).'</value></Data>';
            $xml[] = '          <Data name="gis_area_sqm"><value>'.$parcel->gis_area_sqm.'</value></Data>';
            $xml[] = '          <Data name="gis_traditional_area"><value>'.$esc($parcel->gis_traditional_label).'</value></Data>';
            $xml[] = '          <Data name="gis_srid"><value>EPSG:'.$parcel->gis_srid_used.'</value></Data>';
            $xml[] = '        </ExtendedData>';
            $xml[] = '        <Polygon>';
            $xml[] = '          <outerBoundaryIs><LinearRing><coordinates>'.implode(' ', $coordTokens).'</coordinates></LinearRing></outerBoundaryIs>';
            $xml[] = '        </Polygon>';
            $xml[] = '      </Placemark>';
        }

        $xml[] = '    </Folder>';

        if ($points->isNotEmpty()) {
            $xml[] = '    <Folder>';
            $xml[] = '      <name>Boundary Points</name>';
            foreach ($points as $pt) {
                $xml[] = '      <Placemark>';
                $xml[] = '        <name>'.$esc($pt->point_code).'</name>';
                $xml[] = '        <description>'.$esc("Type: {$pt->point_type}; E: {$pt->easting_m}, N: {$pt->northing_m}; {$pt->description}").'</description>';
                $xml[] = '        <styleUrl>#pointStyle</styleUrl>';
                $xml[] = '        <Point><coordinates>'.sprintf('%.8f,%.8f,%.3f', (float) $pt->longitude, (float) $pt->latitude, (float) ($pt->elevation_m ?? 0)).'</coordinates></Point>';
                $xml[] = '      </Placemark>';
            }
            $xml[] = '    </Folder>';
        }

        $xml[] = '  </Document>';
        $xml[] = '</kml>';

        return implode("\n", $xml);
    }

    /**
     * Parse and extract polygon features from uploaded GeoJSON (FeatureCollection, Feature, or bare Polygon).
     *
     * @return array<int, array{geometry: array, properties: array}>
     */
    public function parseImportedGeoJson(array $decoded): array
    {
        $type = $decoded['type'] ?? null;
        $rawFeatures = [];

        if ($type === 'FeatureCollection' && isset($decoded['features']) && is_array($decoded['features'])) {
            $rawFeatures = $decoded['features'];
        } elseif ($type === 'Feature' && isset($decoded['geometry'])) {
            $rawFeatures = [$decoded];
        } elseif ($type === 'Polygon') {
            $rawFeatures = [['type' => 'Feature', 'geometry' => $decoded, 'properties' => []]];
        } else {
            throw new InvalidArgumentException('Uploaded GeoJSON must be a FeatureCollection, Feature, or Polygon.');
        }

        $extracted = [];
        foreach ($rawFeatures as $idx => $feat) {
            $geom = $feat['geometry'] ?? null;
            if (! is_array($geom)) {
                continue;
            }
            $geomType = $geom['type'] ?? null;
            $props = is_array($feat['properties'] ?? null) ? $feat['properties'] : [];

            if ($geomType === 'Polygon') {
                $extracted[] = [
                    'geometry' => $this->measurementService->normalizeGeoJsonPolygon($geom),
                    'properties' => $props,
                ];
            } elseif ($geomType === 'MultiPolygon' && is_array($geom['coordinates'] ?? null)) {
                foreach ($geom['coordinates'] as $partIdx => $polyCoords) {
                    $partProps = $props;
                    if (isset($partProps['parcel_number'])) {
                        $partProps['parcel_number'] .= '-P'.($partIdx + 1);
                    }
                    $extracted[] = [
                        'geometry' => $this->measurementService->normalizeGeoJsonPolygon([
                            'type' => 'Polygon',
                            'coordinates' => $polyCoords,
                        ]),
                        'properties' => $partProps,
                    ];
                }
            }
        }

        if (empty($extracted)) {
            throw new InvalidArgumentException('No valid Polygon features were found in the uploaded GeoJSON.');
        }

        return $extracted;
    }
}
