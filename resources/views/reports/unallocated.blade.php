@extends('layouts.app')

@section('title', 'Unallocated Land Report — '.$project->project_code)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="{{ route('reports.hub', $project) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Reports Hub</a>
    <button onclick="window.print()" class="btn btn-sm btn-gb"><i class="bi bi-printer me-1"></i>Print Report</button>
</div>

<div class="card">
    <div class="card-body">
        <div class="text-center border-bottom pb-2 mb-3">
            <div class="fw-bold text-uppercase">{{ config('lrmis.government_name') }} — {{ config('lrmis.department_name') }}</div>
            <h4 class="fw-bold mb-1">UNALLOCATED &amp; UNASSIGNED LAND REPORT (DRAFT)</h4>
            <div class="small">Project: <strong>{{ $project->project_code }}</strong> · Mouza {{ $project->mouza }}, District {{ $project->district }}</div>
        </div>

        <div class="alert alert-primary">
            <strong>Undivided / Gap Common Land Remaining Inside Parent Boundary:</strong>
            {{ $reconciliation['unallocated_area']['traditional_label'] }}
            ({{ number_format($reconciliation['unallocated_area']['sq_meters'], 2) }} m² / {{ number_format($reconciliation['unallocated_area']['sq_feet'], 2) }} sq ft — {{ $reconciliation['unallocated_percentage'] }}% of parent boundary).
        </div>

        <h6 class="fw-bold mt-3">Digitized Child Parcels Without Any Provisional Beneficiary ({{ $unassignedParcels->count() }})</h6>
        <table class="table table-bordered table-sm small">
            <thead class="table-light">
                <tr>
                    <th>Parcel No.</th>
                    <th>Classification</th>
                    <th>Survey Status</th>
                    <th class="text-end">Sq. Metres</th>
                    <th>Traditional Area (K-M-S)</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                @forelse($unassignedParcels as $up)
                    <tr>
                        <td class="fw-bold">{{ $up->parcel_number }}</td>
                        <td>{{ \App\Models\Parcel::CLASSIFICATIONS[$up->classification] ?? $up->classification }}</td>
                        <td>{{ \App\Models\Parcel::SURVEY_STATUSES[$up->survey_status] ?? $up->survey_status }}</td>
                        <td class="text-end">{{ number_format($up->gis_area_sqm, 2) }}</td>
                        <td class="fw-semibold">{{ $up->gis_traditional_label }}</td>
                        <td>{{ $up->remarks ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-3 text-muted">All digitized child parcels have provisional beneficiary assignments.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
