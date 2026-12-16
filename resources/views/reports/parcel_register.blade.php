@extends('layouts.app')

@section('title', 'Parcel Register — '.$project->project_code)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="{{ route('reports.hub', $project) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Reports Hub</a>
    <button onclick="window.print()" class="btn btn-sm btn-gb"><i class="bi bi-printer me-1"></i>Print Parcel Register</button>
</div>

<div class="card">
    <div class="card-body">
        <div class="text-center border-bottom pb-2 mb-3">
            <div class="fw-bold text-uppercase">{{ config('lrmis.government_name') }} — {{ config('lrmis.department_name') }}</div>
            <h4 class="fw-bold mb-1">DRAFT CADASTRAL PARCEL REGISTER (PILOT EDITION)</h4>
            <div class="small">
                Project: <strong>{{ $project->project_code }}</strong> · District: <strong>{{ $project->district }}</strong> · Tehsil: <strong>{{ $project->tehsil }}</strong> · Mouza: <strong>{{ $project->mouza }}</strong>
                · CRS: EPSG:{{ $project->metric_srid }} · Standard: {{ $project->measurementStandard?->code }}
            </div>
        </div>

        <table class="table table-bordered table-sm small align-middle">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Parcel No.</th>
                    <th>Type</th>
                    <th>Classification</th>
                    <th>Status</th>
                    <th>Ver.</th>
                    <th class="text-end">GIS Area (m²)</th>
                    <th class="text-end">GIS Area (sq ft)</th>
                    <th class="text-end">Sq. Karam</th>
                    <th>Traditional (K-M-S)</th>
                    <th class="text-end">Perimeter (K / m)</th>
                    <th>Sanctioned Area</th>
                </tr>
            </thead>
            <tbody>
                @foreach($parcels as $idx => $p)
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td class="fw-bold">{{ $p->parcel_number }}</td>
                        <td>{{ $p->isParent() ? 'Parent Boundary' : 'Child Plot' }}</td>
                        <td>{{ \App\Models\Parcel::CLASSIFICATIONS[$p->classification] ?? $p->classification }}</td>
                        <td>{{ \App\Models\Parcel::SURVEY_STATUSES[$p->survey_status] ?? $p->survey_status }}</td>
                        <td>v{{ $p->current_version_number }}</td>
                        <td class="text-end">{{ number_format($p->gis_area_sqm, 2) }}</td>
                        <td class="text-end">{{ number_format($p->gis_area_sqft, 2) }}</td>
                        <td class="text-end">{{ number_format($p->gis_area_sq_karam, 2) }}</td>
                        <td class="fw-bold">{{ $p->gis_traditional_label }}</td>
                        <td class="text-end">{{ number_format($p->gis_perimeter_karam, 2) }}K / {{ number_format($p->gis_perimeter_m, 2) }}m</td>
                        <td>{{ $p->sanctioned_traditional_label ?? 'Not recorded' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="alert alert-warning py-2 small mb-0 mt-3">
            <strong>Notice:</strong> {{ config('lrmis.pilot_disclaimer') }}
        </div>
    </div>
</div>
@endsection
