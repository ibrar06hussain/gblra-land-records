@extends('layouts.app')

@section('title', 'Survey Projects')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="mb-0 fw-bold">Survey Projects</h3>
        <div class="text-muted small">Manage pilot cadastral survey projects and jurisdiction boundaries</div>
    </div>
    <a href="{{ route('projects.create') }}" class="btn btn-gb">
        <i class="bi bi-plus-circle me-1"></i>Register New Survey Project
    </a>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Code</th>
                    <th>Title</th>
                    <th>District / Tehsil / Mouza</th>
                    <th>Target (Kanals)</th>
                    <th>Standard &amp; CRS</th>
                    <th class="text-center">Plots</th>
                    <th class="text-center">Orthos</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($projects as $project)
                    <tr>
                        <td class="fw-bold">{{ $project->project_code }}</td>
                        <td>
                            <a href="{{ route('projects.show', $project) }}" class="fw-semibold text-decoration-none">{{ $project->title }}</a>
                            <div><span class="badge bg-secondary">{{ \App\Models\SurveyProject::STATUSES[$project->status] ?? $project->status }}</span></div>
                        </td>
                        <td class="small">{{ $project->district }} / {{ $project->tehsil }} / <strong>{{ $project->mouza }}</strong></td>
                        <td>{{ $project->target_area_kanals ? number_format($project->target_area_kanals, 2).' K' : '—' }}</td>
                        <td class="small">
                            {{ $project->measurementStandard?->code }}<br>
                            <span class="text-muted">EPSG:{{ $project->metric_srid }}</span>
                        </td>
                        <td class="text-center">{{ $project->child_parcels_count }}</td>
                        <td class="text-center">{{ $project->orthomosaics_count }}</td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('gis.workstation', $project) }}" class="btn btn-gb"><i class="bi bi-map me-1"></i>GIS</a>
                                <a href="{{ route('projects.show', $project) }}" class="btn btn-outline-primary">Manage</a>
                                <a href="{{ route('reports.hub', $project) }}" class="btn btn-outline-dark">Reports</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">No survey projects found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
