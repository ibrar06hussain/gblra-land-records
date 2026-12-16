<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;

class SetupPilotDatabase extends Command
{
    protected $signature = 'lrmis:setup-db {--enable-postgis : Enable PostGIS extension and backfill geometry columns/GIST indexes if available}';
    protected $description = 'Create the isolated gb_lrmis_pilot PostgreSQL database and enable/backfill PostGIS when available.';

    public function handle(): int
    {
        $connection = config('database.default');
        $cfg = config("database.connections.{$connection}");

        if (($cfg['driver'] ?? null) !== 'pgsql') {
            $this->error("DB_CONNECTION is '{$connection}' ({$cfg['driver']}). Set DB_CONNECTION=pgsql in .env.");

            return self::FAILURE;
        }

        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (string) ($cfg['port'] ?? '5433');
        $dbName = (string) ($cfg['database'] ?? 'gb_lrmis_pilot');
        $user = (string) ($cfg['username'] ?? 'postgres');
        $pass = (string) ($cfg['password'] ?? '');

        if (! preg_match('/^[a-zA-Z0-9_]+$/', $dbName)) {
            $this->error("Unsafe database name: {$dbName}");

            return self::FAILURE;
        }

        try {
            $dsn = "pgsql:host={$host};port={$port};dbname=postgres";
            $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

            $version = (string) $pdo->query('SELECT version()')->fetchColumn();
            $this->info("Connected to PostgreSQL: {$version}");

            $stmt = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
            $stmt->execute([$dbName]);

            if (! $stmt->fetchColumn()) {
                $pdo->exec("CREATE DATABASE \"{$dbName}\"");
                $this->info("Created PostgreSQL database: {$dbName}");
            } else {
                $this->line("Database '{$dbName}' already exists.");
            }

            // Connect to target pilot database and check PostGIS availability
            $targetPdo = new PDO("pgsql:host={$host};port={$port};dbname={$dbName}", $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);

            $hasPostGisAvailable = (bool) $targetPdo
                ->query("SELECT EXISTS (SELECT 1 FROM pg_available_extensions WHERE name = 'postgis')")
                ->fetchColumn();

            if ($hasPostGisAvailable) {
                $targetPdo->exec('CREATE EXTENSION IF NOT EXISTS postgis');
                $pgisVer = (string) $targetPdo->query('SELECT PostGIS_Version()')->fetchColumn();
                $this->info("PostGIS extension enabled: {$pgisVer}");

                if ($this->option('enable-postgis')) {
                    $this->ensureAndBackfillPostGisColumns();
                }
            } else {
                $this->warn('PostGIS extension is NOT installed on this PostgreSQL instance yet.');
                $this->line('The pilot will run on PostgreSQL using authoritative UTM Zone 43N (EPSG:32643) calculations until PostGIS is installed.');
                $this->line('Once PostGIS is installed for PostgreSQL, run: php artisan lrmis:setup-db --enable-postgis');
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('PostgreSQL setup failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    private function ensureAndBackfillPostGisColumns(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('parcels')) {
            return;
        }

        DB::statement('ALTER TABLE parcels ADD COLUMN IF NOT EXISTS geom_wgs84 geometry(Polygon, 4326)');
        DB::statement('ALTER TABLE parcels ADD COLUMN IF NOT EXISTS geom_metric geometry(Polygon, 32643)');
        DB::statement('CREATE INDEX IF NOT EXISTS parcels_geom_wgs84_gist_idx ON parcels USING GIST (geom_wgs84)');
        DB::statement('CREATE INDEX IF NOT EXISTS parcels_geom_metric_gist_idx ON parcels USING GIST (geom_metric)');

        DB::statement('ALTER TABLE parcel_geometry_versions ADD COLUMN IF NOT EXISTS geom_wgs84 geometry(Polygon, 4326)');
        DB::statement('ALTER TABLE parcel_geometry_versions ADD COLUMN IF NOT EXISTS geom_metric geometry(Polygon, 32643)');
        DB::statement('CREATE INDEX IF NOT EXISTS parcel_versions_geom_metric_gist_idx ON parcel_geometry_versions USING GIST (geom_metric)');

        DB::statement('ALTER TABLE boundary_points ADD COLUMN IF NOT EXISTS geom_wgs84 geometry(Point, 4326)');
        DB::statement('ALTER TABLE boundary_points ADD COLUMN IF NOT EXISTS geom_metric geometry(Point, 32643)');
        DB::statement('CREATE INDEX IF NOT EXISTS boundary_points_geom_wgs84_gist_idx ON boundary_points USING GIST (geom_wgs84)');
        DB::statement('CREATE INDEX IF NOT EXISTS boundary_points_geom_metric_gist_idx ON boundary_points USING GIST (geom_metric)');

        // Backfill all existing rows from GeoJSON & lon/lat
        DB::statement("
            UPDATE parcels
            SET geom_wgs84 = ST_SetSRID(ST_GeomFromGeoJSON(geometry_geojson::text), 4326),
                geom_metric = ST_Transform(ST_SetSRID(ST_GeomFromGeoJSON(geometry_geojson::text), 4326), COALESCE(gis_srid_used, 32643))
            WHERE geom_wgs84 IS NULL AND geometry_geojson IS NOT NULL
        ");

        DB::statement("
            UPDATE parcel_geometry_versions
            SET geom_wgs84 = ST_SetSRID(ST_GeomFromGeoJSON(geometry_geojson::text), 4326),
                geom_metric = ST_Transform(ST_SetSRID(ST_GeomFromGeoJSON(geometry_geojson::text), 4326), 32643)
            WHERE geom_wgs84 IS NULL AND geometry_geojson IS NOT NULL
        ");

        DB::statement("
            UPDATE boundary_points
            SET geom_wgs84 = ST_SetSRID(ST_MakePoint(longitude::double precision, latitude::double precision), 4326),
                geom_metric = ST_Transform(ST_SetSRID(ST_MakePoint(longitude::double precision, latitude::double precision), 4326), 32643)
            WHERE geom_wgs84 IS NULL
        ");

        $this->info('PostGIS geometry columns, GIST indexes, and existing geometries synchronized.');
    }
}
