<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $available = (bool) (DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_available_extensions WHERE name = 'postgis') AS avail")->avail ?? false);
            if ($available) {
                DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');
            }
        }
    }

    public function down(): void
    {
        // Do not drop PostGIS extension automatically on rollback to avoid breaking shared objects.
    }
};
