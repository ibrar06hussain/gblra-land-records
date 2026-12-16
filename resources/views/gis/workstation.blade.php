<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>GIS Workstation — {{ $project->project_code }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/gis-workstation.js'])
</head>
<body>
<div class="gis-shell">
    <!-- Top Header -->
    <div class="gis-topbar">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('projects.show', $project) }}" class="btn btn-sm btn-outline-light">
                <i class="bi bi-arrow-left me-1"></i>Project
            </a>
            <div>
                <div class="fw-bold">{{ $project->project_code }} — {{ $project->mouza }}, District {{ $project->district }}</div>
                <div class="small text-white-50" style="font-size: 0.74rem;">
                    Official CRS: EPSG:{{ $project->metric_srid }} (UTM) · Standard: {{ $project->measurementStandard?->code }} · PILOT DRAFT ONLY
                </div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('reports.musavi', $project) }}" target="_blank" class="btn btn-sm btn-warning fw-semibold">
                <i class="bi bi-printer me-1"></i>Draft Musavi
            </a>
            <a href="{{ route('reports.field-book.project', $project) }}" target="_blank" class="btn btn-sm btn-light">
                <i class="bi bi-journal-bookmark me-1"></i>Field Book
            </a>
            <a href="{{ route('beneficiaries.index', $project) }}" class="btn btn-sm btn-outline-light">
                <i class="bi bi-people me-1"></i>Beneficiaries
            </a>
            <a href="{{ route('reports.hub', $project) }}" class="btn btn-sm btn-outline-light">
                <i class="bi bi-bar-chart me-1"></i>Reports
            </a>
        </div>
    </div>

    <!-- Patwari-Friendly Action Toolbar -->
    <div class="gis-toolbar">
        <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-outline-dark gis-tool-btn active" data-tool="select">
                <i class="bi bi-cursor-fill me-1"></i>Select
            </button>
            <button type="button" class="btn btn-outline-danger gis-tool-btn" data-tool="draw_parent">
                <i class="bi bi-bounding-box me-1"></i>Draw Parent Boundary
            </button>
            <button type="button" class="btn btn-outline-success gis-tool-btn" data-tool="draw_child">
                <i class="bi bi-pentagon me-1"></i>Draw Child Plot
            </button>
            <button type="button" class="btn btn-outline-primary gis-tool-btn" data-tool="modify">
                <i class="bi bi-pencil-square me-1"></i>Edit Vertices
            </button>
            <button type="button" class="btn btn-outline-info gis-tool-btn" data-tool="point">
                <i class="bi bi-geo-alt-fill me-1"></i>Add Boundary Point
            </button>
        </div>

        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary" id="btn-undo" title="Undo vertex change"><i class="bi bi-arrow-counterclockwise"></i> Undo</button>
            <button type="button" class="btn btn-outline-secondary" id="btn-redo" title="Redo vertex change"><i class="bi bi-arrow-clockwise"></i> Redo</button>
        </div>

        <div id="modify-save-bar" class="d-none d-flex align-items-center gap-1 bg-warning-subtle border border-warning rounded px-2 py-1">
            <span class="small fw-semibold">Unsaved vertex edit:</span>
            <button type="button" id="btn-save-modified" class="btn btn-sm btn-success py-0">Save New Version</button>
            <button type="button" id="btn-cancel-modified" class="btn btn-sm btn-outline-secondary py-0">Cancel</button>
        </div>

        <div class="d-flex align-items-center gap-2 ms-auto flex-wrap">
            <select id="zoom-parcel-select" class="form-select form-select-sm" style="width: 190px;">
                <option value="">Zoom to parcel...</option>
            </select>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-zoom-extent" title="Zoom to all parcels">
                <i class="bi bi-arrows-fullscreen"></i> Fit All
            </button>
            <select id="edge-unit-select" class="form-select form-select-sm" style="width: 110px;" title="Boundary edge label unit">
                <option value="karam" selected>Edges: Karam</option>
                <option value="meters">Edges: Metres</option>
                <option value="feet">Edges: Feet</option>
            </select>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importGeoJsonModal">
                <i class="bi bi-upload me-1"></i>Import GeoJSON
            </button>
            <a href="{{ route('reports.export.geojson', $project) }}" class="btn btn-sm btn-outline-dark">
                <i class="bi bi-download me-1"></i>GeoJSON
            </a>
            <a href="{{ route('reports.export.kml', $project) }}" class="btn btn-sm btn-outline-dark">
                <i class="bi bi-download me-1"></i>KML
            </a>
        </div>
    </div>

    <!-- Main 3-Pane GIS Body -->
    <div class="gis-main">
        <!-- Left Sidebar: Layers & Parcel List -->
        <aside class="gis-sidebar-left">
            <div class="p-2 border-bottom bg-light">
                <div class="fw-bold small mb-1"><i class="bi bi-pie-chart me-1"></i>Area Reconciliation</div>
                <div id="reconciliation-summary" class="text-muted small">Loading...</div>
            </div>

            <div class="p-2 border-bottom">
                <div class="fw-bold small mb-2"><i class="bi bi-layers me-1"></i>Map Layers &amp; Snapping</div>
                <div class="form-check form-switch small">
                    <input class="form-check-input" type="checkbox" id="toggle-snap" checked>
                    <label class="form-check-label fw-semibold" for="toggle-snap">Boundary Snapping</label>
                </div>
                <div class="form-check form-switch small">
                    <input class="form-check-input" type="checkbox" id="toggle-parcels" checked>
                    <label class="form-check-label" for="toggle-parcels">Cadastral Parcels</label>
                </div>
                <div class="form-check form-switch small">
                    <input class="form-check-input" type="checkbox" id="toggle-parcel-labels" checked>
                    <label class="form-check-label" for="toggle-parcel-labels">Parcel ID &amp; Area Labels</label>
                </div>
                <div class="form-check form-switch small">
                    <input class="form-check-input" type="checkbox" id="toggle-edge-labels" checked>
                    <label class="form-check-label" for="toggle-edge-labels">Boundary Dimension Labels</label>
                </div>
                <div class="form-check form-switch small">
                    <input class="form-check-input" type="checkbox" id="toggle-points" checked>
                    <label class="form-check-label" for="toggle-points">Boundary Points (Burji)</label>
                </div>
                <div class="form-check form-switch small">
                    <input class="form-check-input" type="checkbox" id="toggle-gaps">
                    <label class="form-check-label" for="toggle-gaps">Unallocated Gap Overlay</label>
                </div>
                <div class="form-check form-switch small">
                    <input class="form-check-input" type="checkbox" id="toggle-grid" checked>
                    <label class="form-check-label" for="toggle-grid">Coordinate Grid (Offline)</label>
                </div>
                <div class="form-check form-switch small">
                    <input class="form-check-input" type="checkbox" id="toggle-osm">
                    <label class="form-check-label" for="toggle-osm">Reference Base Map (Online)</label>
                </div>

                <div class="fw-bold small mt-2 mb-1">Drone Orthomosaics</div>
                <div id="ortho-layer-controls"></div>
            </div>

            <div class="p-2 bg-light border-bottom fw-bold small">
                <i class="bi bi-list-ul me-1"></i>Parcels in Project
            </div>
            <div id="parcel-list" class="flex-grow-1"></div>
        </aside>

        <!-- Center OpenLayers Canvas -->
        <div class="gis-map-wrap">
            <div id="gis-map"></div>
            <div id="live-measure-box" class="gis-live-measure d-none"></div>
            <div id="gis-toast-host" style="position: absolute; top: 12px; right: 12px; z-index: 30; width: 320px;"></div>
        </div>

        <!-- Right Sidebar: Parcel Inspector -->
        <aside class="gis-sidebar-right">
            <div class="p-2 bg-light border-bottom fw-bold small">
                <i class="bi bi-info-circle me-1"></i>Parcel Inspector &amp; Measurements
            </div>
            <div id="parcel-inspector"></div>
        </aside>
    </div>

    <!-- Bottom Status Bar -->
    <div class="gis-statusbar">
        <div id="tool-hint">Ready</div>
        <div id="coord-readout">WGS84: —</div>
    </div>
</div>

<!-- Modal: Save Drawn Parcel -->
<div class="modal fade" id="createParcelModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="create-parcel-form" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Save Digitized Parcel</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label fw-semibold small">Parcel Type *</label>
                    <select name="parcel_type" class="form-select" required>
                        <option value="child_parcel">Child Plot (Inside Parent Boundary)</option>
                        <option value="parent_common_land">Parent Common Land Boundary</option>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold small">Unique Parcel Number *</label>
                    <input type="text" name="parcel_number" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold small">Land Classification *</label>
                    <select name="classification" class="form-select" required>
                        @foreach($classifications as $k => $lbl)
                            <option value="{{ $k }}">{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold small">Survey Status *</label>
                    <select name="survey_status" class="form-select" required>
                        @foreach($surveyStatuses as $k => $lbl)
                            <option value="{{ $k }}">{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold small">Digitization Note / Version Reason</label>
                    <input type="text" name="change_reason" class="form-control" value="Initial digitization in GIS workstation">
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold small">Remarks</label>
                    <textarea name="remarks" rows="2" class="form-control"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Discard</button>
                <button type="submit" class="btn btn-gb">Save Parcel &amp; Compute UTM Area</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Register Boundary Point -->
<div class="modal fade" id="pointModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="point-form" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Register Boundary Point (Burji / GCP)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Point Code *</label>
                        <input type="text" name="point_code" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Point Type *</label>
                        <select name="point_type" class="form-select" required>
                            @foreach($pointTypes as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Longitude (WGS84) *</label>
                        <input type="number" step="0.00000001" name="longitude" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Latitude (WGS84) *</label>
                        <input type="number" step="0.00000001" name="latitude" class="form-control" required>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Elevation (m, optional)</label>
                        <input type="number" step="0.01" name="elevation_m" class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Linked Parcel ID (optional)</label>
                        <input type="text" name="parcel_id" class="form-control" readonly>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Description</label>
                    <input type="text" name="description" class="form-control" placeholder="e.g., Stone pillar near water channel">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-gb">Save Point</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Import GeoJSON -->
<div class="modal fade" id="importGeoJsonModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="geojson-import-form" class="modal-content" enctype="multipart/form-data">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Import GeoJSON Parcels</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small py-2">
                    Upload a WGS84 (EPSG:4326) GeoJSON FeatureCollection or Polygon file. All imported parcels are validated, measured in UTM EPSG:{{ $project->metric_srid }}, and checked for overlaps.
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">GeoJSON File (.geojson / .json) *</label>
                    <input type="file" name="geojson_file" class="form-control" accept=".geojson,.json" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold small">Import Features As</label>
                    <select name="import_as" class="form-select">
                        <option value="child_parcel">Child Parcels</option>
                        <option value="parent_common_land">First Feature as Parent Common Land Boundary</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-gb">Import Parcels</button>
            </div>
        </form>
    </div>
</div>

<script id="gis-config" type="application/json">
@json([
    'projectId' => $project->id,
    'defaultCenter' => $defaultCenter,
    'classifications' => $classifications,
    'surveyStatuses' => $surveyStatuses,
    'urls' => [
        'workspaceData' => route('gis.data', $project),
        'measurePreview' => route('gis.measure-preview', $project),
        'createParcel' => route('parcels.store', $project),
        'parcelBase' => url('/parcels'),
        'createPoint' => route('gis.points.store', $project),
        'importGeoJson' => route('gis.import-geojson', $project),
    ],
])
</script>
</body>
</html>
