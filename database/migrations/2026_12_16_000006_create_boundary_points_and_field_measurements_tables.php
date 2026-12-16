<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boundary_points', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survey_project_id')->constrained('survey_projects')->cascadeOnDelete();
            $table->foreignUuid('parcel_id')->nullable()->constrained('parcels')->nullOnDelete();
            $table->string('point_code', 50);
            $table->string('point_type', 40)->default('boundary_pillar')->index();
            $table->decimal('longitude', 12, 8);
            $table->decimal('latitude', 12, 8);
            $table->decimal('easting_m', 14, 4)->nullable();
            $table->decimal('northing_m', 14, 4)->nullable();
            $table->decimal('elevation_m', 10, 3)->nullable();
            $table->unsignedInteger('sequence_order')->nullable();
            $table->string('description', 255)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['survey_project_id', 'point_code']);
        });

        if (DB::getDriverName() === 'pgsql') {
            $hasPostGis = (bool) (DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'postgis') AS installed")->installed ?? false);
            if ($hasPostGis) {
                DB::statement('ALTER TABLE boundary_points ADD COLUMN geom_wgs84 geometry(Point, 4326)');
                DB::statement('ALTER TABLE boundary_points ADD COLUMN geom_metric geometry(Point, 32643)');
                DB::statement('CREATE INDEX boundary_points_geom_wgs84_gist_idx ON boundary_points USING GIST (geom_wgs84)');
                DB::statement('CREATE INDEX boundary_points_geom_metric_gist_idx ON boundary_points USING GIST (geom_metric)');
            }
        }

        Schema::create('field_measurements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->string('from_point_ref', 60)->nullable();
            $table->string('to_point_ref', 60)->nullable();
            $table->string('measurement_category', 40)->default('boundary_segment')->index();
            $table->string('measurement_method', 50)->default('measuring_tape');
            $table->string('input_unit', 20)->default('karam'); // karam, feet, meters
            $table->decimal('measured_length', 14, 4)->nullable();
            $table->decimal('length_meters', 14, 4)->nullable();
            $table->decimal('length_feet', 14, 4)->nullable();
            $table->decimal('length_karam', 14, 4)->nullable();
            $table->decimal('dim_a', 14, 4)->nullable();
            $table->decimal('dim_b', 14, 4)->nullable();
            $table->decimal('dim_c', 14, 4)->nullable();
            $table->decimal('computed_area_sqm', 16, 4)->nullable();
            $table->decimal('computed_area_sqft', 16, 4)->nullable();
            $table->string('computed_traditional_label', 80)->nullable();
            $table->date('measured_at')->nullable();
            $table->string('measured_by_name', 140)->nullable();
            $table->text('remarks')->nullable();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_measurements');
        Schema::dropIfExists('boundary_points');
    }
};
