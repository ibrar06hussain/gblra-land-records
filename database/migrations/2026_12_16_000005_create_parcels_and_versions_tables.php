<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parcels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survey_project_id')->constrained('survey_projects')->cascadeOnDelete();
            $table->uuid('parent_parcel_id')->nullable()->index();
            $table->string('parcel_number', 60);
            $table->string('parcel_type', 40)->default('child_parcel')->index(); // parent_common_land, child_parcel
            $table->string('classification', 60)->default('residential')->index();
            $table->string('survey_status', 40)->default('draft')->index();
            $table->unsignedInteger('current_version_number')->default(1);
            $table->json('geometry_geojson');

            // Authoritative GIS-calculated measurements (computed server-side in projected UTM CRS, NEVER EPSG:3857)
            $table->decimal('gis_area_sqm', 16, 4)->default(0);
            $table->decimal('gis_area_sqft', 16, 4)->default(0);
            $table->decimal('gis_area_sq_karam', 16, 4)->default(0);
            $table->decimal('gis_perimeter_m', 14, 4)->default(0);
            $table->decimal('gis_perimeter_ft', 14, 4)->default(0);
            $table->decimal('gis_perimeter_karam', 14, 4)->default(0);
            $table->unsignedInteger('gis_kanals')->default(0);
            $table->unsignedInteger('gis_marlas')->default(0);
            $table->decimal('gis_sarsahis', 8, 2)->default(0);
            $table->string('gis_traditional_label', 80)->nullable();
            $table->integer('gis_srid_used')->default(32643);
            $table->foreignUuid('measurement_standard_id')->nullable()->constrained('measurement_standards')->nullOnDelete();

            // Sanctioned measurements preserved separately from GIS and raw field measurements
            $table->decimal('sanctioned_area_sqm', 16, 4)->nullable();
            $table->string('sanctioned_traditional_label', 80)->nullable();
            $table->foreignUuid('sanctioned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sanctioned_at')->nullable();
            $table->text('sanction_remarks')->nullable();

            // Spatial validation state
            $table->boolean('is_geometry_valid')->default(true)->index();
            $table->text('validity_error')->nullable();
            $table->boolean('is_within_parent')->nullable()->index();
            $table->boolean('has_overlap')->default(false)->index();
            $table->json('overlap_summary')->nullable();

            $table->text('remarks')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['survey_project_id', 'parcel_number']);
        });

        Schema::table('parcels', function (Blueprint $table) {
            $table->foreign('parent_parcel_id')->references('id')->on('parcels')->nullOnDelete();
        });

        Schema::create('parcel_geometry_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('geometry_geojson');
            $table->decimal('gis_area_sqm', 16, 4)->default(0);
            $table->decimal('gis_perimeter_m', 14, 4)->default(0);
            $table->string('gis_traditional_label', 80)->nullable();
            $table->string('change_reason', 255)->nullable();
            $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['parcel_id', 'version_number']);
        });

        if (DB::getDriverName() === 'pgsql') {
            $hasPostGis = (bool) (DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'postgis') AS installed")->installed ?? false);
            if ($hasPostGis) {
                DB::statement('ALTER TABLE parcels ADD COLUMN geom_wgs84 geometry(Polygon, 4326)');
                DB::statement('ALTER TABLE parcels ADD COLUMN geom_metric geometry(Polygon, 32643)');
                DB::statement('CREATE INDEX parcels_geom_wgs84_gist_idx ON parcels USING GIST (geom_wgs84)');
                DB::statement('CREATE INDEX parcels_geom_metric_gist_idx ON parcels USING GIST (geom_metric)');

                DB::statement('ALTER TABLE parcel_geometry_versions ADD COLUMN geom_wgs84 geometry(Polygon, 4326)');
                DB::statement('ALTER TABLE parcel_geometry_versions ADD COLUMN geom_metric geometry(Polygon, 32643)');
                DB::statement('CREATE INDEX parcel_versions_geom_metric_gist_idx ON parcel_geometry_versions USING GIST (geom_metric)');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('parcel_geometry_versions');
        Schema::dropIfExists('parcels');
    }
};
