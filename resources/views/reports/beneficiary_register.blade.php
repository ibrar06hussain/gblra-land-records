@extends('layouts.app')

@section('title', 'Beneficiary Allocation Register — '.$project->project_code)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="{{ route('reports.hub', $project) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Reports Hub</a>
    <button onclick="window.print()" class="btn btn-sm btn-gb"><i class="bi bi-printer me-1"></i>Print Beneficiary Register</button>
</div>

<div class="card">
    <div class="card-body">
        <div class="text-center border-bottom pb-2 mb-3">
            <div class="fw-bold text-uppercase">{{ config('lrmis.government_name') }} — {{ config('lrmis.department_name') }}</div>
            <h4 class="fw-bold mb-1">PROVISIONAL BENEFICIARY ALLOCATION REGISTER (NON-LEGAL PILOT DRAFT)</h4>
            <div class="small">
                Project: <strong>{{ $project->project_code }}</strong> · District: <strong>{{ $project->district }}</strong> · Tehsil: <strong>{{ $project->tehsil }}</strong> · Mouza: <strong>{{ $project->mouza }}</strong>
            </div>
        </div>

        <table class="table table-bordered table-sm small align-middle">
            <thead class="table-light">
                <tr>
                    <th>Parcel No.</th>
                    <th>GIS Area (K-M-S)</th>
                    <th>Proposed Beneficiary</th>
                    <th>Father / Husband Name</th>
                    <th>CNIC / Household</th>
                    <th>Provisional Share</th>
                    <th>Allocation Status</th>
                    <th>Legal Ownership?</th>
                </tr>
            </thead>
            <tbody>
                @php $rowCount = 0; @endphp
                @foreach($parcels as $parcel)
                    @foreach($parcel->allocations as $alloc)
                        @php $rowCount++; @endphp
                        <tr>
                            <td class="fw-bold">{{ $parcel->parcel_number }}</td>
                            <td>{{ $parcel->gis_traditional_label }}</td>
                            <td class="fw-semibold">{{ $alloc->beneficiary?->full_name }}</td>
                            <td>{{ $alloc->beneficiary?->father_or_husband_name }}</td>
                            <td>{{ $alloc->beneficiary?->cnic ?: '—' }} / {{ $alloc->beneficiary?->household_number ?: '—' }}</td>
                            <td><strong>{{ $alloc->shareFractionLabel() }}</strong> ({{ number_format($alloc->share_percentage, 2) }}%)</td>
                            <td>{{ \App\Models\ParcelBeneficiary::ALLOCATION_STATUSES[$alloc->allocation_status] ?? $alloc->allocation_status }}</td>
                            <td><span class="badge bg-warning text-dark">NO — Provisional Only</span></td>
                        </tr>
                    @endforeach
                @endforeach
                @if($rowCount === 0)
                    <tr><td colspan="8" class="text-center py-3 text-muted">No provisional beneficiary allocations recorded yet.</td></tr>
                @endif
            </tbody>
        </table>

        <div class="alert alert-warning py-2 small mb-0 mt-3">
            <strong>Mandatory Pilot Legal Disclaimer:</strong> Provisional beneficiary allocation does NOT establish legal title, ownership, mutation, or Record of Rights.
        </div>
    </div>
</div>
@endsection
