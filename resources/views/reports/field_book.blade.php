<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Field Book — {{ $singleParcel ? $singleParcel->parcel_number : $project->project_code }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { background: #e9eeeb; color: #111; }
        .fb-sheet {
            max-width: 210mm;
            margin: 14px auto;
            background: #fff;
            border: 1.2pt solid #14452f;
            padding: 14mm 12mm;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            page-break-after: always;
        }
        .fb-sheet:last-child { page-break-after: auto; }
        @media print {
            body { background: #fff !important; }
            .fb-sheet { margin: 0; box-shadow: none; max-width: none; }
        }
    </style>
</head>
<body>
<div class="bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center no-print">
    <div>
        <a href="{{ route('reports.hub', $project) }}" class="btn btn-sm btn-outline-light me-2">Back to Reports</a>
        <span class="small fw-semibold">Field Book — {{ $singleParcel ? 'Parcel '.$singleParcel->parcel_number : $project->project_code.' ('.count($sheets).' Parcel Sheets)' }}</span>
    </div>
    <button onclick="window.print()" class="btn btn-sm btn-success fw-semibold"><i class="bi bi-printer me-1"></i>Print Field Book</button>
</div>

@forelse($sheets as $sheet)
    @php $p = $sheet['parcel']; @endphp
    <div class="fb-sheet">
        <div class="text-center border-bottom border-2 border-dark pb-2 mb-3">
            <div class="fw-bold small text-uppercase">{{ config('lrmis.government_name') }} — {{ config('lrmis.department_name') }}</div>
            <h5 class="fw-bold mb-1">CADASTRAL FIELD BOOK / KHASRA MEASUREMENT SHEET (DRAFT PILOT)</h5>
            <div class="small">
                District: <strong>{{ $project->district }}</strong> · Tehsil: <strong>{{ $project->tehsil }}</strong> · Mouza: <strong>{{ $project->mouza }}</strong> · Ref: <strong>{{ $project->project_code }}</strong>
            </div>
        </div>

        <table class="table table-bordered table-sm small mb-3">
            <tr>
                <th class="table-light" style="width: 20%;">Parcel Number</th>
                <td class="fw-bold fs-6">{{ $p->parcel_number }}</td>
                <th class="table-light" style="width: 20%;">Parcel Type</th>
                <td>{{ $p->isParent() ? 'Parent Common Land Boundary' : 'Child Parcel' }}</td>
            </tr>
            <tr>
                <th class="table-light">Classification</th>
                <td>{{ \App\Models\Parcel::CLASSIFICATIONS[$p->classification] ?? $p->classification }}</td>
                <th class="table-light">Survey Status &amp; Ver.</th>
                <td>{{ \App\Models\Parcel::SURVEY_STATUSES[$p->survey_status] ?? $p->survey_status }} (v{{ $p->current_version_number }})</td>
            </tr>
            <tr>
                <th class="table-light">Measurement Standard</th>
                <td>{{ $sheet['standard']->code }} v{{ $sheet['standard']->version }} (1 Karam = {{ $sheet['standard']->karam_feet }} ft)</td>
                <th class="table-light">Authoritative CRS</th>
                <td>EPSG:{{ $p->gis_srid_used }} (UTM Metric — Never EPSG:3857)</td>
            </tr>
        </table>

        <!-- Section 1: Authoritative GIS Area & Boundary Segments -->
        <h6 class="fw-bold border-bottom pb-1 mb-2">1. Authoritative GIS-Calculated Measurements</h6>
        <div class="row g-2 small mb-2">
            <div class="col-6"><strong>Traditional Area:</strong> <span class="fs-6 fw-bold">{{ $p->gis_traditional_label }}</span></div>
            <div class="col-6"><strong>Metric / Imperial:</strong> {{ number_format($p->gis_area_sqm, 4) }} m² | {{ number_format($p->gis_area_sqft, 2) }} sq ft | {{ number_format($p->gis_area_sq_karam, 2) }} sq Karam</div>
            <div class="col-12"><strong>Perimeter:</strong> {{ number_format($p->gis_perimeter_karam, 2) }} Karam ({{ number_format($p->gis_perimeter_m, 2) }} m / {{ number_format($p->gis_perimeter_ft, 2) }} ft)</div>
        </div>

        <table class="table table-bordered table-sm small mb-3">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Boundary Segment (Vertex Ref)</th>
                    <th>Method</th>
                    <th class="text-end">Length (Karam)</th>
                    <th class="text-end">Length (Metres)</th>
                    <th class="text-end">Length (Feet)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($sheet['gis_segments'] as $seg)
                    <tr>
                        <td>{{ $seg['index'] }}</td>
                        <td>{{ $seg['from_ref'] }} → {{ $seg['to_ref'] }}</td>
                        <td>Server-side GIS (UTM EPSG:{{ $p->gis_srid_used }})</td>
                        <td class="text-end fw-semibold">{{ number_format($seg['karam'], 2) }}</td>
                        <td class="text-end">{{ number_format($seg['meters'], 2) }}</td>
                        <td class="text-end">{{ number_format($seg['feet'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <!-- Section 2: Original Field Measurements (Strictly Separate, Never Invented) -->
        <h6 class="fw-bold border-bottom pb-1 mb-2">2. Original Field Measurements (Recorded Manually on Ground)</h6>
        @if($sheet['has_field_measurements'])
            <table class="table table-bordered table-sm small mb-3">
                <thead class="table-light">
                    <tr>
                        <th>Point Refs</th>
                        <th>Category &amp; Method</th>
                        <th>Raw Measurement</th>
                        <th>Converted / Computed Area</th>
                        <th>Date / Measurer / Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($sheet['field_measurements'] as $fm)
                        <tr>
                            <td>{{ $fm->from_point_ref ?: 'Not recorded' }} → {{ $fm->to_point_ref ?: 'Not recorded' }}</td>
                            <td>
                                {{ \App\Models\FieldMeasurement::CATEGORIES[$fm->measurement_category] ?? $fm->measurement_category }}<br>
                                <span class="text-muted">{{ \App\Models\FieldMeasurement::METHODS[$fm->measurement_method] ?? $fm->measurement_method }}</span>
                            </td>
                            <td>
                                @if($fm->measured_length !== null)
                                    {{ $fm->measured_length }} {{ $fm->input_unit }}
                                @elseif($fm->dim_a !== null)
                                    A={{ $fm->dim_a }}, B={{ $fm->dim_b }}@if($fm->dim_c), C={{ $fm->dim_c }}@endif ({{ $fm->input_unit }})
                                @else
                                    Not recorded
                                @endif
                            </td>
                            <td>
                                @if($fm->length_karam !== null)
                                    {{ number_format($fm->length_karam, 2) }} K ({{ number_format($fm->length_meters, 2) }} m)
                                @endif
                                @if($fm->computed_traditional_label)
                                    <strong>{{ $fm->computed_traditional_label }}</strong> ({{ number_format($fm->computed_area_sqm, 2) }} m²)
                                @endif
                            </td>
                            <td>
                                {{ optional($fm->measured_at)->format('Y-m-d') ?? 'Date not recorded' }} · {{ $fm->measured_by_name ?: 'Not recorded' }}<br>
                                <span class="text-muted">{{ $fm->remarks ?: '—' }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="border rounded p-2 mb-3 small text-muted bg-light">
                <strong>Original Field Measurements:</strong> Not recorded. (System policy: missing ground measurements are never invented or copied from GIS estimates.)
            </div>
        @endif

        <!-- Section 3: Sanctioned Area & Provisional Beneficiaries -->
        <h6 class="fw-bold border-bottom pb-1 mb-2">3. Sanctioned Measurement &amp; Provisional Beneficiary Summary</h6>
        <table class="table table-bordered table-sm small mb-3">
            <tr>
                <th class="table-light" style="width: 28%;">Sanctioned Pilot Area</th>
                <td>
                    @if($sheet['has_sanctioned_measurement'])
                        <strong>{{ $p->sanctioned_traditional_label }}</strong> ({{ number_format($p->sanctioned_area_sqm, 4) }} m²) — {{ $p->sanction_remarks ?: 'No remarks' }}
                    @else
                        Not recorded
                    @endif
                </td>
            </tr>
            <tr>
                <th class="table-light">Provisional Beneficiaries</th>
                <td>
                    @forelse($sheet['allocations'] as $alloc)
                        <div>{{ $alloc->beneficiary?->full_name }} S/O {{ $alloc->beneficiary?->father_or_husband_name }} — Share {{ $alloc->shareFractionLabel() }} ({{ number_format($alloc->share_percentage, 2) }}%) [PROVISIONAL — NON-LEGAL]</div>
                    @empty
                        Not assigned
                    @endforelse
                </td>
            </tr>
            <tr>
                <th class="table-light">Parcel Remarks</th>
                <td>{{ $p->remarks ?: 'Not recorded' }}</td>
            </tr>
        </table>

        <!-- Verification Sign-Off -->
        <div class="row small mt-4 pt-3">
            <div class="col-4 text-center">
                <div class="border-top border-dark pt-1">Patwari / Surveyor Signature</div>
            </div>
            <div class="col-4 text-center">
                <div class="border-top border-dark pt-1">Girdawar Verification</div>
            </div>
            <div class="col-4 text-center">
                <div class="border-top border-dark pt-1">Tehsildar / Pilot Officer</div>
            </div>
        </div>
        <div class="small text-muted text-center mt-3 border-top pt-1">{{ $disclaimer }}</div>
    </div>
@empty
    <div class="container py-5 text-center text-muted">No parcels exist in this project yet.</div>
@endforelse
</body>
</html>
