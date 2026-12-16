@extends('layouts.app')

@section('title', 'Beneficiaries — '.$project->project_code)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <div class="small text-muted"><a href="{{ route('projects.show', $project) }}" class="text-decoration-none">{{ $project->project_code }}</a> / Provisional Beneficiaries</div>
        <h3 class="mb-0 fw-bold">Proposed Beneficiary Management (Provisional Only)</h3>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('reports.beneficiary-register', $project) }}" target="_blank" class="btn btn-outline-dark"><i class="bi bi-printer me-1"></i>Beneficiary Allocation Register</a>
        <a href="{{ route('projects.show', $project) }}" class="btn btn-outline-secondary">Back to Project</a>
    </div>
</div>

<div class="alert alert-warning">
    <i class="bi bi-shield-exclamation me-1"></i>
    <strong>Important Legal Boundary:</strong> All beneficiary registrations and parcel allocations recorded in this pilot are strictly <strong>PROVISIONAL</strong>. They do <strong>not</strong> constitute legal ownership, mutation, or Record of Rights (Jamabandi).
</div>

<div class="row g-4">
    <!-- Register Proposed Beneficiary -->
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header bg-white fw-bold">Register Proposed Beneficiary</div>
            <div class="card-body">
                <form method="POST" action="{{ route('beneficiaries.store', $project) }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Full Name *</label>
                        <input type="text" name="full_name" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Father / Husband Name *</label>
                        <input type="text" name="father_or_husband_name" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small mb-0">CNIC</label>
                            <input type="text" name="cnic" class="form-control form-control-sm" placeholder="71201-xxxxxxx-x">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-0">Household No.</label>
                            <input type="text" name="household_number" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small mb-0">Phone</label>
                            <input type="text" name="phone" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-0">Village / Mohalla</label>
                            <input type="text" name="village_mohalla" class="form-control form-control-sm" value="{{ $project->mouza }}">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small mb-0">Remarks</label>
                        <textarea name="remarks" rows="2" class="form-control form-control-sm"></textarea>
                    </div>
                    <button type="submit" class="btn btn-gb w-100">Register Proposed Beneficiary</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Registered Beneficiaries & Parcel Allocations -->
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-header bg-white fw-bold">Registered Proposed Beneficiaries ({{ $beneficiaries->count() }})</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Name &amp; Father/Husband</th>
                            <th>CNIC / Household</th>
                            <th>Provisional Parcels &amp; Shares</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($beneficiaries as $ben)
                            <tr>
                                <td>
                                    <div class="fw-bold">{{ $ben->full_name }}</div>
                                    <div class="small text-muted">S/O / W/O {{ $ben->father_or_husband_name }}</div>
                                </td>
                                <td class="small">
                                    {{ $ben->cnic ?: '—' }}<br>
                                    <span class="text-muted">{{ $ben->household_number ?: '—' }} · {{ $ben->village_mohalla }}</span>
                                </td>
                                <td class="small">
                                    @forelse($ben->allocations as $alloc)
                                        <div>
                                            <a href="{{ route('parcels.show', $alloc->parcel) }}" class="fw-semibold text-decoration-none">{{ $alloc->parcel?->parcel_number }}</a>
                                            — Share <strong>{{ $alloc->shareFractionLabel() }}</strong> ({{ number_format($alloc->share_percentage, 1) }}%)
                                            <span class="badge bg-warning text-dark">Provisional</span>
                                        </div>
                                    @empty
                                        <span class="text-muted">Not yet assigned to a parcel</span>
                                    @endforelse
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('beneficiaries.destroy', $ben) }}" onsubmit="return confirm('Delete this proposed beneficiary?');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center py-3 text-muted">No proposed beneficiaries registered yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Quick Provisional Assignment Table -->
        <div class="card">
            <div class="card-header bg-white fw-bold">Assign Proposed Beneficiary to Child Parcel</div>
            <div class="card-body">
                @if($childParcels->isEmpty() || $beneficiaries->isEmpty())
                    <div class="text-muted small">Ensure at least one child parcel is digitized and one proposed beneficiary is registered.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Parcel</th>
                                    <th>GIS Area</th>
                                    <th>Current Provisional Allocations</th>
                                    <th>Add Provisional Share</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($childParcels as $parcel)
                                    <tr>
                                        <td class="fw-bold"><a href="{{ route('parcels.show', $parcel) }}">{{ $parcel->parcel_number }}</a></td>
                                        <td class="small">{{ $parcel->gis_traditional_label }}</td>
                                        <td class="small">
                                            @forelse($parcel->allocations as $alloc)
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span>{{ $alloc->beneficiary?->full_name }} (<strong>{{ $alloc->shareFractionLabel() }}</strong>)</span>
                                                    <form method="POST" action="{{ route('allocations.destroy', $alloc) }}" class="m-0">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="btn btn-link btn-sm text-danger p-0 ms-2">Remove</button>
                                                    </form>
                                                </div>
                                            @empty
                                                <span class="text-muted">Unassigned</span>
                                            @endforelse
                                        </td>
                                        <td>
                                            <form method="POST" action="{{ route('parcels.allocations.store', $parcel) }}" class="d-flex flex-wrap gap-1">
                                                @csrf
                                                <select name="beneficiary_id" class="form-select form-select-sm" style="width: 165px;" required>
                                                    <option value="">Beneficiary...</option>
                                                    @foreach($beneficiaries as $b)
                                                        <option value="{{ $b->id }}">{{ $b->full_name }}</option>
                                                    @endforeach
                                                </select>
                                                <input type="number" step="0.01" name="share_numerator" value="1" class="form-control form-control-sm" style="width: 55px;" title="Numerator" required>
                                                <span class="align-self-center">/</span>
                                                <input type="number" step="0.01" name="share_denominator" value="1" class="form-control form-control-sm" style="width: 55px;" title="Denominator" required>
                                                <input type="hidden" name="allocation_status" value="provisional">
                                                <button type="submit" class="btn btn-sm btn-gb">Assign</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
