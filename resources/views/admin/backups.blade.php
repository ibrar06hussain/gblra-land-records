@extends('layouts.app')

@section('title', 'Database Backup & Recovery')

@section('content')
<h3 class="fw-bold mb-3">Database Backup Instructions &amp; Private Archives</h3>

<div class="card mb-4">
    <div class="card-header bg-white fw-bold">PostgreSQL Backup Commands (Isolated Pilot Database: <code>gb_lrmis_pilot</code>)</div>
    <div class="card-body small">
        <p>Run the built-in Artisan command on the government pilot server to write a compressed PostgreSQL dump into private storage (<code>storage/app/private/lrmis/backups/</code>):</p>
        <pre class="bg-dark text-light p-3 rounded">php artisan lrmis:backup-db</pre>

        <p class="mt-3">Or run <code>pg_dump</code> directly:</p>
        <pre class="bg-dark text-light p-3 rounded">pg_dump -h {{ $dbConfig['host'] ?? '127.0.0.1' }} -p {{ $dbConfig['port'] ?? '5433' }} -U {{ $dbConfig['username'] ?? 'postgres' }} -F c -f gb_lrmis_pilot_backup.dump {{ $dbConfig['database'] ?? 'gb_lrmis_pilot' }}</pre>

        <p class="mt-3">Restore into a clean isolated pilot database:</p>
        <pre class="bg-dark text-light p-3 rounded">createdb -h 127.0.0.1 -p {{ $dbConfig['port'] ?? '5433' }} -U postgres gb_lrmis_pilot_restore
psql -h 127.0.0.1 -p {{ $dbConfig['port'] ?? '5433' }} -U postgres -d gb_lrmis_pilot_restore -c "CREATE EXTENSION IF NOT EXISTS postgis;"
pg_restore -h 127.0.0.1 -p {{ $dbConfig['port'] ?? '5433' }} -U postgres -d gb_lrmis_pilot_restore gb_lrmis_pilot_backup.dump</pre>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white fw-bold">Existing Private Backup Files ({{ $files->count() }})</div>
    <div class="table-responsive">
        <table class="table table-sm small mb-0">
            <thead class="table-light">
                <tr><th>Filename</th><th>Size</th><th>Modified</th></tr>
            </thead>
            <tbody>
                @forelse($files as $f)
                    <tr>
                        <td><code>{{ $f['name'] }}</code></td>
                        <td>{{ number_format($f['size'] / 1024, 1) }} KB</td>
                        <td>{{ $f['modified'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center py-3 text-muted">No backups generated yet. Run <code>php artisan lrmis:backup-db</code> on the server.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
