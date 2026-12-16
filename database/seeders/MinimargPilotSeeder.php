<?php

namespace Database\Seeders;

use App\Models\Beneficiary;
use App\Models\BoundaryPoint;
use App\Models\FieldMeasurement;
use App\Models\MeasurementStandard;
use App\Models\Parcel;
use App\Models\ParcelBeneficiary;
use App\Models\SurveyProject;
use App\Models\User;
use App\Services\CadastralSpatialService;
use App\Services\MeasurementService;
use App\Services\UtmProjectionHelper;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MinimargPilotSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Assistant Commissioner / Pilot Admin',
                'email' => 'admin@gb-lrmis.local',
                'role' => User::ROLE_ADMINISTRATOR,
                'designation' => 'Pilot Administrator (Board of Revenue GB)',
                'is_active' => true,
                'password' => Hash::make('Admin@12345'),
            ]
        );

        $patwari = User::firstOrCreate(
            ['username' => 'patwari'],
            [
                'name' => 'Muhammad Ali (Patwari Minimarg)',
                'email' => 'patwari@gb-lrmis.local',
                'role' => User::ROLE_SURVEY_OPERATOR,
                'designation' => 'Patwari Halqa Minimarg, Tehsil Astore',
                'is_active' => true,
                'password' => Hash::make('Patwari@12345'),
            ]
        );

        // Primary GB Revenue Standard (5.5 ft Karam -> 30.25 sq ft Sarsahi -> 272.25 sq ft Marla -> 5445 sq ft Kanal)
        $standard = MeasurementStandard::getDefault();

        // Secondary configurable standard (225 sq ft Marla / 5 ft Karam) for versioned standard demonstration
        MeasurementStandard::firstOrCreate(
            ['code' => 'GB-ALT-5.0FT-V1'],
            [
                'name' => 'Alternative Urban Standard (5.0 ft Karam, 225 sq ft Marla)',
                'version' => '1.0',
                'karam_feet' => 5.0,
                'feet_per_meter' => 1 / MeasurementService::METERS_PER_FOOT,
                'karam_meters' => 5.0 * MeasurementService::METERS_PER_FOOT,
                'sq_feet_per_sq_karam' => 25.0,
                'sq_karam_per_sarsahi' => 1.0,
                'sarsahi_per_marla' => 9.0,
                'marla_per_kanal' => 20.0,
                'sq_meters_per_sarsahi' => pow(5.0 * MeasurementService::METERS_PER_FOOT, 2),
                'sq_meters_per_marla' => pow(5.0 * MeasurementService::METERS_PER_FOOT, 2) * 9.0,
                'sq_meters_per_kanal' => pow(5.0 * MeasurementService::METERS_PER_FOOT, 2) * 180.0,
                'is_default' => false,
                'is_active' => true,
                'notes' => 'Alternative 225 sq ft Marla standard preserved separately for configurable project support.',
                'created_by' => $admin->id,
            ]
        );

        // Synthetic 60-Kanal Minimarg Common Land Survey Project
        $project = SurveyProject::firstOrCreate(
            ['project_code' => 'GB-AST-MMG-2026-001'],
            [
                'title' => 'Minimarg Common Land Pilot Survey (Approx. 60 Kanals — Synthetic Demo)',
                'district' => 'Astore',
                'tehsil' => 'Astore',
                'mouza' => 'Minimarg',
                'patwar_circle' => 'Minimarg',
                'khasra_block' => 'Shamlat Block A (Pilot)',
                'target_area_kanals' => 60.0000,
                'metric_srid' => 32643,
                'measurement_standard_id' => $standard->id,
                'survey_date' => now()->toDateString(),
                'surveyor_name' => $patwari->name,
                'verifier_name' => 'Girdawar Qanoongo, Tehsil Astore',
                'status' => 'in_progress',
                'remarks' => 'Synthetic pilot test dataset (~60 Kanals at Minimarg, District Astore, Gilgit-Baltistan). Replace with authorized field survey data upon deployment.',
                'created_by' => $admin->id,
            ]
        );

        if ($project->parcels()->exists()) {
            return;
        }

        /** @var CadastralSpatialService $spatialService */
        $spatialService = app(CadastralSpatialService::class);
        /** @var MeasurementService $measurementService */
        $measurementService = app(MeasurementService::class);

        // Anchor origin in UTM Zone 43N at Minimarg (~75.0833E, 34.7833N)
        // 60 Kanals = 60 * 505.8570528 = 30,351.423 sq m -> 200 m (E-W) x 151.757 m (N-S)
        $origin = UtmProjectionHelper::lonLatToUtm(75.0833, 34.7833, 32643);
        $e0 = $origin['easting'];
        $n0 = $origin['northing'];

        $rectPolygon = static function (float $dx1, float $dy1, float $dx2, float $dy2) use ($e0, $n0): array {
            $corners = [
                UtmProjectionHelper::utmToLonLat($e0 + $dx1, $n0 + $dy1, 32643),
                UtmProjectionHelper::utmToLonLat($e0 + $dx2, $n0 + $dy1, 32643),
                UtmProjectionHelper::utmToLonLat($e0 + $dx2, $n0 + $dy2, 32643),
                UtmProjectionHelper::utmToLonLat($e0 + $dx1, $n0 + $dy2, 32643),
            ];
            $ring = array_map(static fn ($c) => [$c['lon'], $c['lat']], $corners);
            $ring[] = $ring[0];

            return ['type' => 'Polygon', 'coordinates' => [$ring]];
        };

        // 1. Parent Common Land Boundary (~60 Kanals = 30,352 m²)
        $parent = $spatialService->createParcel($project, [
            'parcel_number' => 'MMG-PARENT-001',
            'parcel_type' => Parcel::TYPE_PARENT,
            'classification' => 'grazing_common',
            'survey_status' => 'verified_draft',
            'geometry_geojson' => $rectPolygon(0, 0, 200.0, 151.76),
            'change_reason' => 'Initial synthetic 60-kanal parent common land boundary (Minimarg pilot)',
            'remarks' => 'Outer boundary of ~60 Kanal common land block at Minimarg, District Astore.',
        ], $patwari);

        // 2. Register 4 corner boundary pillars (Burji) for the parent boundary
        $cornerDefs = [
            ['BP-01', 0.0, 0.0, 'South-West Corner Pillar (Parent Common Land)'],
            ['BP-02', 200.0, 0.0, 'South-East Corner Pillar (Parent Common Land)'],
            ['BP-03', 200.0, 151.76, 'North-East Corner Pillar (Parent Common Land)'],
            ['BP-04', 0.0, 151.76, 'North-West Corner Pillar (Parent Common Land)'],
        ];
        foreach ($cornerDefs as $idx => [$code, $dx, $dy, $desc]) {
            $ll = UtmProjectionHelper::utmToLonLat($e0 + $dx, $n0 + $dy, 32643);
            BoundaryPoint::create([
                'survey_project_id' => $project->id,
                'parcel_id' => $parent->id,
                'point_code' => $code,
                'point_type' => 'boundary_pillar',
                'longitude' => $ll['lon'],
                'latitude' => $ll['lat'],
                'easting_m' => round($e0 + $dx, 4),
                'northing_m' => round($n0 + $dy, 4),
                'elevation_m' => 2845.0,
                'sequence_order' => $idx + 1,
                'description' => $desc,
                'created_by' => $patwari->id,
            ]);
        }

        // 3. Synthetic Child Parcels inside the 60-Kanal parent (leaving ~22 Kanals unallocated common reserve)
        $childSpecs = [
            ['MMG-001', 'residential',     'provisional_allocated', 5,   5,   60,  50,  'Proposed Residential Plot #1 (South-West Sector)'],
            ['MMG-002', 'residential',     'provisional_allocated', 60,  5,   115, 50,  'Proposed Residential Plot #2 (Adjacent to MMG-001)'],
            ['MMG-003', 'agricultural',    'provisional_allocated', 115, 5,   195, 65,  'Proposed Agricultural Terrace Plot #3'],
            ['MMG-004', 'road_pathway',    'verified_draft',        5,   50,  115, 60,  'Internal Access Pathway (10 m wide)'],
            ['MMG-005', 'residential',     'field_measured',        5,   60,  65,  110, 'Proposed Residential Plot #5 (North of Pathway)'],
            ['MMG-006', 'public_facility', 'draft',                 65,  60,  115, 110, 'Proposed Community Facility / School Reserve'],
        ];

        $createdChildren = [];
        foreach ($childSpecs as [$num, $cls, $status, $x1, $y1, $x2, $y2, $rem]) {
            $createdChildren[$num] = $spatialService->createParcel($project, [
                'parcel_number' => $num,
                'parcel_type' => Parcel::TYPE_CHILD,
                'classification' => $cls,
                'survey_status' => $status,
                'geometry_geojson' => $rectPolygon($x1, $y1, $x2, $y2),
                'change_reason' => 'Initial synthetic pilot plot digitization',
                'remarks' => $rem,
            ], $patwari);
        }

        // 4. Add original field measurements on MMG-001 (separately preserved from GIS calculations!)
        $p1 = $createdChildren['MMG-001'];
        $lenSouth = $measurementService->convertLength(55.0, 'meters', $standard);
        $lenEast = $measurementService->convertLength(45.0, 'meters', $standard);
        $rectCheck = $measurementService->calculateRectangularArea(32.80, 26.85, 'karam', $standard);

        FieldMeasurement::create([
            'parcel_id' => $p1->id,
            'from_point_ref' => 'P1',
            'to_point_ref' => 'P2',
            'measurement_category' => 'boundary_segment',
            'measurement_method' => 'zarib_chain',
            'input_unit' => 'karam',
            'measured_length' => 32.80,
            'length_meters' => $lenSouth['meters'],
            'length_feet' => $lenSouth['feet'],
            'length_karam' => 32.80,
            'measured_at' => now()->toDateString(),
            'measured_by_name' => $patwari->name,
            'remarks' => 'South boundary chained on ground with standard 5.5 ft karam',
            'recorded_by' => $patwari->id,
        ]);

        FieldMeasurement::create([
            'parcel_id' => $p1->id,
            'from_point_ref' => 'P2',
            'to_point_ref' => 'P3',
            'measurement_category' => 'boundary_segment',
            'measurement_method' => 'measuring_tape',
            'input_unit' => 'karam',
            'measured_length' => 26.85,
            'length_meters' => $lenEast['meters'],
            'length_feet' => $lenEast['feet'],
            'length_karam' => 26.85,
            'measured_at' => now()->toDateString(),
            'measured_by_name' => $patwari->name,
            'remarks' => 'East boundary taped on level ground',
            'recorded_by' => $patwari->id,
        ]);

        FieldMeasurement::create([
            'parcel_id' => $p1->id,
            'from_point_ref' => 'P1-P2',
            'to_point_ref' => 'P2-P3',
            'measurement_category' => 'rectangular_area',
            'measurement_method' => 'zarib_chain',
            'input_unit' => 'karam',
            'dim_a' => 32.80,
            'dim_b' => 26.85,
            'computed_area_sqm' => $rectCheck['sq_meters'],
            'computed_area_sqft' => $rectCheck['sq_feet'],
            'computed_traditional_label' => $rectCheck['traditional_label'],
            'measured_at' => now()->toDateString(),
            'measured_by_name' => $patwari->name,
            'remarks' => 'Traditional rectangular Patwari field book calculation (synthetic demo)',
            'recorded_by' => $patwari->id,
        ]);

        // 5. Synthetic Proposed Beneficiaries (Provisional Only — NEVER Legal Ownership)
        $ben1 = Beneficiary::create([
            'survey_project_id' => $project->id,
            'full_name' => 'Ghulam Rasool (Synthetic Demo)',
            'father_or_husband_name' => 'Abdul Karim',
            'cnic' => '71201-0000001-1',
            'household_number' => 'HH-MMG-01',
            'phone' => '0355-0000001',
            'village_mohalla' => 'Minimarg Bala',
            'remarks' => 'Synthetic pilot test record',
            'created_by' => $patwari->id,
        ]);

        $ben2 = Beneficiary::create([
            'survey_project_id' => $project->id,
            'full_name' => 'Bashir Ahmed (Synthetic Demo)',
            'father_or_husband_name' => 'Abdul Karim',
            'cnic' => '71201-0000002-3',
            'household_number' => 'HH-MMG-02',
            'phone' => '0355-0000002',
            'village_mohalla' => 'Minimarg Bala',
            'remarks' => 'Co-provisional claimant (synthetic)',
            'created_by' => $patwari->id,
        ]);

        $ben3 = Beneficiary::create([
            'survey_project_id' => $project->id,
            'full_name' => 'Sher Baz Khan (Synthetic Demo)',
            'father_or_husband_name' => 'Muhammad Ibrahim',
            'cnic' => '71201-0000003-5',
            'household_number' => 'HH-MMG-03',
            'phone' => '0355-0000003',
            'village_mohalla' => 'Minimarg Payeen',
            'remarks' => 'Synthetic pilot test record',
            'created_by' => $patwari->id,
        ]);

        // Assign provisional shares (strictly non-legal!)
        ParcelBeneficiary::create([
            'parcel_id' => $createdChildren['MMG-001']->id,
            'beneficiary_id' => $ben1->id,
            'share_numerator' => 1,
            'share_denominator' => 2,
            'share_percentage' => 50.0,
            'allocation_status' => 'provisional',
            'is_legal_ownership' => false,
            'allocated_at' => now()->toDateString(),
            'remarks' => 'Provisional 1/2 share proposal',
            'recorded_by' => $patwari->id,
        ]);

        ParcelBeneficiary::create([
            'parcel_id' => $createdChildren['MMG-001']->id,
            'beneficiary_id' => $ben2->id,
            'share_numerator' => 1,
            'share_denominator' => 2,
            'share_percentage' => 50.0,
            'allocation_status' => 'provisional',
            'is_legal_ownership' => false,
            'allocated_at' => now()->toDateString(),
            'remarks' => 'Provisional 1/2 share proposal',
            'recorded_by' => $patwari->id,
        ]);

        ParcelBeneficiary::create([
            'parcel_id' => $createdChildren['MMG-002']->id,
            'beneficiary_id' => $ben3->id,
            'share_numerator' => 1,
            'share_denominator' => 1,
            'share_percentage' => 100.0,
            'allocation_status' => 'proposed_reviewed',
            'is_legal_ownership' => false,
            'allocated_at' => now()->toDateString(),
            'remarks' => 'Provisional full plot proposal — pending revenue verification',
            'recorded_by' => $patwari->id,
        ]);
    }
}
