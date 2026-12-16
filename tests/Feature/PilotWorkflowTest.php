<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Beneficiary;
use App\Models\MeasurementStandard;
use App\Models\Orthomosaic;
use App\Models\Parcel;
use App\Models\ParcelBeneficiary;
use App\Models\SurveyProject;
use App\Models\User;
use App\Services\MusaviService;
use App\Services\UtmProjectionHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PilotWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $patwari;
    private MeasurementStandard $standard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Pilot Admin',
            'username' => 'admin',
            'email' => 'admin@gb-lrmis.local',
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
            'password' => Hash::make('Admin@12345'),
        ]);

        $this->patwari = User::create([
            'name' => 'Patwari Minimarg',
            'username' => 'patwari',
            'email' => 'patwari@gb-lrmis.local',
            'role' => User::ROLE_SURVEY_OPERATOR,
            'is_active' => true,
            'password' => Hash::make('Patwari@12345'),
        ]);

        $this->standard = MeasurementStandard::getDefault();
    }

    private function makeRectGeoJson(float $dx1, float $dy1, float $dx2, float $dy2): array
    {
        $origin = UtmProjectionHelper::lonLatToUtm(75.0833, 34.7833, 32643);
        $e0 = $origin['easting'];
        $n0 = $origin['northing'];

        $pts = [
            UtmProjectionHelper::utmToLonLat($e0 + $dx1, $n0 + $dy1, 32643),
            UtmProjectionHelper::utmToLonLat($e0 + $dx2, $n0 + $dy1, 32643),
            UtmProjectionHelper::utmToLonLat($e0 + $dx2, $n0 + $dy2, 32643),
            UtmProjectionHelper::utmToLonLat($e0 + $dx1, $n0 + $dy2, 32643),
        ];
        $ring = array_map(static fn ($c) => [$c['lon'], $c['lat']], $pts);
        $ring[] = $ring[0];

        return ['type' => 'Polygon', 'coordinates' => [$ring]];
    }

    public function test_authentication_and_role_based_access_control(): void
    {
        $this->get('/')->assertRedirect('/login');

        $this->post('/login', ['login' => 'patwari', 'password' => 'Patwari@12345'])
            ->assertRedirect('/');

        $this->get('/admin/users')->assertStatus(403);

        $this->actingAs($this->admin)->get('/admin/users')->assertStatus(200);
        $this->actingAs($this->admin)->get('/admin/audit')->assertStatus(200);
    }

    public function test_full_end_to_end_pilot_cadastral_workflow(): void
    {
        Storage::fake('lrmis_private');

        // 1. Register survey project
        $res = $this->actingAs($this->patwari)->post('/projects', [
            'project_code' => 'GB-AST-MMG-TEST-01',
            'title' => 'Minimarg Test Common Land Survey',
            'district' => 'Astore',
            'tehsil' => 'Astore',
            'mouza' => 'Minimarg',
            'patwar_circle' => 'Minimarg',
            'target_area_kanals' => 60,
            'metric_srid' => 32643,
            'measurement_standard_id' => $this->standard->id,
            'survey_date' => '2026-12-16',
            'surveyor_name' => 'Patwari Minimarg',
            'status' => 'in_progress',
        ]);
        $res->assertRedirect();
        $project = SurveyProject::where('project_code', 'GB-AST-MMG-TEST-01')->firstOrFail();

        // 2. Upload drone orthomosaic overlay to private storage
        $fakeOrtho = UploadedFile::fake()->image('minimarg_ortho.png', 200, 200);
        $this->actingAs($this->patwari)->post("/projects/{$project->id}/orthomosaics", [
            'name' => 'WebODM Minimarg Test Ortho',
            'layer_type' => 'image_overlay',
            'orthomosaic_file' => $fakeOrtho,
            'source_crs' => 'EPSG:32643',
            'min_lon' => 75.080,
            'min_lat' => 34.780,
            'max_lon' => 75.090,
            'max_lat' => 34.790,
            'gsd_cm' => 2.5,
            'processing_software' => 'WebODM',
        ])->assertRedirect();

        $ortho = Orthomosaic::where('survey_project_id', $project->id)->firstOrFail();
        $this->assertNotNull($ortho->source_sha256);
        Storage::disk('lrmis_private')->assertExists($ortho->source_file_path);

        // 3. Draw parent common land boundary (~60 kanals = 200m x 151.76m)
        $parentRes = $this->actingAs($this->patwari)->postJson("/projects/{$project->id}/parcels", [
            'parcel_number' => 'MMG-P000',
            'parcel_type' => Parcel::TYPE_PARENT,
            'classification' => 'grazing_common',
            'survey_status' => 'verified_draft',
            'geometry_geojson' => $this->makeRectGeoJson(0, 0, 200, 151.76),
        ]);
        $parentRes->assertStatus(201);
        $parentId = $parentRes->json('parcel.id');
        $this->assertSame(60, $parentRes->json('parcel.gis_kanals'));

        // 4. Digitize two child plots (first clean, second intentionally overlapping first!)
        $c1 = $this->actingAs($this->patwari)->postJson("/projects/{$project->id}/parcels", [
            'parcel_number' => 'MMG-001',
            'parcel_type' => Parcel::TYPE_CHILD,
            'classification' => 'residential',
            'geometry_geojson' => $this->makeRectGeoJson(10, 10, 60, 50), // 50x40 = 2000 sqm
        ])->assertStatus(201)->json('parcel');

        $c2 = $this->actingAs($this->patwari)->postJson("/projects/{$project->id}/parcels", [
            'parcel_number' => 'MMG-002',
            'parcel_type' => Parcel::TYPE_CHILD,
            'classification' => 'residential',
            'geometry_geojson' => $this->makeRectGeoJson(50, 10, 100, 50), // overlaps 10x40 = 400 sqm!
        ])->assertStatus(201)->json('parcel');

        // 5. Verify overlap detection & reload in GIS workspace data
        $gisData = $this->actingAs($this->patwari)->getJson("/projects/{$project->id}/gis/data")->assertStatus(200)->json();
        $this->assertCount(1, $gisData['reconciliation']['overlapping_pairs']);
        $this->assertEqualsWithDelta(400.0, $gisData['reconciliation']['overlapping_pairs'][0]['overlap_sqm'], 2.0);
        $this->assertFalse($gisData['reconciliation']['is_clean']);

        // 6. Edit MMG-002 geometry to resolve overlap -> verify versioning (v2) & clean reconciliation
        $this->actingAs($this->patwari)->putJson("/parcels/{$c2['id']}", [
            'geometry_geojson' => $this->makeRectGeoJson(60, 10, 110, 50), // cleanly adjacent at x=60
            'change_reason' => 'Resolved boundary overlap with MMG-001',
        ])->assertStatus(200);

        $parcel2 = Parcel::findOrFail($c2['id']);
        $this->assertSame(2, $parcel2->current_version_number);
        $this->assertSame(2, $parcel2->versions()->count());
        $this->assertFalse($parcel2->has_overlap);
        $this->assertTrue($parcel2->is_within_parent);

        // 7. Record manual field measurement separately from GIS measurements
        $this->actingAs($this->patwari)->post("/parcels/{$c1['id']}/field-measurements", [
            'from_point_ref' => 'P1',
            'to_point_ref' => 'P2',
            'measurement_category' => 'rectangular_area',
            'measurement_method' => 'zarib_chain',
            'input_unit' => 'karam',
            'dim_a' => 29.8,
            'dim_b' => 23.8,
            'remarks' => 'Field chain check',
        ])->assertRedirect();

        // Verify MMG-002 Field Book explicitly states "Not recorded" instead of inventing missing field measurements
        $this->actingAs($this->patwari)
            ->get("/parcels/{$c2['id']}/field-book")
            ->assertStatus(200)
            ->assertSee('Not recorded');

        // 8. Register proposed beneficiary and assign provisional share (NEVER legal ownership)
        $this->actingAs($this->patwari)->post("/projects/{$project->id}/beneficiaries", [
            'full_name' => 'Synthetic Beneficiary A',
            'father_or_husband_name' => 'Father A',
            'cnic' => '71201-1234567-1',
        ])->assertRedirect();

        $ben = Beneficiary::where('survey_project_id', $project->id)->firstOrFail();
        $this->actingAs($this->patwari)->post("/parcels/{$c1['id']}/allocations", [
            'beneficiary_id' => $ben->id,
            'share_numerator' => 1,
            'share_denominator' => 1,
            'allocation_status' => 'provisional',
            'is_legal_ownership' => true, // attempt to tamper -> must be forced to false
        ])->assertRedirect();

        $alloc = ParcelBeneficiary::where('parcel_id', $c1['id'])->firstOrFail();
        $this->assertFalse($alloc->is_legal_ownership);

        // 9. Verify printable A4 and A3 Digital Musavi & scale consistency
        $musaviService = app(MusaviService::class);
        $a4 = $musaviService->buildMusaviData($project, 'A4_landscape');
        $a3 = $musaviService->buildMusaviData($project, 'A3_landscape');
        $this->assertTrue($a4['fits_page']);
        $this->assertTrue($a3['fits_page']);
        $this->assertLessThanOrEqual($a4['scale_denominator'], $a3['scale_denominator']);

        $this->actingAs($this->patwari)
            ->get("/projects/{$project->id}/reports/musavi?paper=A3_landscape")
            ->assertStatus(200)
            ->assertSee('DRAFT MUSAVI')
            ->assertSee('MMG-001')
            ->assertSee('Minimarg');

        // 10. Verify GeoJSON & KML exports + GeoJSON import
        $geoExport = $this->actingAs($this->patwari)
            ->get("/projects/{$project->id}/export/geojson")
            ->assertStatus(200);
        $exportedJson = json_decode($geoExport->getContent(), true);
        $this->assertSame('FeatureCollection', $exportedJson['type']);
        $this->assertGreaterThanOrEqual(3, count($exportedJson['features']));

        $kmlExport = $this->actingAs($this->patwari)
            ->get("/projects/{$project->id}/export/kml")
            ->assertStatus(200);
        $this->assertStringContainsString('<kml xmlns="http://www.opengis.net/kml/2.2">', $kmlExport->getContent());
        $this->assertStringContainsString('MMG-001', $kmlExport->getContent());

        // 11. Verify all 7 report pages render cleanly
        $this->actingAs($this->patwari)->get("/projects/{$project->id}/reports")->assertStatus(200);
        $this->actingAs($this->patwari)->get("/projects/{$project->id}/reports/parcel-register")->assertStatus(200);
        $this->actingAs($this->patwari)->get("/projects/{$project->id}/reports/beneficiary-register")->assertStatus(200);
        $this->actingAs($this->patwari)->get("/projects/{$project->id}/reports/reconciliation")->assertStatus(200);
        $this->actingAs($this->patwari)->get("/projects/{$project->id}/reports/unallocated")->assertStatus(200);
        $this->actingAs($this->patwari)->get("/projects/{$project->id}/reports/validation")->assertStatus(200);
        $this->actingAs($this->patwari)->get("/projects/{$project->id}/reports/field-book")->assertStatus(200);

        // 12. Verify GeoJSON Import creates a new parcel cleanly
        $importPayload = json_encode([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature',
                'properties' => ['parcel_number' => 'MMG-IMP-01', 'classification' => 'agricultural'],
                'geometry' => $this->makeRectGeoJson(120, 10, 170, 50),
            ]],
        ]);
        $importFile = UploadedFile::fake()->createWithContent('import.geojson', $importPayload);
        $this->actingAs($this->patwari)
            ->postJson("/projects/{$project->id}/gis/import-geojson", ['geojson_file' => $importFile])
            ->assertStatus(200)
            ->assertJson(['imported_count' => 1]);

        // 13. Verify audit trail recorded operations
        $this->assertGreaterThanOrEqual(5, AuditEvent::count());
        $this->assertTrue(AuditEvent::where('event_type', 'parcel.geometry_updated')->exists());
        $this->assertTrue(AuditEvent::where('event_type', 'beneficiary.allocated_provisional')->exists());
        $this->assertTrue(AuditEvent::where('event_type', 'geojson.imported')->exists());
    }

    public function test_minimarg_pilot_seeder_produces_clean_60_kanal_dataset(): void
    {
        $this->seed(\Database\Seeders\MinimargPilotSeeder::class);

        $project = SurveyProject::where('project_code', 'GB-AST-MMG-2026-001')->firstOrFail();
        $this->assertSame('Minimarg', $project->mouza);
        $this->assertSame('Astore', $project->district);

        $parent = $project->parentParcel()->firstOrFail();
        $this->assertSame(60, $parent->gis_kanals);
        $this->assertSame(6, $project->childParcels()->count());
        $this->assertSame(0, $project->childParcels()->where('has_overlap', true)->count());
        $this->assertSame(0, $project->childParcels()->where('is_within_parent', false)->count());
        $this->assertSame(0, ParcelBeneficiary::where('is_legal_ownership', true)->count());
    }
}
