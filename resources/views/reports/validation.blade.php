@extends('layouts.app')

@section('title', 'Overlap & Geometry Validation — '.$project->project_code)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="{{ route('reports.hub', $project) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Reports Hub</a>
    <button onclick="window.print()" class="btn btn-sm btn-gb"><i class="bi bi-printer me-1"></i>Print Validation Report</button>
</div>

<div class="card">
    <div class="card-body">
        <div class="text-center border-bottom pb-2 mb-3">
            <div class="fw-bold text-uppercase">{{ config('lrmis.government_name') }} — {{ config('lrmis.department_name') }}</div>
            <h4 class="fw-bold mb-1">OVERLAP &amp; GEOMETRY VALIDATION REPORT</h4>
            <div class="small">Project: <strong>{{ $project->project_code }}</strong> · Mouza {{ $project->mouza }}, District {{ $project->district }} · CRS: EPSG:{{ $project->metric_srid }}</div>
        </div>

        @if($reconciliation['is_clean'])
            <div class="alert alert-success">
                <i class="bi bi-check-circle-fill me-1"></i>
                <strong>All spatial integrity checks passed:</strong> No invalid geometries, no unintended child overlaps, and all child parcels lie within the parent common land boundary.
            </div>
        @else
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-octagon-fill me-1"></i>
                <strong>Spatial Integrity Issues Detected:</strong> Please resolve the overlaps, containment violations, or invalid polygons listed below in the GIS Workstation before finalizing pilot maps.
            </div>
        @endif

        <h6 class="fw-bold mt-3">1. Unintended Parcel Overlaps ({{ count($reconciliation['overlapping_pairs']) }})</h6>
        <table class="table table-bordered table-sm small mb-4">
            <thead class="table-light">
                <tr><th>Parcel A</th><th>Parcel B</th><th class="text-end">Overlap Area (m²)</th><th>Overlap Area (Traditional)</th></tr>
            </thead>
            <tbody>
                @forelse($reconciliation['overlapping_pairs'] as $ov)
                    <tr class="table-danger">
                        <td class="fw-bold">{{ $ov['parcel_a_number'] }}</td>
                        <td class="fw-bold">{{ $ov['parcel_b_number'] }}</td>
                        <td class="text-end">{{ number_format($ov['overlap_sqm'], 4) }}</td>
                        <td>{{ $ov['overlap_traditional'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-success">No parcel overlaps detected.</td></tr>
                @endforelse
            </tbody>
        </table>

        <h6 class="fw-bold">2. Parent Boundary Containment Violations ({{ count($reconciliation['outside_parent_parcels']) }})</h6>
        <table class="table table-bordered table-sm small mb-4">
            <thead class="table-light">
                <tr><th>Child Parcel</th><th>Containment Finding</th></tr>
            </thead>
            <tbody>
                @forelse($reconciliation['outside_parent_parcels'] as $out)
                    <tr class="table-warning">
                        <td class="fw-bold">{{ $out['parcel_number'] }}</td>
                        <td>{{ $out['outside_traditional'] }} @if($out['outside_sqm']) ({{ number_format($out['outside_sqm'], 2) }} m² outside parent) @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="text-center text-success">All child parcels are contained within the parent common land boundary.</td></tr>
                @endforelse
            </tbody>
        </table>

        <h6 class="fw-bold">3. Geometry Validity Errors ({{ count($reconciliation['invalid_parcels']) }})</h6>
        <table class="table table-bordered table-sm small mb-0">
            <thead class="table-light">
                <tr><th>Parcel</th><th>Validation Error</th></tr>
            </thead>
            <tbody>
                @forelse($reconciliation['invalid_parcels'] as $inv)
                    <tr class="table-danger">
                        <td class="fw-bold">{{ $inv['parcel_number'] }}</td>
                        <td>{{ $inv['error'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="text-center text-success">All parcel polygons pass geometry validity checks.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
