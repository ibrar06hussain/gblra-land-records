<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survey_projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('project_code', 60)->unique();
            $table->string('title', 200);
            $table->string('district', 100);
            $table->string('tehsil', 100);
            $table->string('mouza', 120);
            $table->string('patwar_circle', 120)->nullable();
            $table->string('khasra_block', 120)->nullable();
            $table->decimal('target_area_kanals', 12, 4)->nullable();
            $table->integer('metric_srid')->default(32643);
            $table->foreignUuid('measurement_standard_id')->constrained('measurement_standards');
            $table->date('survey_date')->nullable();
            $table->string('surveyor_name', 150)->nullable();
            $table->string('verifier_name', 150)->nullable();
            $table->string('status', 40)->default('draft')->index();
            $table->text('remarks')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['district', 'tehsil', 'mouza']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_projects');
    }
};
