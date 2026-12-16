@extends('layouts.app')

@section('title', 'Reports — '.$project->project_code)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <div class="small text-muted"><a href="{{ route('projects.show', $project) }}" class="text-decoration-none">{{ $project->project_code }}</a> / Reports &amp; Deliverables</div>
        <h3 class="mb-0 fw-bold">Cadastral Reports, Musavi, Field Book &amp; Exports</h3>
    </div>
    <a href="{{ route('projects.show', $project) }}" class="btn btn-outline-secondary">Back to Project</a>
</div>

<div class="row g-3">
    <!-- Digital Musavi Generator Card -->
    <div class="col-md-6">
        <div class="card h-100 border-success">
            <div class="card-header bg-success text-white fw-bold">
                <i class="bi bi-file-earmark-ruled me-1"></i>Printable Draft Digital Musavi (A4 / A3 Scale-Verified)
            </div>
            <div class="card-body">
                <p class="small text-muted">Generates a true-to-scale vector cadastral map in UTM EPSG:{{ $project->metric_srid }} with parcel numbers, boundary lengths, traditional K-M-S areas, north arrow, graphical scale bar, legend, surveyor verification fields, and Draft watermark.</p>
                <form method="GET" action="{{ route('reports.musavi', $project) }}" target="_blank" class="row g-2">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold mb-0">Paper Size</label>
                        <select name="paper" class="form-select form-select-sm">
                            @foreach($paperSpecs as $k => $spec)
                                <option value="{{ $k }}">{{ $spec['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-0">Map Scale</label>
                        <select name="scale" class="form-select form-select-sm">
                            <option value="">Auto Best Fit</option>
                            @foreach($standardScales as $s)
                                <option value="{{ $s }}">1 : {{ number_format($s) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold mb-0">Edge Unit</label>
                        <select name="unit" class="form-select form-select-sm">
                            <option value="karam">Karam</option>
                            <option value="meters">Metres</option>
                            <option value="feet">Feet</option>
                        </select>
                    </div>
                    <div class="col-12 mt-2">
                        <button type="submit" class="btn btn-gb w-100"><i class="bi bi-printer me-1"></i>Generate Printable Draft Musavi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Field Book Generator Card -->
    <div class="col-md-6">
        <div class="card h-100 border-primary">
            <div class="card-header bg-primary text-white fw-bold">
                <i class="bi bi-journal-bookmark me-1"></i>Printable Traditional Field Book
            </div>
            <div class="card-body d-flex flex-column justify-content-between">
                <p class="small text-muted">Generates parcel-wise Field Book measurement sheets containing boundary point references, GIS &amp; manual segment lengths, measurement methods, traditional revenue units (Kanal-Marla-Sarsahi), and verification remarks without fabricating missing entries.</p>
                <a href="{{ route('reports.field-book.project', $project) }}" target="_blank" class="btn btn-primary w-100">
                    <i class="bi bi-printer me-1"></i>Open Complete Project Field Book
                </a>
            </div>
        </div>
    </div>

    <!-- Register & Analytical Reports -->
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="fw-bold"><i class="bi bi-table me-1"></i>Parcel Register</h6>
                <p class="small text-muted">Complete list of parent and child parcels with traditional areas, metric areas, status, and geometry versions.</p>
                <a href="{{ route('reports.parcel-register', $project) }}" target="_blank" class="btn btn-sm btn-outline-dark">Open Printable Register</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="fw-bold"><i class="bi bi-people me-1"></i>Beneficiary Allocation Register</h6>
                <p class="small text-muted">Provisional beneficiary names, father/husband names, CNIC, and proposed entitlement shares (non-legal).</p>
                <a href="{{ route('reports.beneficiary-register', $project) }}" target="_blank" class="btn btn-sm btn-outline-dark">Open Printable Register</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="fw-bold"><i class="bi bi-calculator me-1"></i>Parent &amp; Child Area Reconciliation</h6>
                <p class="small text-muted">Reconciles parent common land against child plots, overlap deductions, and remaining balance.</p>
                <a href="{{ route('reports.reconciliation', $project) }}" target="_blank" class="btn btn-sm btn-outline-dark">Open Reconciliation Report</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="fw-bold"><i class="bi bi-bounding-box-circles me-1"></i>Unallocated Land Report</h6>
                <p class="small text-muted">Identifies unallocated common land area and digitized child plots not yet assigned a provisional beneficiary.</p>
                <a href="{{ route('reports.unallocated', $project) }}" target="_blank" class="btn btn-sm btn-outline-dark">Open Unallocated Report</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="fw-bold"><i class="bi bi-shield-check me-1"></i>Overlap &amp; Geometry Validation Report</h6>
                <p class="small text-muted">Reports geometry validity, unintended parcel overlaps, and parent boundary containment checks.</p>
                <a href="{{ route('reports.validation', $project) }}" target="_blank" class="btn btn-sm btn-outline-dark">Open Validation Report</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <h6 class="fw-bold"><i class="bi bi-download me-1"></i>GIS Data Exports</h6>
                <p class="small text-muted">Download authoritative WGS84 GeoJSON or Google Earth KML 2.2 with all parcel attributes and provenance.</p>
                <div class="d-flex gap-2">
                    <a href="{{ route('reports.export.geojson', $project) }}" class="btn btn-sm btn-gb">GeoJSON</a>
                    <a href="{{ route('reports.export.kml', $project) }}" class="btn btn-sm btn-outline-primary">KML</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
