<?php

namespace Tests\Unit;

use App\Models\MeasurementStandard;
use App\Services\MeasurementService;
use App\Services\UtmProjectionHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class MeasurementServiceTest extends TestCase
{
    use RefreshDatabase;

    private MeasurementService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(MeasurementService::class);
    }

    public function test_default_standard_converts_exact_kanal_marla_sarsahi(): void
    {
        // 1 Kanal = 20 Marla = 180 Sarsahi = 5,445 sq ft = 505.8570528 sq m
        $oneKanalSqM = 505.8570528;
        $res = $this->service->convertAreaFromSqMeters($oneKanalSqM);

        $this->assertEqualsWithDelta(5445.0, $res['sq_feet'], 0.01);
        $this->assertEqualsWithDelta(180.0, $res['sq_karam'], 0.01);
        $this->assertSame(1, $res['kanals']);
        $this->assertSame(0, $res['marlas']);
        $this->assertEqualsWithDelta(0.0, $res['sarsahis'], 0.01);
        $this->assertSame('1K - 0M - 0.00S', $res['traditional_label']);
    }

    public function test_configurable_alternative_standard_225_sqft_marla(): void
    {
        $alt = MeasurementStandard::create([
            'code' => 'ALT-5FT-V1',
            'name' => '5ft Karam Standard',
            'version' => '1.0',
            'karam_feet' => 5.0,
            'feet_per_meter' => 1 / 0.3048,
            'karam_meters' => 1.524,
            'sq_feet_per_sq_karam' => 25.0,
            'sq_karam_per_sarsahi' => 1.0,
            'sarsahi_per_marla' => 9.0,
            'marla_per_kanal' => 20.0,
            'sq_meters_per_sarsahi' => 2.322576,
            'sq_meters_per_marla' => 20.903184,
            'sq_meters_per_kanal' => 418.06368,
            'is_default' => false,
            'is_active' => true,
        ]);

        // 4,500 sq ft = 20 * 225 sq ft = 1 Kanal under 5ft standard
        $res = $this->service->convertAreaFromSqMeters(418.06368, $alt);
        $this->assertSame('1K - 0M - 0.00S', $res['traditional_label']);
        $this->assertEqualsWithDelta(4500.0, $res['sq_feet'], 0.02);
    }

    public function test_rectangular_and_triangular_area_calculations(): void
    {
        // 18 karam x 10 karam = 180 sq karam = 1 Kanal
        $rect = $this->service->calculateRectangularArea(18, 10, 'karam');
        $this->assertSame('1K - 0M - 0.00S', $rect['traditional_label']);

        // 3-4-5 right triangle in karam -> area = 6 sq karam = 6 Sarsahi
        $heron = $this->service->calculateTriangularAreaBySides(3, 4, 5, 'karam');
        $this->assertEqualsWithDelta(6.0, $heron['sq_karam'], 0.01);
        $this->assertSame('0K - 0M - 6.00S', $heron['traditional_label']);

        // Base 6 karam, height 6 karam -> area = 18 sq karam = 2 Marla
        $bh = $this->service->calculateTriangularAreaByBaseHeight(6, 6, 'karam');
        $this->assertSame('0K - 2M - 0.00S', $bh['traditional_label']);
    }

    public function test_invalid_triangle_inequality_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->calculateTriangularAreaBySides(2, 3, 10, 'karam');
    }

    public function test_rejects_web_mercator_srid_for_official_calculations(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UtmProjectionHelper::assertValidMetricSrid(3857);
    }

    public function test_measures_60_kanal_minimarg_polygon_accurately_in_utm_43n(): void
    {
        $origin = UtmProjectionHelper::lonLatToUtm(75.0833, 34.7833, 32643);
        $e0 = $origin['easting'];
        $n0 = $origin['northing'];

        // Exact 60 Kanals (~30,352 m^2 = 200 m x 151.76 m)
        $corners = [
            UtmProjectionHelper::utmToLonLat($e0, $n0, 32643),
            UtmProjectionHelper::utmToLonLat($e0 + 200.0, $n0, 32643),
            UtmProjectionHelper::utmToLonLat($e0 + 200.0, $n0 + 151.76, 32643),
            UtmProjectionHelper::utmToLonLat($e0, $n0 + 151.76, 32643),
        ];
        $ring = array_map(static fn ($c) => [$c['lon'], $c['lat']], $corners);
        $ring[] = $ring[0];

        $result = $this->service->measurePolygonGeoJson(['type' => 'Polygon', 'coordinates' => [$ring]], 32643);

        $this->assertTrue($result['is_valid']);
        $this->assertEqualsWithDelta(30352.0, $result['area']['sq_meters'], 2.0);
        $this->assertSame(60, $result['area']['kanals']);
        $this->assertEqualsWithDelta(703.52, $result['perimeter']['meters'], 0.2);
        $this->assertCount(4, $result['segments']);
    }

    public function test_detects_self_intersecting_bowtie_polygon(): void
    {
        $origin = UtmProjectionHelper::lonLatToUtm(75.0833, 34.7833, 32643);
        $e0 = $origin['easting'];
        $n0 = $origin['northing'];

        $pts = [
            UtmProjectionHelper::utmToLonLat($e0, $n0, 32643),
            UtmProjectionHelper::utmToLonLat($e0 + 40, $n0 + 40, 32643),
            UtmProjectionHelper::utmToLonLat($e0 + 40, $n0, 32643),
            UtmProjectionHelper::utmToLonLat($e0, $n0 + 40, 32643),
        ];
        $ring = array_map(static fn ($c) => [$c['lon'], $c['lat']], $pts);
        $ring[] = $ring[0];

        $result = $this->service->measurePolygonGeoJson(['type' => 'Polygon', 'coordinates' => [$ring]], 32643);
        $this->assertFalse($result['is_valid']);
    }
}
