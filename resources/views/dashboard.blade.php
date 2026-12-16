@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="mb-0 fw-bold">GB-LRMIS Pilot Dashboard</h3>
        <div class="text-muted small">Minimarg, District Astore — Internal Cadastral Surveying &amp; Mapping Pilot</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('projects.create') }}" class="btn btn-gb">
            <i class="bi bi-plus-circle me-1"></i>Register Survey Project
        </a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="text-muted small">Survey Projects</div>
                <div class="fs-3 fw-bold">{{ $stats['projects'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="text-muted small">Digitized Child Plots</div>
                <div class="fs-3 fw-bold">{{ $stats['child_parcels'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card h-100" style="border-left-color: {{ $stats['overlaps'] > 0 ? '#dc3545' : '#198754' }};">
            <div class="card-body">
                <div class="text-muted small">Parcels With Overlaps</div>
                <div class="fs-3 fw-bold {{ $stats['overlaps'] > 0 ? 'text-danger' : 'text-success' }}">{{ $stats['overlaps'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="text-muted small">Proposed Beneficiaries</div>
                <div class="fs-3 fw-bold">{{ $stats['beneficiaries'] }}</div>
                <div class="small text-muted">Spatial Engine:
                    @if($stats['postgis_active'])
                        <span class="badge bg-success">PostGIS Active</span>
                    @else
                        <span class="badge bg-secondary">UTM Projection Mode</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span><i class="bi bi-folder2-open me-1"></i>Active Survey Projects</span>
                <a href="{{ route('projects.index') }}" class="btn btn-sm btn-outline-secondary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Project Code &amp; Title</th>
                            <th>Jurisdiction</th>
                            <th class="text-center">Child Plots</th>
                            <th class="text-end">Quick Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($projects as $project)
                            <tr>
                                <td>
                                    <div class="fw-bold">{{ $project->project_code }}</div>
                                    <div class="small text-muted">{{ $project->title }}</div>
                                </td>
                                <td class="small">
                                    <strong>Mouza {{ $project->mouza }}</strong><br>
                                    Tehsil {{ $project->tehsil }}, District {{ $project->district }}
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-primary rounded-pill">{{ $project->child_parcels_count }}</span>
                                </td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <a href="{{ route('gis.workstation', $project) }}" class="btn btn-gb">
                                            <i class="bi bi-map me-1"></i>Open GIS Map
                                        </a>
                                        <a href="{{ route('projects.show', $project) }}" class="btn btn-outline-secondary">Details</a>
                                        <a href="{{ route('reports.hub', $project) }}" class="btn btn-outline-dark">Reports</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center py-4 text-muted">
                                    No survey projects registered yet. Click <strong>Register Survey Project</strong> to begin.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-clock-history me-1"></i>Recent Audit Activity
            </div>
            <div class="list-group list-group-flush">
                @forelse($recentAudits as $ev)
                    <div class="list-group-item py-2">
                        <div class="d-flex justify-content-between">
                            <span class="badge bg-light text-dark border">{{ $ev->event_type }}</span>
                            <span class="text-muted" style="font-size: 0.74rem;">{{ $ev->created_at?->diffForHumans() }}</span>
                        </div>
                        <div class="small mt-1">{{ $ev->description }}</div>
                        <div class="text-muted" style="font-size: 0.72rem;">By: {{ $ev->user?->name ?? 'System' }}</div>
                    </div>
                @empty
                    <div class="list-group-item text-muted small">No audit events logged yet.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
