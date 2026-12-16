<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survey_project_id')->constrained('survey_projects')->cascadeOnDelete();
            $table->string('full_name', 160);
            $table->string('father_or_husband_name', 160);
            $table->string('cnic', 30)->nullable()->index();
            $table->string('household_number', 60)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('village_mohalla', 120)->nullable();
            $table->text('remarks')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('parcel_beneficiaries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignUuid('beneficiary_id')->constrained('beneficiaries')->cascadeOnDelete();
            $table->decimal('share_numerator', 12, 4)->default(1);
            $table->decimal('share_denominator', 12, 4)->default(1);
            $table->decimal('share_percentage', 8, 4)->default(100.0000);
            $table->string('allocation_status', 40)->default('provisional')->index();
            // Pilot safeguard: provisional allocations NEVER grant legal ownership
            $table->boolean('is_legal_ownership')->default(false);
            $table->date('allocated_at')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['parcel_id', 'beneficiary_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcel_beneficiaries');
        Schema::dropIfExists('beneficiaries');
    }
};
