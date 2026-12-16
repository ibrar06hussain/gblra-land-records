@extends('layouts.app')

@section('title', 'Parcel '.$parcel->parcel_number)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <div class="small text-muted">
            <a href="{{ route('projects.show', $project) }}" class="text-decoration-none">{{ $project->project_code }}</a> / Parcel {{ $parcel->parcel_number }}
        </div>
        <h3 class="mb-0 fw-bold">
            Parcel {{ $parcel->parcel_number }}
            <span class="badge {{ $parcel->isParent() ? 'bg-danger' : 'bg-success' }} fs-6">{{ $parcel->isParent() ? 'Parent Common Land' : 'Child Parcel' }}</span>
            <span class="badge bg-secondary fs-6">v{{ $parcel->current_version_number }}</span>
        </h3>
        <div class="small text-muted">UUID: <code>{{ $parcel->id }}</code> · Mouza {{ $project->mouza }}, Tehsil {{ $project->tehsil }}, District {{ $project->district }}</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('gis.workstation', $project) }}" class="btn btn-gb"><i class="bi bi-map me-1"></i>Open in GIS</a>
        <a href="{{ route('reports.field-book.parcel', $parcel) }}" target="_blank" class="btn btn-outline-dark"><i class="bi bi-printer me-1"></i>Print Field Book Sheet</a>
    </div>
</div>

<!-- Three Separate Measurement Provenance Tiers -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card h-100 border-success">
            <div class="card-header bg-success text-white fw-bold small">
                1. Authoritative GIS-Calculated Measurement (EPSG:{{ $parcel->gis_srid_used }})
            </div>
            <div class="card-body">
                <div class="fs-4 fw-bold text-success">{{ $parcel->gis_traditional_label }}</div>
                <table class="table table-sm mb-0 small mt-2">
                    <tr><td>Square Metres</td><td class="text-end fw-semibold">{{ number_format($parcel->gis_area_sqm, 4) }} m²</td></tr>
                    <tr><td>Square Feet</td><td class="text-end fw-semibold">{{ number_format($parcel->gis_area_sqft, 4) }} sq ft</td></tr>
                    <tr><td>Square Karam (Sarsahi)</td><td class="text-end fw-semibold">{{ number_format($parcel->gis_area_sq_karam, 4) }}</td></tr>
                    <tr><td>Perimeter</td><td class="text-end fw-semibold">{{ number_format($parcel->gis_perimeter_m, 2) }} m ({{ number_format($parcel->gis_perimeter_karam, 2) }} K / {{ number_format($parcel->gis_perimeter_ft, 2) }} ft)</td></tr>
                    <tr><td>Standard</td><td class="text-end"><code>{{ $standard->code }} v{{ $standard->version }}</code></td></tr>
                </table>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card h-100 border-primary">
            <div class="card-header bg-primary text-white fw-bold small">
                2. Original Field Measurements (Preserved Separately)
            </div>
            <div class="card-body">
                @if($fieldMeasurements->isEmpty())
                    <div class="text-muted small">No manual field measurement entries recorded yet. Original field data is never fabricated.</div>
                @else
                    <div class="small mb-2"><strong>{{ $fieldMeasurements->count() }}</strong> original field entry(ies) preserved below.</div>
                    @php $areaEntries = $fieldMeasurements->whereNotNull('computed_area_sqm'); @endphp
                    @if($areaEntries->isNotEmpty())
                        <div class="small text-muted">Latest Field-Calculated Area:</div>
                        <div class="fs-5 fw-bold text-primary">{{ $areaEntries->last()->computed_traditional_label }}</div>
                        <div class="small text-muted">{{ number_format($areaEntries->last()->computed_area_sqm, 2) }} m² ({{ \App\Models\FieldMeasurement::METHODS[$areaEntries->last()->measurement_method] ?? $areaEntries->last()->measurement_method }})</div>
                    @endif
                @endif
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card h-100 border-dark">
            <div class="card-header bg-dark text-white fw-bold small">
                3. Sanctioned Pilot Measurement (Optional, Separate)
            </div>
            <div class="card-body">
                @if($parcel->sanctioned_area_sqm !== null)
                    <div class="fs-4 fw-bold">{{ $parcel->sanctioned_traditional_label }}</div>
                    <div class="small text-muted mb-2">{{ number_format($parcel->sanctioned_area_sqm, 4) }} m² · Recorded by {{ $parcel->sanctioner?->name ?? '—' }} on {{ $parcel->sanctioned_at?->format('Y-m-d') }}</div>
                @else
                    <div class="text-muted small mb-2">Not recorded yet (pilot sanctioned area is kept separate from GIS and raw field entries).</div>
                @endif

                <form method="POST" action="{{ route('parcels.update', $parcel) }}" class="border-top pt-2">
                    @csrf
                    @method('PUT')
                    <div class="input-group input-group-sm mb-1">
                        <input type="number" step="0.0001" name="sanctioned_area_sqm" value="{{ $parcel->sanctioned_area_sqm }}" class="form-control" placeholder="Sanctioned sq m">
                        <button type="submit" class="btn btn-dark">Save Sanctioned</button>
                    </div>
                    <input type="text" name="sanction_remarks" value="{{ $parcel->sanction_remarks }}" class="form-control form-control-sm" placeholder="Sanction verification remarks">
                </form>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: Original Field Measurements + GIS Segments -->
    <div class="col-lg-7">
        <!-- Record Manual Field Measurement -->
        <div class="card mb-4">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-rulers me-1"></i>Record Original Field Measurement (Tape / Zarib / Rectangular / Triangular)
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('parcels.field-measurements.store', $parcel) }}">
                    @csrf
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-0">Category *</label>
                            <select name="measurement_category" class="form-select form-select-sm" required>
                                @foreach($measurementCategories as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-0">Method *</label>
                            <select name="measurement_method" class="form-select form-select-sm" required>
                                @foreach($measurementMethods as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-0">Input Unit *</label>
                            <select name="input_unit" class="form-select form-select-sm" required>
                                @foreach($inputUnits as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-3">
                            <label class="form-label small mb-0">From Point</label>
                            <input type="text" name="from_point_ref" class="form-control form-control-sm" placeholder="P1 / BP-01">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-0">To Point</label>
                            <input type="text" name="to_point_ref" class="form-control form-control-sm" placeholder="P2 / BP-02">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small mb-0">Segment Length (for Boundary Segment / Diagonal)</label>
                            <input type="number" step="0.0001" name="measured_length" class="form-control form-control-sm" placeholder="e.g. 25.5">
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label small mb-0">Dim A (Length / Base / Side A)</label>
                            <input type="number" step="0.0001" name="dim_a" class="form-control form-control-sm" placeholder="Rect/Tri Dim A">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-0">Dim B (Width / Height / Side B)</label>
                            <input type="number" step="0.0001" name="dim_b" class="form-control form-control-sm" placeholder="Rect/Tri Dim B">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-0">Dim C (Side C for Heron Triangle)</label>
                            <input type="number" step="0.0001" name="dim_c" class="form-control form-control-sm" placeholder="Optional Side C">
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label small mb-0">Measured Date</label>
                            <input type="date" name="measured_at" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-0">Measured By</label>
                            <input type="text" name="measured_by_name" class="form-control form-control-sm" value="{{ auth()->user()->name }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-0">Remarks</label>
                            <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Field notes">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-plus-circle me-1"></i>Save Original Field Measurement</button>
                </form>

                @if($fieldMeasurements->isNotEmpty())
                <div class="table-responsive mt-3">
                    <table class="table table-sm table-bordered small mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Ref</th>
                                <th>Category / Method</th>
                                <th>Raw Entry</th>
                                <th>Converted / Area</th>
                                <th>Date &amp; Measurer</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($fieldMeasurements as $fm)
                                <tr>
                                    <td>{{ $fm->from_point_ref ?: '—' }} → {{ $fm->to_point_ref ?: '—' }}</td>
                                    <td>
                                        <strong>{{ $measurementCategories[$fm->measurement_category] ?? $fm->measurement_category }}</strong><br>
                                        <span class="text-muted">{{ $measurementMethods[$fm->measurement_method] ?? $fm->measurement_method }}</span>
                                    </td>
                                    <td>
                                        @if($fm->measured_length !== null)
                                            {{ $fm->measured_length }} {{ $fm->input_unit }}
                                        @elseif($fm->dim_a !== null)
                                            A={{ $fm->dim_a }}, B={{ $fm->dim_b }}@if($fm->dim_c), C={{ $fm->dim_c }}@endif ({{ $fm->input_unit }})
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if($fm->length_meters !== null)
                                            {{ number_format($fm->length_karam, 2) }} K / {{ number_format($fm->length_meters, 2) }} m / {{ number_format($fm->length_feet, 2) }} ft
                                        @endif
                                        @if($fm->computed_area_sqm !== null)
                                            <strong>{{ $fm->computed_traditional_label }}</strong> ({{ number_format($fm->computed_area_sqm, 2) }} m²)
                                        @endif
                                    </td>
                                    <td>
                                        {{ optional($fm->measured_at)->format('Y-m-d') ?? '—' }}<br>
                                        <span class="text-muted">{{ $fm->measured_by_name }}</span>
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('field-measurements.destroy', $fm) }}" onsubmit="return confirm('Delete this field entry?');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger py-0 px-1"><i class="bi bi-trash"></i></button>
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

        <!-- GIS Boundary Segments -->
        <div class="card mb-4">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-vector-pen me-1"></i>GIS Boundary Segments (Computed in EPSG:{{ $parcel->gis_srid_used }})
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Segment</th>
                            <th class="text-end">Karam</th>
                            <th class="text-end">Metres</th>
                            <th class="text-end">Feet</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($gisSegments as $seg)
                            <tr>
                                <td>{{ $seg['index'] }}</td>
                                <td>{{ $seg['from_ref'] }} → {{ $seg['to_ref'] }}</td>
                                <td class="text-end fw-semibold">{{ number_format($seg['karam'], 2) }}</td>
                                <td class="text-end">{{ number_format($seg['meters'], 2) }}</td>
                                <td class="text-end">{{ number_format($seg['feet'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Right Column: Provisional Beneficiaries & Geometry Version History -->
    <div class="col-lg-5">
        @if(!$parcel->isParent())
        <div class="card mb-4">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-people me-1"></i>Provisional Beneficiary Allocations (Non-Legal)
            </div>
            <div class="card-body">
                <div class="alert alert-warning py-1 px-2 small mb-2">
                    Provisional beneficiary entries are for pilot planning only and do <strong>not</strong> establish legal ownership.
                </div>
                @if($allocations->isNotEmpty())
                    <ul class="list-group mb-3">
                        @foreach($allocations as $alloc)
                            <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                                <div>
                                    <div class="fw-bold small">{{ $alloc->beneficiary?->full_name }}</div>
                                    <div class="text-muted" style="font-size: 0.76rem;">
                                        S/O / W/O {{ $alloc->beneficiary?->father_or_husband_name }} · Share: <strong>{{ $alloc->shareFractionLabel() }} ({{ number_format($alloc->share_percentage, 2) }}%)</strong>
                                    </div>
                                    <span class="badge bg-warning text-dark">Provisional (Non-Legal)</span>
                                </div>
                                <form method="POST" action="{{ route('allocations.destroy', $alloc) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg"></i></button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="small text-muted">No proposed beneficiary assigned to this plot yet.</p>
                @endif

                <form method="POST" action="{{ route('parcels.allocations.store', $parcel) }}" class="border-top pt-2">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Select Proposed Beneficiary</label>
                        <select name="beneficiary_id" class="form-select form-select-sm" required>
                            <option value="">Choose beneficiary...</option>
                            @foreach($projectBeneficiaries as $ben)
                                <option value="{{ $ben->id }}">{{ $ben->full_name }} ({{ $ben->father_or_husband_name }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <label class="form-label small mb-0">Share Num.</label>
                            <input type="number" step="0.01" name="share_numerator" value="1" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-0">Share Den.</label>
                            <input type="number" step="0.01" name="share_denominator" value="1" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-0">Status</label>
                            <select name="allocation_status" class="form-select form-select-sm">
                                @foreach(\App\Models\ParcelBeneficiary::ALLOCATION_STATUSES as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-gb w-100">Assign Provisional Share</button>
                </form>
            </div>
        </div>
        @endif

        <!-- Geometry Version History -->
        <div class="card">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-clock-history me-1"></i>Geometry Change History ({{ $versions->count() }} version(s))
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Ver.</th>
                            <th>Area (K-M-S)</th>
                            <th>Sq m</th>
                            <th>Reason &amp; User</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($versions as $ver)
                            <tr>
                                <td><span class="badge bg-secondary">v{{ $ver->version_number }}</span></td>
                                <td class="fw-semibold">{{ $ver->gis_traditional_label }}</td>
                                <td>{{ number_format($ver->gis_area_sqm, 2) }}</td>
                                <td>
                                    <div>{{ $ver->change_reason ?: '—' }}</div>
                                    <div class="text-muted" style="font-size: 0.72rem;">
                                        {{ $ver->changer?->name ?? 'System' }} · {{ $ver->created_at?->format('Y-m-d H:i') }}
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
