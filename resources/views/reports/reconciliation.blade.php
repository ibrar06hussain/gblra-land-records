@extends('layouts.app')

@section('title', 'Area Reconciliation — '.$project->project_code)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="{{ route('reports.hub', $project) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Reports Hub</a>
    <button onclick="window.print()" class="btn btn-sm btn-gb"><i class="bi bi-printer me-1"></i>Print Reconciliation Report</button>
</div>

<div class="card">
    <div class="card-body">
        <div class="text-center border-bottom pb-2 mb-3">
            <div class="fw-bold text-uppercase">{{ config('lrmis.government_name') }} — {{ config('lrmis.department_name') }}</div>
            <h4 class="fw-bold mb-1">PARENT &amp; CHILD PARCEL AREA RECONCILIATION REPORT</h4>
            <div class="small">
                Project: <strong>{{ $project->project_code }}</strong> · Mouza {{ $project->mouza }}, Tehsil {{ $project->tehsil }}, District {{ $project->district }}
                · Authoritative CRS: EPSG:{{ $project->metric_srid }}
            </div>
        </div>

        <table class="table table-bordered small mb-4">
            <thead class="table-light">
                <tr>
                    <th>Reconciliation Component</th>
                    <th class="text-end">Sq. Metres</th>
                    <th class="text-end">Sq. Feet</th>
                    <th class="text-end">Sq. Karam</th>
                    <th>Traditional (K-M-S)</th>
                    <th class="text-end">% of Parent</th>
                </tr>
            </thead>
            <tbody>
                <tr class="table-danger">
                    <td class="fw-bold">Parent Common Land Boundary ({{ $reconciliation['parent_parcel']?->parcel_number ?? 'Not Digitized' }})</td>
                    <td class="text-end fw-bold">{{ number_format($reconciliation['parent_area']['sq_meters'], 2) }}</td>
                    <td class="text-end">{{ number_format($reconciliation['parent_area']['sq_feet'], 2) }}</td>
                    <td class="text-end">{{ number_format($reconciliation['parent_area']['sq_karam'], 2) }}</td>
                    <td class="fw-bold">{{ $reconciliation['parent_area']['traditional_label'] }}</td>
                    <td class="text-end">100.00%</td>
                </tr>
                <tr>
                    <td>Gross Sum of Child Parcels ({{ $reconciliation['child_count'] }} plots)</td>
                    <td class="text-end">{{ number_format($reconciliation['children_gross_area']['sq_meters'], 2) }}</td>
                    <td class="text-end">{{ number_format($reconciliation['children_gross_area']['sq_feet'], 2) }}</td>
                    <td class="text-end">{{ number_format($reconciliation['children_gross_area']['sq_karam'], 2) }}</td>
                    <td>{{ $reconciliation['children_gross_area']['traditional_label'] }}</td>
                    <td class="text-end">—</td>
                </tr>
                <tr class="{{ $reconciliation['overlap_area']['sq_meters'] > 0 ? 'table-warning' : '' }}">
                    <td>Less: Detected Child Overlap Area ({{ count($reconciliation['overlapping_pairs']) }} pair(s))</td>
                    <td class="text-end">{{ number_format($reconciliation['overlap_area']['sq_meters'], 2) }}</td>
                    <td class="text-end">{{ number_format($reconciliation['overlap_area']['sq_feet'], 2) }}</td>
                    <td class="text-end">{{ number_format($reconciliation['overlap_area']['sq_karam'], 2) }}</td>
                    <td>{{ $reconciliation['overlap_area']['traditional_label'] }}</td>
                    <td class="text-end">—</td>
                </tr>
                <tr class="table-success">
                    <td class="fw-bold">Net Allocated Child Area Within Parent</td>
                    <td class="text-end fw-bold">{{ number_format($reconciliation['net_allocated_area']['sq_meters'], 2) }}</td>
                    <td class="text-end">{{ number_format($reconciliation['net_allocated_area']['sq_feet'], 2) }}</td>
                    <td class="text-end">{{ number_format($reconciliation['net_allocated_area']['sq_karam'], 2) }}</td>
                    <td class="fw-bold">{{ $reconciliation['net_allocated_area']['traditional_label'] }}</td>
                    <td class="text-end fw-bold">{{ number_format($reconciliation['allocated_percentage'], 2) }}%</td>
                </tr>
                <tr class="table-primary">
                    <td class="fw-bold">Remaining Unallocated / Gap Common Land</td>
                    <td class="text-end fw-bold">{{ number_format($reconciliation['unallocated_area']['sq_meters'], 2) }}</td>
                    <td class="text-end">{{ number_format($reconciliation['unallocated_area']['sq_feet'], 2) }}</td>
                    <td class="text-end">{{ number_format($reconciliation['unallocated_area']['sq_karam'], 2) }}</td>
                    <td class="fw-bold">{{ $reconciliation['unallocated_area']['traditional_label'] }}</td>
                    <td class="text-end fw-bold">{{ number_format($reconciliation['unallocated_percentage'], 2) }}%</td>
                </tr>
            </tbody>
        </table>

        <h6 class="fw-bold">Child Parcel Breakdown</h6>
        <table class="table table-bordered table-sm small">
            <thead class="table-light">
                <tr>
                    <th>Parcel No.</th>
                    <th>Classification</th>
                    <th class="text-end">Sq. Metres</th>
                    <th>Traditional Area</th>
                    <th>Within Parent</th>
                    <th>Overlap</th>
                </tr>
            </thead>
            <tbody>
                @foreach($childParcels as $cp)
                    <tr>
                        <td class="fw-bold">{{ $cp->parcel_number }}</td>
                        <td>{{ \App\Models\Parcel::CLASSIFICATIONS[$cp->classification] ?? $cp->classification }}</td>
                        <td class="text-end">{{ number_format($cp->gis_area_sqm, 2) }}</td>
                        <td class="fw-semibold">{{ $cp->gis_traditional_label }}</td>
                        <td>{{ $cp->is_within_parent === false ? 'NO (Outside)' : 'Yes' }}</td>
                        <td>{{ $cp->has_overlap ? 'YES (Disputed)' : 'None' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
