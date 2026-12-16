<?php

return [
    'app_title' => env('LRMIS_TITLE', 'GB-LRMIS Pilot Edition'),
    'department_name' => env('LRMIS_DEPARTMENT', 'Board of Revenue, Gilgit-Baltistan'),
    'government_name' => env('LRMIS_GOVERNMENT', 'Government of Gilgit-Baltistan'),
    'pilot_disclaimer' => 'DRAFT / PROVISIONAL PILOT RECORD — NOT A LEGAL RECORD OF RIGHTS. Provisional beneficiary allocation does not establish legal ownership.',

    'spatial' => [
        // WGS84 geographic coordinates for storage & GeoJSON/KML interchange
        'storage_srid' => (int) env('LRMIS_STORAGE_SRID', 4326),
        // UTM Zone 43N (72E - 78E) covers Minimarg, District Astore, Gilgit-Baltistan (~75.08E, 34.78N)
        // Official metric area, distance, and perimeter calculations MUST use this projected CRS, NEVER EPSG:3857.
        'metric_srid' => (int) env('LRMIS_METRIC_SRID', 32643),
        'default_center' => [
            'lon' => (float) env('LRMIS_DEFAULT_LON', 75.0833),
            'lat' => (float) env('LRMIS_DEFAULT_LAT', 34.7833),
            'zoom' => (int) env('LRMIS_DEFAULT_ZOOM', 17),
        ],
        // Minimum intersection area (sq metres) treated as an unintended overlap (excludes shared boundaries)
        'overlap_tolerance_sqm' => (float) env('LRMIS_OVERLAP_TOLERANCE_SQM', 0.05),
        // Containment buffer tolerance (metres) for snapping along parent boundary
        'containment_tolerance_m' => (float) env('LRMIS_CONTAINMENT_TOLERANCE_M', 0.05),
    ],

    'default_standard' => [
        'code' => 'GB-STD-5.5FT-V1',
        'name' => 'GB / Traditional Revenue Standard (5.5 ft Karam, 272.25 sq ft Marla)',
        'version' => '1.0',
        'karam_feet' => 5.5,
        'sarsahi_per_marla' => 9.0,
        'marla_per_kanal' => 20.0,
    ],

    'storage' => [
        'private_disk' => 'lrmis_private',
        'max_orthomosaic_mb' => (int) env('LRMIS_MAX_ORTHO_MB', 512),
        'max_geojson_mb' => (int) env('LRMIS_MAX_GEOJSON_MB', 20),
    ],

    'backup' => [
        'pg_dump_path' => env('PG_DUMP_PATH', 'pg_dump'),
        'directory' => 'backups',
    ],
];
