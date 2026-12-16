<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orthomosaics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survey_project_id')->constrained('survey_projects')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('layer_type', 40)->default('geotiff_cog')->index(); // geotiff_cog, xyz_tiles, image_overlay
            $table->string('source_file_path')->nullable();
            $table->string('source_original_filename')->nullable();
            $table->unsignedBigInteger('source_file_size_bytes')->nullable();
            $table->string('source_sha256', 64)->nullable();
            $table->string('tile_url_template')->nullable();
            $table->string('tile_directory_path')->nullable();
            $table->string('source_crs', 60)->default('EPSG:32643');
            $table->json('bounds_wgs84')->nullable(); // [minLon, minLat, maxLon, maxLat]
            $table->decimal('gsd_cm', 8, 3)->nullable();
            $table->date('capture_date')->nullable();
            $table->string('drone_platform', 120)->nullable();
            $table->string('processing_software', 120)->default('WebODM');
            $table->text('provenance_notes')->nullable();
            $table->boolean('is_visible_default')->default(true);
            $table->decimal('opacity', 3, 2)->default(0.90);
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orthomosaics');
    }
};
