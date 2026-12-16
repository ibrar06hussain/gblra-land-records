@extends('layouts.app')

@section('title', $project->project_code)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <div class="small text-muted">
            <a href="{{ route('projects.index') }}" class="text-decoration-none">Survey Projects</a> / {{ $project->project_code }}
        </div>
        <h3 class="mb-0 fw-bold">{{ $project->title }}</h3>
        <div class="text-muted small">
            District <strong>{{ $project->district }}</strong> · Tehsil <strong>{{ $project->tehsil }}</strong> · Mouza <strong>{{ $project->mouza }}</strong>
            @if($project->patwar_circle) · Patwar Circle: {{ $project->patwar_circle }} @endif
            · CRS: <code>EPSG:{{ $project->metric_srid }}</code>
            · Standard: <code>{{ $project->measurementStandard?->code }}</code>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('gis.workstation', $project) }}" class="btn btn-gb btn-lg">
            <i class="bi bi-map-fill me-1"></i>Open Full-Screen GIS Map
        </a>
        <a href="{{ route('beneficiaries.index', $project) }}" class="btn btn-outline-primary">
            <i class="bi bi-people me-1"></i>Beneficiaries ({{ $project->beneficiaries->count() }})
        </a>
        <a href="{{ route('reports.hub', $project) }}" class="btn btn-outline-dark">
            <i class="bi bi-printer me-1"></i>Reports &amp; Musavi
        </a>
        <a href="{{ route('projects.edit', $project) }}" class="btn btn-outline-secondary">
            <i class="bi bi-pencil"></i> Edit
        </a>
    </div>
</div>

<!-- Area Reconciliation Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card stat-card h-100">
            <div class="card-body py-2">
                <div class="small text-muted">Parent Common Land</div>
                <div class="fs-5 fw-bold text-danger">{{ $reconciliation['parent_area']['traditional_label'] }}</div>
                <div class="small text-muted">{{ number_format($reconciliation['parent_area']['sq_meters'], 2) }} m²</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card stat-card h-100">
            <div class="card-body py-2">
                <div class="small text-muted">Allocated Child Plots ({{ $reconciliation['child_count'] }})</div>
                <div class="fs-5 fw-bold text-success">{{ $reconciliation['net_allocated_area']['traditional_label'] }}</div>
                <div class="small text-muted">{{ number_format($reconciliation['net_allocated_area']['sq_meters'], 2) }} m² ({{ $reconciliation['allocated_percentage'] }}%)</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card stat-card h-100" style="border-left-color: #0d6efd;">
            <div class="card-body py-2">
                <div class="small text-muted">Unallocated / Gap Common Land</div>
                <div class="fs-5 fw-bold text-primary">{{ $reconciliation['unallocated_area']['traditional_label'] }}</div>
                <div class="small text-muted">{{ number_format($reconciliation['unallocated_area']['sq_meters'], 2) }} m² ({{ $reconciliation['unallocated_percentage'] }}%)</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card stat-card h-100" style="border-left-color: {{ $reconciliation['is_clean'] ? '#198754' : '#dc3545' }};">
            <div class="card-body py-2">
                <div class="small text-muted">Geometry &amp; Overlap Check</div>
                @if($reconciliation['is_clean'])
                    <div class="fs-5 fw-bold text-success"><i class="bi bi-check-circle me-1"></i>Clean</div>
                    <div class="small text-muted">0 overlaps, 0 outside parent</div>
                @else
                    <div class="fs-5 fw-bold text-danger"><i class="bi bi-exclamation-octagon me-1"></i>Issues Found</div>
                    <div class="small text-danger">
                        {{ count($reconciliation['overlapping_pairs']) }} overlap(s),
                        {{ count($reconciliation['outside_parent_parcels']) }} outside,
                        {{ count($reconciliation['invalid_parcels']) }} invalid
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Quick Print / Export Strip -->
<div class="card mb-4">
    <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="small fw-semibold text-muted">Quick Deliverables &amp; Exports:</div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('reports.musavi', ['project' => $project, 'paper' => 'A4_landscape']) }}" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-ruled me-1"></i>Draft Musavi (A4)</a>
            <a href="{{ route('reports.musavi', ['project' => $project, 'paper' => 'A3_landscape']) }}" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-ruled me-1"></i>Draft Musavi (A3)</a>
            <a href="{{ route('reports.field-book.project', $project) }}" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-journal-bookmark me-1"></i>Project Field Book</a>
            <a href="{{ route('reports.export.geojson', $project) }}" class="btn btn-sm btn-outline-dark"><i class="bi bi-download me-1"></i>Export GeoJSON</a>
            <a href="{{ route('reports.export.kml', $project) }}" class="btn btn-sm btn-outline-dark"><i class="bi bi-download me-1"></i>Export KML</a>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Parcels Table -->
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span><i class="bi bi-grid-3x3-gap me-1"></i>Cadastral Parcels ({{ $project->parcels->count() }})</span>
                <a href="{{ route('gis.workstation', $project) }}" class="btn btn-sm btn-gb"><i class="bi bi-plus-lg me-1"></i>Digitize in GIS</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Parcel No.</th>
                            <th>Type &amp; Class</th>
                            <th>GIS Area (K-M-S)</th>
                            <th>Sq. Metres</th>
                            <th>Checks</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($project->parcels as $parcel)
                            <tr>
                                <td class="fw-bold">
                                    <a href="{{ route('parcels.show', $parcel) }}" class="text-decoration-none">{{ $parcel->parcel_number }}</a>
                                    <span class="badge bg-light text-dark border">v{{ $parcel->current_version_number }}</span>
                                </td>
                                <td class="small">
                                    @if($parcel->isParent())
                                        <span class="badge bg-danger">Parent Common Land</span>
                                    @else
                                        <span class="badge bg-secondary">{{ \App\Models\Parcel::CLASSIFICATIONS[$parcel->classification] ?? $parcel->classification }}</span>
                                    @endif
                                </td>
                                <td class="fw-semibold text-success small">{{ $parcel->gis_traditional_label }}</td>
                                <td class="small">{{ number_format($parcel->gis_area_sqm, 2) }}</td>
                                <td class="small">
                                    @if(!$parcel->is_geometry_valid)
                                        <span class="badge bg-dark">Invalid</span>
                                    @endif
                                    @if($parcel->has_overlap)
                                        <span class="badge bg-danger">Overlap</span>
                                    @endif
                                    @if($parcel->is_within_parent === false)
                                        <span class="badge bg-warning text-dark">Outside</span>
                                    @endif
                                    @if($parcel->is_geometry_valid && !$parcel->has_overlap && $parcel->is_within_parent !== false)
                                        <span class="badge bg-success">OK</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('parcels.show', $parcel) }}" class="btn btn-sm btn-outline-primary">Open</a>
                                    <a href="{{ route('reports.field-book.parcel', $parcel) }}" target="_blank" class="btn btn-sm btn-outline-dark" title="Field Book"><i class="bi bi-journal-text"></i></a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    No parcels digitized yet. Open the GIS Map to draw the parent common land boundary and child plots.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Drone Orthomosaic Imagery Management -->
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-layers me-1"></i>Drone Orthomosaic Imagery (WebODM / Local COG / Tiles)
            </div>
            <div class="card-body">
                @if($project->orthomosaics->isNotEmpty())
                    <div class="list-group mb-3">
                        @foreach($project->orthomosaics as $ortho)
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="fw-bold">{{ $ortho->name }}</div>
                                        <div class="small text-muted">
                                            {{ \App\Models\Orthomosaic::LAYER_TYPES[$ortho->layer_type] ?? $ortho->layer_type }}
                                            · CRS: <code>{{ $ortho->source_crs }}</code>
                                            @if($ortho->gsd_cm) · GSD: {{ $ortho->gsd_cm }} cm @endif
                                        </div>
                                        @if($ortho->source_original_filename)
                                            <div class="small text-muted">
                                                File: {{ $ortho->source_original_filename }} ({{ number_format(($ortho->source_file_size_bytes ?? 0) / 1048576, 2) }} MB)
                                            </div>
                                        @endif
                                        @if($ortho->source_sha256)
                                            <div class="text-muted" style="font-size: 0.72rem;">SHA-256: <code>{{ substr($ortho->source_sha256, 0, 20) }}…</code></div>
                                        @endif
                                        @if($ortho->drone_platform || $ortho->capture_date)
                                            <div class="small text-muted">
                                                {{ $ortho->processing_software }} · {{ $ortho->drone_platform }} · {{ optional($ortho->capture_date)->format('Y-m-d') }}
                                            </div>
                                        @endif
                                    </div>
                                    <form method="POST" action="{{ route('orthomosaics.destroy', $ortho) }}" onsubmit="return confirm('Remove this orthomosaic layer?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="alert alert-info py-2 small">
                        No WebODM orthomosaic uploaded yet. Upload a georeferenced GeoTIFF/COG, georeferenced PNG/JPG overlay, or point to locally generated raster XYZ tiles.
                    </div>
                @endif

                <form method="POST" action="{{ route('orthomosaics.store', $project) }}" enctype="multipart/form-data" class="border-top pt-3">
                    @csrf
                    <h6 class="fw-bold mb-2">Register / Upload Orthomosaic Layer</h6>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Layer Name *</label>
                        <input type="text" name="name" class="form-control form-control-sm" placeholder="e.g., Minimarg WebODM Ortho Dec 2026" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-0">Layer Type *</label>
                            <select name="layer_type" class="form-select form-select-sm" required>
                                @foreach(\App\Models\Orthomosaic::LAYER_TYPES as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-0">Source CRS *</label>
                            <input type="text" name="source_crs" class="form-control form-control-sm" value="EPSG:32643" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Upload GeoTIFF / COG / Overlay Image (Private Local Storage)</label>
                        <input type="file" name="orthomosaic_file" class="form-control form-control-sm" accept=".tif,.tiff,.png,.jpg,.jpeg,.webp">
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label small mb-0">Local Tile Directory (for XYZ Tiles)</label>
                            <input type="text" name="tile_directory_path" class="form-control form-control-sm" placeholder="tiles/minimarg_ortho">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small mb-0">Or Local Tile URL Template</label>
                            <input type="text" name="tile_url_template" class="form-control form-control-sm" placeholder="http://127.0.0.1:8080/{z}/{x}/{y}.png">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-3"><input type="number" step="0.000001" name="min_lon" class="form-control form-control-sm" placeholder="Min Lon"></div>
                        <div class="col-3"><input type="number" step="0.000001" name="min_lat" class="form-control form-control-sm" placeholder="Min Lat"></div>
                        <div class="col-3"><input type="number" step="0.000001" name="max_lon" class="form-control form-control-sm" placeholder="Max Lon"></div>
                        <div class="col-3"><input type="number" step="0.000001" name="max_lat" class="form-control form-control-sm" placeholder="Max Lat"></div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <label class="form-label small mb-0">GSD (cm/px)</label>
                            <input type="number" step="0.01" name="gsd_cm" class="form-control form-control-sm" placeholder="2.5">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-0">Capture Date</label>
                            <input type="date" name="capture_date" class="form-control form-control-sm">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-0">Software</label>
                            <input type="text" name="processing_software" class="form-control form-control-sm" value="WebODM">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small mb-0">Drone Platform &amp; Survey Provenance</label>
                        <input type="text" name="drone_platform" class="form-control form-control-sm mb-1" placeholder="e.g., DJI Mavic 3 Enterprise RTK">
                        <textarea name="provenance_notes" rows="2" class="form-control form-control-sm" placeholder="GCP notes, WebODM project ID, flight altitude..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-sm btn-gb w-100">
                        <i class="bi bi-upload me-1"></i>Register Orthomosaic Layer
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
