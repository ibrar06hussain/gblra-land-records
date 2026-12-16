<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measurement_standards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 60)->unique();
            $table->string('name', 160);
            $table->string('version', 30)->default('1.0');
            $table->decimal('karam_feet', 10, 6)->default(5.500000);
            $table->decimal('feet_per_meter', 12, 8)->default(3.28083990);
            $table->decimal('karam_meters', 10, 6)->default(1.676400);
            $table->decimal('sq_feet_per_sq_karam', 12, 6)->default(30.250000);
            $table->decimal('sq_karam_per_sarsahi', 10, 6)->default(1.000000);
            $table->decimal('sarsahi_per_marla', 10, 6)->default(9.000000);
            $table->decimal('marla_per_kanal', 10, 6)->default(20.000000);
            $table->decimal('sq_meters_per_sarsahi', 14, 8)->default(2.81031696);
            $table->decimal('sq_meters_per_marla', 14, 8)->default(25.29285264);
            $table->decimal('sq_meters_per_kanal', 14, 8)->default(505.85705280);
            $table->boolean('is_default')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('measurement_standards');
    }
};
