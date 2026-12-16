import Map from 'ol/Map';
import View from 'ol/View';
import TileLayer from 'ol/layer/Tile';
import VectorLayer from 'ol/layer/Vector';
import ImageLayer from 'ol/layer/Image';
import WebGLTileLayer from 'ol/layer/WebGLTile';
import OSM from 'ol/source/OSM';
import XYZ from 'ol/source/XYZ';
import VectorSource from 'ol/source/Vector';
import StaticImage from 'ol/source/ImageStatic';
import GeoTIFFSource from 'ol/source/GeoTIFF';
import GeoJSON from 'ol/format/GeoJSON';
import Feature from 'ol/Feature';
import Point from 'ol/geom/Point';
import LineString from 'ol/geom/LineString';
import { Draw, Modify, Select, Snap } from 'ol/interaction';
import { ScaleLine, defaults as defaultControls } from 'ol/control';
import { Fill, Stroke, Style, Text, Circle as CircleStyle } from 'ol/style';
import { fromLonLat, toLonLat, transformExtent } from 'ol/proj';
import { register as registerProj4 } from 'ol/proj/proj4';
import proj4 from 'proj4';
import Graticule from 'ol/layer/Graticule';

// Register UTM Zones relevant to Gilgit-Baltistan (Zone 43N covers Astore / Minimarg; 42N/44N adjacent)
proj4.defs('EPSG:32642', '+proj=utm +zone=42 +datum=WGS84 +units=m +no_defs');
proj4.defs('EPSG:32643', '+proj=utm +zone=43 +datum=WGS84 +units=m +no_defs');
proj4.defs('EPSG:32644', '+proj=utm +zone=44 +datum=WGS84 +units=m +no_defs');
registerProj4(proj4);

const cfgEl = document.getElementById('gis-config');
if (cfgEl) {
    initGisWorkstation(JSON.parse(cfgEl.textContent));
}

function initGisWorkstation(config) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const geoJsonFormat = new GeoJSON({
        dataProjection: 'EPSG:4326',
        featureProjection: 'EPSG:3857',
    });

    // State
    let workspace = null;
    let activeTool = 'select'; // select, draw_parent, draw_child, modify, point
    let selectedParcelId = null;
    let pendingDrawnGeoJson = null;
    let pendingDrawType = 'child_parcel';
    let edgeUnit = 'karam'; // karam, meters, feet
    let showParcelLabels = true;
    let showEdgeLabels = true;
    let snapEnabled = true;

    // Undo / Redo geometry stack for active modification or drawing
    const undoStack = [];
    const redoStack = [];
    let modifiedParcelOriginalGeo = null;
    let modifiedFeature = null;

    // Sources & Layers
    const osmLayer = new TileLayer({
        source: new OSM(),
        visible: false,
        opacity: 0.75,
    });

    const graticuleLayer = new Graticule({
        strokeStyle: new Stroke({
            color: 'rgba(20, 69, 47, 0.22)',
            width: 1,
            lineDash: [3, 4],
        }),
        showLabels: true,
        wrapX: false,
        visible: true,
    });

    const orthomosaicLayers = new Map();

    const gapSource = new VectorSource();
    const gapLayer = new VectorLayer({
        source: gapSource,
        visible: false,
        style: new Style({
            fill: new Fill({ color: 'rgba(255, 193, 7, 0.28)' }),
            stroke: new Stroke({ color: '#d39e00', width: 1.5, lineDash: [6, 4] }),
        }),
    });

    const parcelSource = new VectorSource();
    const edgeLabelSource = new VectorSource();
    const pointSource = new VectorSource();
    const draftSource = new VectorSource();

    const parcelLayer = new VectorLayer({
        source: parcelSource,
        style: (feature) => buildParcelStyle(feature),
    });

    const edgeLabelLayer = new VectorLayer({
        source: edgeLabelSource,
        visible: true,
        style: (feature) => {
            if (!showEdgeLabels) return null;
            return new Style({
                text: new Text({
                    text: feature.get('label') || '',
                    font: '600 11px sans-serif',
                    fill: new Fill({ color: '#111827' }),
                    stroke: new Stroke({ color: '#ffffff', width: 3 }),
                    overflow: true,
                }),
            });
        },
    });

    const pointLayer = new VectorLayer({
        source: pointSource,
        visible: true,
        style: (feature) => new Style({
            image: new CircleStyle({
                radius: 6,
                fill: new Fill({ color: feature.get('point_type') === 'control_point' ? '#dc3545' : '#0d6efd' }),
                stroke: new Stroke({ color: '#ffffff', width: 2 }),
            }),
            text: new Text({
                text: feature.get('point_code') || '',
                offsetY: -13,
                font: 'bold 11px sans-serif',
                fill: new Fill({ color: '#0d3b66' }),
                stroke: new Stroke({ color: '#ffffff', width: 3 }),
            }),
        }),
    });

    const draftLayer = new VectorLayer({
        source: draftSource,
        style: new Style({
            fill: new Fill({ color: 'rgba(25, 135, 84, 0.25)' }),
            stroke: new Stroke({ color: '#198754', width: 2.5, lineDash: [6, 4] }),
        }),
    });

    const map = new Map({
        target: 'gis-map',
        layers: [osmLayer, graticuleLayer, gapLayer, parcelLayer, edgeLabelLayer, pointLayer, draftLayer],
        controls: defaultControls().extend([
            new ScaleLine({ units: 'metric' }),
        ]),
        view: new View({
            center: fromLonLat([config.defaultCenter.lon, config.defaultCenter.lat]),
            zoom: config.defaultCenter.zoom || 17,
            maxZoom: 22,
        }),
    });

    // Interactions
    const selectInteraction = new Select({
        layers: [parcelLayer],
        style: (feature) => buildParcelStyle(feature, true),
    });

    let drawInteraction = null;
    let modifyInteraction = null;
    let snapParcelInteraction = null;
    let snapPointInteraction = null;

    map.addInteraction(selectInteraction);

    selectInteraction.on('select', (evt) => {
        const feat = evt.selected[0] || null;
        if (feat) {
            selectParcelById(feat.getId(), false);
        } else {
            selectedParcelId = null;
            renderInspector();
            highlightParcelList();
        }
    });

    // Pointer coordinate readout (WGS84 + UTM Zone 43N)
    map.on('pointermove', (evt) => {
        const [lon, lat] = toLonLat(evt.coordinate);
        const metricEpsg = 'EPSG:' + (workspace?.project?.metric_srid || 32643);
        let utmText = '';
        try {
            const [e, n] = proj4('EPSG:4326', metricEpsg, [lon, lat]);
            utmText = ` | ${metricEpsg}: E ${e.toFixed(2)} m, N ${n.toFixed(2)} m`;
        } catch {
            // ignore
        }
        setText('coord-readout', `WGS84: ${lat.toFixed(6)}°N, ${lon.toFixed(6)}°E${utmText}`);
    });

    // Map click for point registration mode
    map.on('singleclick', (evt) => {
        if (activeTool !== 'point') return;
        const [lon, lat] = toLonLat(evt.coordinate);
        openPointModal(lon, lat);
    });

    function buildParcelStyle(feature, isSelected = false) {
        const isParent = feature.get('parcel_type') === 'parent_common_land';
        const hasOverlap = Boolean(feature.get('has_overlap'));
        const isInvalid = feature.get('is_geometry_valid') === false;
        const outsideParent = feature.get('is_within_parent') === false;

        let strokeColor = isParent ? '#b91c1c' : '#14452f';
        let fillColor = isParent ? 'rgba(185, 28, 28, 0.04)' : 'rgba(29, 111, 66, 0.22)';
        let strokeWidth = isParent ? 3 : 2;
        let lineDash = isParent ? [10, 6] : undefined;

        if (!isParent && (hasOverlap || isInvalid)) {
            strokeColor = '#dc2626';
            fillColor = 'rgba(220, 38, 38, 0.30)';
            strokeWidth = 2.5;
        } else if (!isParent && outsideParent) {
            strokeColor = '#d97706';
            fillColor = 'rgba(217, 119, 6, 0.28)';
        } else if (!isParent && feature.get('classification') === 'road_pathway') {
            strokeColor = '#4b5563';
            fillColor = 'rgba(107, 114, 128, 0.28)';
        } else if (!isParent && feature.get('classification') === 'public_facility') {
            strokeColor = '#1d4ed8';
            fillColor = 'rgba(37, 99, 235, 0.22)';
        }

        if (isSelected) {
            strokeColor = '#0d6efd';
            strokeWidth = 3.5;
            if (!isParent) {
                fillColor = 'rgba(13, 110, 253, 0.28)';
            }
        }

        let labelText = '';
        if (showParcelLabels) {
            const pNo = feature.get('parcel_number') || '';
            const areaLbl = feature.get('gis_traditional_label') || '';
            labelText = isParent ? `${pNo}\n(Parent: ${areaLbl})` : `${pNo}\n${areaLbl}`;
        }

        return new Style({
            fill: new Fill({ color: fillColor }),
            stroke: new Stroke({ color: strokeColor, width: strokeWidth, lineDash }),
            text: labelText
                ? new Text({
                    text: labelText,
                    font: isParent ? 'bold 12px sans-serif' : 'bold 11px sans-serif',
                    fill: new Fill({ color: isParent ? '#991b1b' : '#0f291e' }),
                    stroke: new Stroke({ color: '#ffffff', width: 3.5 }),
                    overflow: true,
                    placement: 'point',
                })
                : undefined,
        });
    }

    function refreshSnapInteractions() {
        if (snapParcelInteraction) map.removeInteraction(snapParcelInteraction);
        if (snapPointInteraction) map.removeInteraction(snapPointInteraction);
        snapParcelInteraction = null;
        snapPointInteraction = null;

        if (snapEnabled) {
            snapParcelInteraction = new Snap({ source: parcelSource, pixelTolerance: 12 });
            snapPointInteraction = new Snap({ source: pointSource, pixelTolerance: 12 });
            map.addInteraction(snapParcelInteraction);
            map.addInteraction(snapPointInteraction);
        }
    }

    function clearEditInteractions() {
        if (drawInteraction) {
            map.removeInteraction(drawInteraction);
            drawInteraction = null;
        }
        if (modifyInteraction) {
            map.removeInteraction(modifyInteraction);
            modifyInteraction = null;
        }
        draftSource.clear();
        hideLiveMeasure();
    }

    function setActiveTool(tool) {
        clearEditInteractions();
        activeTool = tool;
        selectInteraction.setActive(tool === 'select');

        document.querySelectorAll('.gis-tool-btn').forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.tool === tool);
        });

        const statusHints = {
            select: 'Select Mode: Click any parcel to inspect measurements, version history, or edit.',
            draw_parent: 'Draw Parent Common Land: Click corners of the outer ~60-kanal boundary; double-click to finish.',
            draw_child: 'Draw Child Plot: Click plot corners (snapping enabled); double-click to finish and save.',
            modify: 'Modify Vertices: Drag any parcel vertex/edge; use Undo/Redo or click "Save Modified Geometry".',
            point: 'Register Boundary Point: Click anywhere on the map to place a Burji / GCP marker.',
        };
        setText('tool-hint', statusHints[tool] || '');

        if (tool === 'draw_parent' || tool === 'draw_child') {
            pendingDrawType = tool === 'draw_parent' ? 'parent_common_land' : 'child_parcel';
            drawInteraction = new Draw({
                source: draftSource,
                type: 'Polygon',
            });

            drawInteraction.on('drawstart', (evt) => {
                draftSource.clear();
                undoStack.length = 0;
                redoStack.length = 0;
                updateUndoRedoButtons();

                evt.feature.getGeometry().on('change', (changeEvt) => {
                    const geom = changeEvt.target;
                    const coords = geom.getCoordinates()[0] || [];
                    if (coords.length >= 4) {
                        requestLiveMeasurementPreview(geom);
                    }
                });
            });

            drawInteraction.on('drawend', (evt) => {
                const geom = evt.feature.getGeometry();
                pendingDrawnGeoJson = geoJsonFormat.writeGeometryObject(geom);
                requestLiveMeasurementPreview(geom, true);
                openCreateParcelModal(pendingDrawType);
            });

            map.addInteraction(drawInteraction);
        } else if (tool === 'modify') {
            undoStack.length = 0;
            redoStack.length = 0;
            modifiedFeature = null;
            modifiedParcelOriginalGeo = null;
            updateUndoRedoButtons();

            modifyInteraction = new Modify({ source: parcelSource });

            modifyInteraction.on('modifystart', (evt) => {
                const feat = evt.features.item(0);
                if (feat) {
                    const snapshot = geoJsonFormat.writeGeometryObject(feat.getGeometry());
                    undoStack.push({ id: feat.getId(), geometry: snapshot });
                    redoStack.length = 0;
                    if (!modifiedFeature || modifiedFeature.getId() !== feat.getId()) {
                        modifiedFeature = feat;
                        modifiedParcelOriginalGeo = snapshot;
                        selectParcelById(feat.getId(), false);
                    }
                    updateUndoRedoButtons();
                }
            });

            modifyInteraction.on('modifyend', (evt) => {
                const feat = evt.features.item(0);
                if (feat) {
                    modifiedFeature = feat;
                    requestLiveMeasurementPreview(feat.getGeometry(), true);
                    document.getElementById('modify-save-bar')?.classList.remove('d-none');
                }
            });

            map.addInteraction(modifyInteraction);
        }

        refreshSnapInteractions();
    }

    let previewTimer = null;
    function requestLiveMeasurementPreview(geom, immediate = false) {
        const execute = async () => {
            try {
                const geoJson = geoJsonFormat.writeGeometryObject(geom);
                const res = await fetch(config.urls.measurePreview, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ geometry_geojson: geoJson }),
                });
                if (!res.ok) return;
                const data = await res.json();
                showLiveMeasure(data);
            } catch {
                // ignore transient errors while sketching
            }
        };

        clearTimeout(previewTimer);
        if (immediate) {
            execute();
        } else {
            previewTimer = setTimeout(execute, 260);
        }
    }

    function showLiveMeasure(data) {
        const box = document.getElementById('live-measure-box');
        if (!box) return;
        box.classList.remove('d-none');
        box.innerHTML = `
            <div class="fw-bold mb-1">
                <i class="bi bi-rulers me-1"></i>Authoritative Live Measurement (EPSG:${data.srid_used})
            </div>
            <div><strong>Traditional:</strong> ${escapeHtml(data.area.traditional_label)}</div>
            <div class="small">
                Area: ${data.area.sq_meters.toFixed(2)} m² | ${data.area.sq_feet.toFixed(2)} sq ft | ${data.area.sq_karam.toFixed(2)} sq karam
            </div>
            <div class="small">
                Perimeter: ${data.perimeter.meters.toFixed(2)} m (${data.perimeter.karam.toFixed(2)} karam)
                ${data.is_valid ? '<span class="badge bg-success ms-1">Valid</span>' : '<span class="badge bg-danger ms-1">Invalid Geometry</span>'}
            </div>
        `;
    }

    function hideLiveMeasure() {
        document.getElementById('live-measure-box')?.classList.add('d-none');
    }

    // Undo / Redo handlers
    function handleUndo() {
        if (activeTool === 'draw_parent' || activeTool === 'draw_child') {
            drawInteraction?.removeLastPoint();
            return;
        }
        if (activeTool === 'modify' && undoStack.length > 0) {
            const prev = undoStack.pop();
            const feat = parcelSource.getFeatureById(prev.id);
            if (feat) {
                const current = geoJsonFormat.writeGeometryObject(feat.getGeometry());
                redoStack.push({ id: prev.id, geometry: current });
                feat.setGeometry(geoJsonFormat.readGeometry(prev.geometry));
                requestLiveMeasurementPreview(feat.getGeometry(), true);
            }
            updateUndoRedoButtons();
        }
    }

    function handleRedo() {
        if (activeTool === 'modify' && redoStack.length > 0) {
            const next = redoStack.pop();
            const feat = parcelSource.getFeatureById(next.id);
            if (feat) {
                const current = geoJsonFormat.writeGeometryObject(feat.getGeometry());
                undoStack.push({ id: next.id, geometry: current });
                feat.setGeometry(geoJsonFormat.readGeometry(next.geometry));
                requestLiveMeasurementPreview(feat.getGeometry(), true);
            }
            updateUndoRedoButtons();
        }
    }

    function updateUndoRedoButtons() {
        const undoBtn = document.getElementById('btn-undo');
        const redoBtn = document.getElementById('btn-redo');
        const isDraw = activeTool === 'draw_parent' || activeTool === 'draw_child';
        if (undoBtn) undoBtn.disabled = !isDraw && undoStack.length === 0;
        if (redoBtn) redoBtn.disabled = redoStack.length === 0;
    }

    async function loadWorkspace(fitExtent = false) {
        const res = await fetch(config.urls.workspaceData, { headers: { Accept: 'application/json' } });
        if (!res.ok) {
            showToast('Failed to load GIS workspace data.', 'danger');
            return;
        }
        workspace = await res.json();

        renderOrthomosaicLayers();
        renderVectorData();
        renderParcelList();
        renderReconciliationBanner();
        renderInspector();
        refreshSnapInteractions();

        if (fitExtent) {
            zoomToAllParcels();
        }
    }

    function renderOrthomosaicLayers() {
        // Remove stale layers
        for (const layer of orthomosaicLayers.values()) {
            map.removeLayer(layer);
        }
        orthomosaicLayers.clear();

        const container = document.getElementById('ortho-layer-controls');
        if (!container) return;

        if (!workspace.orthomosaics.length) {
            container.innerHTML = '<div class="text-muted small">No drone orthomosaic uploaded yet. Upload a WebODM GeoTIFF/COG or tile set from Project Details.</div>';
            return;
        }

        container.innerHTML = '';
        let insertIndex = 1; // Above OSM, below Graticule & Parcels

        workspace.orthomosaics.forEach((ortho) => {
            let olLayer = null;
            try {
                if (ortho.layer_type === 'xyz_tiles' && ortho.tile_url) {
                    olLayer = new TileLayer({
                        source: new XYZ({ url: ortho.tile_url, crossOrigin: 'anonymous' }),
                        visible: ortho.is_visible_default,
                        opacity: ortho.opacity,
                    });
                } else if (ortho.layer_type === 'image_overlay' && ortho.file_url && Array.isArray(ortho.bounds_wgs84) && ortho.bounds_wgs84.length === 4) {
                    const ext3857 = transformExtent(ortho.bounds_wgs84, 'EPSG:4326', 'EPSG:3857');
                    olLayer = new ImageLayer({
                        source: new StaticImage({
                            url: ortho.file_url,
                            imageExtent: ext3857,
                            projection: 'EPSG:3857',
                        }),
                        visible: ortho.is_visible_default,
                        opacity: ortho.opacity,
                    });
                } else if (ortho.layer_type === 'geotiff_cog' && ortho.file_url) {
                    olLayer = new WebGLTileLayer({
                        source: new GeoTIFFSource({
                            sources: [{ url: ortho.file_url }],
                        }),
                        visible: ortho.is_visible_default,
                        opacity: ortho.opacity,
                    });
                }
            } catch (err) {
                console.warn('Could not initialize orthomosaic layer:', ortho.name, err);
            }

            if (olLayer) {
                map.getLayers().insertAt(insertIndex++, olLayer);
                orthomosaicLayers.set(ortho.id, olLayer);
            }

            const row = document.createElement('div');
            row.className = 'border rounded p-2 mb-2 bg-light';
            row.innerHTML = `
                <div class="form-check">
                    <input class="form-check-input ortho-toggle" type="checkbox" id="ortho-${ortho.id}" data-id="${ortho.id}" ${ortho.is_visible_default ? 'checked' : ''}>
                    <label class="form-check-label fw-semibold small" for="ortho-${ortho.id}">${escapeHtml(ortho.name)}</label>
                </div>
                <div class="text-muted" style="font-size: 0.74rem;">
                    ${escapeHtml(ortho.processing_software || 'WebODM')} | ${escapeHtml(ortho.source_crs)}${ortho.gsd_cm ? ' | GSD ' + ortho.gsd_cm + ' cm' : ''}
                </div>
                <input type="range" class="form-range form-range-sm mt-1 ortho-opacity" min="0.1" max="1" step="0.05" value="${ortho.opacity}" data-id="${ortho.id}">
            `;
            container.appendChild(row);
        });

        container.querySelectorAll('.ortho-toggle').forEach((chk) => {
            chk.addEventListener('change', (e) => {
                orthomosaicLayers.get(e.target.dataset.id)?.setVisible(e.target.checked);
            });
        });

        container.querySelectorAll('.ortho-opacity').forEach((rng) => {
            rng.addEventListener('input', (e) => {
                orthomosaicLayers.get(e.target.dataset.id)?.setOpacity(parseFloat(e.target.value));
            });
        });
    }

    function renderVectorData() {
        parcelSource.clear();
        edgeLabelSource.clear();
        pointSource.clear();
        gapSource.clear();

        workspace.parcels.forEach((p) => {
            const geom = geoJsonFormat.readGeometry(p.geometry);
            const feat = new Feature({ geometry: geom });
            feat.setId(p.id);
            feat.setProperties({
                parcel_number: p.parcel_number,
                parcel_type: p.parcel_type,
                classification: p.classification,
                survey_status: p.survey_status,
                gis_traditional_label: p.gis_traditional_label,
                has_overlap: p.has_overlap,
                is_geometry_valid: p.is_geometry_valid,
                is_within_parent: p.is_within_parent,
            });
            parcelSource.addFeature(feat);

            // Boundary dimension labels along each segment
            (p.segments || []).forEach((seg) => {
                const midLon = (seg.from_lon + seg.to_lon) / 2;
                const midLat = (seg.from_lat + seg.to_lat) / 2;
                const lbl = edgeUnit === 'meters'
                    ? `${seg.meters.toFixed(1)}m`
                    : (edgeUnit === 'feet' ? `${seg.feet.toFixed(1)}ft` : `${seg.karam.toFixed(1)}K`);

                const edgeFeat = new Feature({
                    geometry: new Point(fromLonLat([midLon, midLat])),
                    label: lbl,
                    parcel_id: p.id,
                });
                edgeLabelSource.addFeature(edgeFeat);
            });
        });

        workspace.boundary_points.forEach((pt) => {
            const ptFeat = new Feature({
                geometry: new Point(fromLonLat([pt.longitude, pt.latitude])),
                point_code: pt.point_code,
                point_type: pt.point_type,
            });
            ptFeat.setId(pt.id);
            pointSource.addFeature(ptFeat);
        });

        if (workspace.reconciliation?.unallocated_geojson) {
            try {
                const gapGeom = geoJsonFormat.readGeometry(workspace.reconciliation.unallocated_geojson);
                gapSource.addFeature(new Feature({ geometry: gapGeom }));
            } catch {
                // ignore if empty
            }
        }
    }

    function renderParcelList() {
        const listEl = document.getElementById('parcel-list');
        const zoomSel = document.getElementById('zoom-parcel-select');
        if (!listEl) return;

        if (!workspace.parcels.length) {
            listEl.innerHTML = '<div class="p-3 text-muted small">No parcels digitized yet. Click <strong>Draw Parent</strong> to start the ~60-kanal common land boundary.</div>';
            if (zoomSel) zoomSel.innerHTML = '<option value="">Zoom to parcel...</option>';
            return;
        }

        listEl.innerHTML = workspace.parcels.map((p) => {
            const isParent = p.parcel_type === 'parent_common_land';
            const badges = [];
            if (isParent) badges.push('<span class="badge bg-danger">Parent</span>');
            if (p.has_overlap) badges.push('<span class="badge bg-danger">Overlap!</span>');
            if (p.is_within_parent === false) badges.push('<span class="badge bg-warning text-dark">Outside</span>');
            if (!p.is_geometry_valid) badges.push('<span class="badge bg-dark">Invalid</span>');

            return `
                <div class="parcel-list-item p-2 border-bottom ${selectedParcelId === p.id ? 'selected' : ''}" data-id="${p.id}">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong class="small">${escapeHtml(p.parcel_number)}</strong>
                        <div>${badges.join(' ')}</div>
                    </div>
                    <div class="small text-success fw-semibold">${escapeHtml(p.gis_traditional_label || '')}</div>
                    <div class="text-muted" style="font-size: 0.75rem;">
                        ${p.gis_area_sqm.toFixed(1)} m² · ${escapeHtml(p.classification_label)} · v${p.current_version_number}
                    </div>
                </div>
            `;
        }).join('');

        listEl.querySelectorAll('.parcel-list-item').forEach((el) => {
            el.addEventListener('click', () => selectParcelById(el.dataset.id, true));
        });

        if (zoomSel) {
            zoomSel.innerHTML = '<option value="">Zoom to parcel...</option>'
                + workspace.parcels.map((p) => `<option value="${p.id}">${escapeHtml(p.parcel_number)} (${escapeHtml(p.gis_traditional_label || '')})</option>`).join('');
        }
    }

    function highlightParcelList() {
        document.querySelectorAll('.parcel-list-item').forEach((el) => {
            el.classList.toggle('selected', el.dataset.id === selectedParcelId);
        });
    }

    function renderReconciliationBanner() {
        const rec = workspace.reconciliation;
        const el = document.getElementById('reconciliation-summary');
        if (!el || !rec) return;

        el.innerHTML = `
            <div class="small">
                <div class="d-flex justify-content-between"><span>Parent Common Land:</span><strong>${escapeHtml(rec.parent_area.traditional_label)}</strong></div>
                <div class="d-flex justify-content-between"><span>Child Plots (${rec.child_count}):</span><strong>${escapeHtml(rec.net_allocated_area.traditional_label)}</strong></div>
                <div class="d-flex justify-content-between"><span>Unallocated / Gap:</span><strong class="text-primary">${escapeHtml(rec.unallocated_area.traditional_label)}</strong></div>
                <div class="d-flex justify-content-between">
                    <span>Overlaps / Issues:</span>
                    <strong class="${rec.is_clean ? 'text-success' : 'text-danger'}">
                        ${rec.overlapping_pairs.length} overlap(s), ${rec.outside_parent_parcels.length} outside
                    </strong>
                </div>
            </div>
        `;
    }

    function selectParcelById(parcelId, zoomTo = false) {
        selectedParcelId = parcelId;
        const feat = parcelSource.getFeatureById(parcelId);
        selectInteraction.getFeatures().clear();
        if (feat) {
            selectInteraction.getFeatures().push(feat);
            if (zoomTo) {
                map.getView().fit(feat.getGeometry().getExtent(), { padding: [60, 60, 60, 60], maxZoom: 20, duration: 350 });
            }
        }
        highlightParcelList();
        renderInspector();
    }

    function zoomToAllParcels() {
        const ext = parcelSource.getExtent();
        if (ext && isFinite(ext[0])) {
            map.getView().fit(ext, { padding: [50, 50, 50, 50], maxZoom: 19, duration: 350 });
        }
    }

    function renderInspector() {
        const panel = document.getElementById('parcel-inspector');
        if (!panel) return;

        const parcel = workspace?.parcels?.find((p) => p.id === selectedParcelId);
        if (!parcel) {
            panel.innerHTML = `
                <div class="p-3 text-muted small">
                    <p class="mb-2"><strong>No parcel selected.</strong></p>
                    <p class="mb-2">Click any parcel on the map or in the left parcel list to view authoritative UTM measurements, boundary lengths, overlap checks, and quick edits.</p>
                    <hr>
                    <div class="fw-semibold text-dark mb-1">Quick Patwari Workflow:</div>
                    <ol class="ps-3 mb-0">
                        <li>Click <strong>Draw Parent</strong> to outline the ~60-kanal common land.</li>
                        <li>Click <strong>Draw Plot</strong> to digitize individual plots (auto-snapping enabled).</li>
                        <li>Use <strong>Edit Vertices</strong> to refine boundaries (saved as new version).</li>
                        <li>Open <strong>Musavi</strong> or <strong>Field Book</strong> to print.</li>
                    </ol>
                </div>
            `;
            return;
        }

        const alerts = [];
        if (!parcel.is_geometry_valid) {
            alerts.push(`<div class="alert alert-danger py-1 px-2 small mb-2"><strong>Invalid Geometry:</strong> ${escapeHtml(parcel.validity_error || 'Self-intersection')}</div>`);
        }
        if (parcel.has_overlap) {
            const ovList = (parcel.overlap_summary || []).map((o) => `${escapeHtml(o.with_parcel_number)} (${o.overlap_sqm} m²)`).join(', ');
            alerts.push(`<div class="alert alert-danger py-1 px-2 small mb-2"><strong>Overlap Detected:</strong> ${ovList}</div>`);
        }
        if (parcel.is_within_parent === false) {
            alerts.push('<div class="alert alert-warning py-1 px-2 small mb-2"><strong>Containment Warning:</strong> Extends outside parent common land boundary.</div>');
        }

        const segRows = (parcel.segments || []).map((s) => `
            <tr>
                <td>${s.from_ref}→${s.to_ref}</td>
                <td class="text-end">${s.karam.toFixed(2)}</td>
                <td class="text-end">${s.meters.toFixed(2)}</td>
                <td class="text-end">${s.feet.toFixed(1)}</td>
            </tr>
        `).join('');

        const benHtml = (parcel.beneficiaries || []).length
            ? parcel.beneficiaries.map((b) => `<div class="small">• ${escapeHtml(b.name)} (${escapeHtml(b.share)}) <span class="badge bg-warning text-dark">Provisional</span></div>`).join('')
            : '<div class="text-muted small">No provisional beneficiary assigned.</div>';

        const classOptions = Object.entries(config.classifications)
            .map(([k, v]) => `<option value="${k}" ${parcel.classification === k ? 'selected' : ''}>${escapeHtml(v)}</option>`)
            .join('');

        const statusOptions = Object.entries(config.surveyStatuses)
            .map(([k, v]) => `<option value="${k}" ${parcel.survey_status === k ? 'selected' : ''}>${escapeHtml(v)}</option>`)
            .join('');

        panel.innerHTML = `
            <div class="p-3">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                        <h6 class="mb-0 fw-bold">${escapeHtml(parcel.parcel_number)}</h6>
                        <span class="badge ${parcel.parcel_type === 'parent_common_land' ? 'bg-danger' : 'bg-success'}">${parcel.parcel_type === 'parent_common_land' ? 'Parent Common Land' : 'Child Parcel'}</span>
                        <span class="badge bg-secondary">v${parcel.current_version_number}</span>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-inspector-zoom" title="Zoom to parcel"><i class="bi bi-zoom-in"></i></button>
                </div>

                ${alerts.join('')}

                <div class="bg-light border rounded p-2 mb-2">
                    <div class="small text-muted">Authoritative GIS Area (UTM EPSG:${workspace.project.metric_srid})</div>
                    <div class="fs-5 fw-bold text-success">${escapeHtml(parcel.gis_traditional_label || '')}</div>
                    <div class="small">
                        ${parcel.gis_area_sqm.toFixed(2)} m² · ${parcel.gis_area_sqft.toFixed(2)} sq ft · ${parcel.gis_area_sq_karam.toFixed(2)} sq karam
                    </div>
                    <div class="small text-muted">
                        Perimeter: ${parcel.gis_perimeter_m.toFixed(2)} m (${parcel.gis_perimeter_karam.toFixed(2)} karam / ${parcel.gis_perimeter_ft.toFixed(1)} ft)
                    </div>
                    ${parcel.sanctioned_traditional_label ? `<div class="small mt-1 text-primary"><strong>Sanctioned:</strong> ${escapeHtml(parcel.sanctioned_traditional_label)}</div>` : ''}
                </div>

                <div class="d-grid gap-1 mb-3">
                    <a href="${parcel.detail_url}" class="btn btn-sm btn-outline-primary"><i class="bi bi-journal-text me-1"></i>Parcel Details, Field Entries &amp; History</a>
                    <a href="${parcel.field_book_url}" target="_blank" class="btn btn-sm btn-outline-dark"><i class="bi bi-printer me-1"></i>Print Parcel Field Book</a>
                </div>

                <div class="mb-3">
                    <div class="fw-semibold small mb-1">Provisional Beneficiaries (Non-Legal)</div>
                    ${benHtml}
                </div>

                <div class="mb-3">
                    <div class="fw-semibold small mb-1">Boundary Segments (GIS Calculated)</div>
                    <div class="table-responsive" style="max-height: 150px;">
                        <table class="table table-sm table-bordered mb-0" style="font-size: 0.76rem;">
                            <thead class="table-light"><tr><th>Edge</th><th class="text-end">Karam</th><th class="text-end">Metres</th><th class="text-end">Feet</th></tr></thead>
                            <tbody>${segRows}</tbody>
                        </table>
                    </div>
                </div>

                <form id="inspector-update-form" class="border-top pt-2">
                    <div class="fw-semibold small mb-2">Update Parcel Metadata</div>
                    <div class="mb-2">
                        <label class="form-label small mb-0">Parcel Number</label>
                        <input type="text" name="parcel_number" class="form-control form-control-sm" value="${escapeHtml(parcel.parcel_number)}" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small mb-0">Classification</label>
                        <select name="classification" class="form-select form-select-sm">${classOptions}</select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small mb-0">Survey Status</label>
                        <select name="survey_status" class="form-select form-select-sm">${statusOptions}</select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small mb-0">Remarks</label>
                        <textarea name="remarks" rows="2" class="form-control form-control-sm">${escapeHtml(parcel.remarks || '')}</textarea>
                    </div>
                    <div class="d-flex justify-content-between">
                        <button type="submit" class="btn btn-sm btn-gb"><i class="bi bi-check2 me-1"></i>Save Details</button>
                        <button type="button" class="btn btn-sm btn-outline-danger" id="btn-delete-parcel"><i class="bi bi-trash"></i></button>
                    </div>
                </form>
            </div>
        `;

        document.getElementById('btn-inspector-zoom')?.addEventListener('click', () => selectParcelById(parcel.id, true));

        document.getElementById('inspector-update-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const res = await fetch(`${config.urls.parcelBase}/${parcel.id}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify(Object.fromEntries(fd.entries())),
            });
            if (res.ok) {
                showToast('Parcel details saved.', 'success');
                await loadWorkspace(false);
            } else {
                const err = await res.json().catch(() => ({}));
                showToast(err.message || 'Could not update parcel.', 'danger');
            }
        });

        document.getElementById('btn-delete-parcel')?.addEventListener('click', async () => {
            if (!confirm(`Delete parcel ${parcel.parcel_number}? This action is logged in the audit trail.`)) return;
            const res = await fetch(`${config.urls.parcelBase}/${parcel.id}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
            });
            if (res.ok) {
                selectedParcelId = null;
                showToast('Parcel deleted and reconciliation updated.', 'success');
                await loadWorkspace(false);
            } else {
                showToast('Could not delete parcel.', 'danger');
            }
        });
    }

    // Create Parcel Modal after drawing
    function openCreateParcelModal(parcelType) {
        const modalEl = document.getElementById('createParcelModal');
        const form = document.getElementById('create-parcel-form');
        if (!modalEl || !form) return;

        const childCount = (workspace?.parcels || []).filter((p) => p.parcel_type === 'child_parcel').length;
        const suggested = parcelType === 'parent_common_land'
            ? 'PARENT-001'
            : `PLOT-${String(childCount + 1).padStart(3, '0')}`;

        form.querySelector('[name="parcel_type"]').value = parcelType;
        form.querySelector('[name="parcel_number"]').value = suggested;
        form.querySelector('[name="classification"]').value = parcelType === 'parent_common_land' ? 'grazing_common' : 'residential';
        form.querySelector('[name="change_reason"]').value = 'Initial digitization in GIS workstation';

        const modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }

    document.getElementById('create-parcel-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!pendingDrawnGeoJson) return;

        const fd = new FormData(e.target);
        const payload = Object.fromEntries(fd.entries());
        payload.geometry_geojson = pendingDrawnGeoJson;

        const res = await fetch(config.urls.createParcel, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
            body: JSON.stringify(payload),
        });

        if (res.ok) {
            const data = await res.json();
            window.bootstrap.Modal.getInstance(document.getElementById('createParcelModal'))?.hide();
            pendingDrawnGeoJson = null;
            draftSource.clear();
            selectedParcelId = data.parcel.id;
            showToast(`Parcel ${data.parcel.parcel_number} saved (${data.parcel.gis_traditional_label}).`, 'success');
            setActiveTool('select');
            await loadWorkspace(false);
        } else {
            const err = await res.json().catch(() => ({}));
            showToast(err.message || 'Validation error while saving parcel.', 'danger');
        }
    });

    document.getElementById('createParcelModal')?.addEventListener('hidden.bs.modal', () => {
        if (pendingDrawnGeoJson) {
            draftSource.clear();
            pendingDrawnGeoJson = null;
        }
    });

    // Save modified vertex geometry
    document.getElementById('btn-save-modified')?.addEventListener('click', async () => {
        if (!modifiedFeature) return;
        const reason = prompt('Enter reason for boundary geometry modification (stored in version history):', 'Boundary refined in GIS workstation');
        if (reason === null) return;

        const geoJson = geoJsonFormat.writeGeometryObject(modifiedFeature.getGeometry());
        const res = await fetch(`${config.urls.parcelBase}/${modifiedFeature.getId()}`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
            body: JSON.stringify({
                geometry_geojson: geoJson,
                change_reason: reason || 'Boundary refined in GIS workstation',
            }),
        });

        if (res.ok) {
            const data = await res.json();
            document.getElementById('modify-save-bar')?.classList.add('d-none');
            modifiedFeature = null;
            undoStack.length = 0;
            redoStack.length = 0;
            updateUndoRedoButtons();
            showToast(`Geometry saved as v${data.parcel.current_version_number} (${data.parcel.gis_traditional_label}).`, 'success');
            await loadWorkspace(false);
        } else {
            const err = await res.json().catch(() => ({}));
            showToast(err.message || 'Could not save modified geometry.', 'danger');
        }
    });

    document.getElementById('btn-cancel-modified')?.addEventListener('click', async () => {
        document.getElementById('modify-save-bar')?.classList.add('d-none');
        modifiedFeature = null;
        undoStack.length = 0;
        redoStack.length = 0;
        updateUndoRedoButtons();
        await loadWorkspace(false);
    });

    // Boundary point registration modal
    function openPointModal(lon, lat) {
        const modalEl = document.getElementById('pointModal');
        const form = document.getElementById('point-form');
        if (!modalEl || !form) return;

        const nextNo = (workspace?.boundary_points?.length || 0) + 1;
        form.querySelector('[name="point_code"]').value = `BP-${String(nextNo).padStart(2, '0')}`;
        form.querySelector('[name="longitude"]').value = lon.toFixed(8);
        form.querySelector('[name="latitude"]').value = lat.toFixed(8);
        form.querySelector('[name="parcel_id"]').value = selectedParcelId || '';

        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    document.getElementById('point-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        const payload = Object.fromEntries(fd.entries());
        if (!payload.parcel_id) delete payload.parcel_id;
        if (!payload.elevation_m) delete payload.elevation_m;

        const res = await fetch(config.urls.createPoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
            body: JSON.stringify(payload),
        });

        if (res.ok) {
            window.bootstrap.Modal.getInstance(document.getElementById('pointModal'))?.hide();
            showToast('Boundary point registered.', 'success');
            await loadWorkspace(false);
        } else {
            const err = await res.json().catch(() => ({}));
            showToast(err.message || 'Could not save boundary point.', 'danger');
        }
    });

    // GeoJSON Import Modal
    document.getElementById('geojson-import-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        const res = await fetch(config.urls.importGeoJson, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
            body: fd,
        });
        const data = await res.json().catch(() => ({}));
        if (res.ok) {
            window.bootstrap.Modal.getInstance(document.getElementById('importGeoJsonModal'))?.hide();
            e.target.reset();
            showToast(`Imported ${data.imported_count} parcel(s) from GeoJSON.`, 'success');
            await loadWorkspace(true);
        } else {
            showToast(data.message || 'GeoJSON import failed.', 'danger');
        }
    });

    // Toolbar buttons
    document.querySelectorAll('.gis-tool-btn').forEach((btn) => {
        btn.addEventListener('click', () => setActiveTool(btn.dataset.tool));
    });

    document.getElementById('btn-undo')?.addEventListener('click', handleUndo);
    document.getElementById('btn-redo')?.addEventListener('click', handleRedo);
    document.getElementById('btn-zoom-extent')?.addEventListener('click', zoomToAllParcels);

    document.getElementById('zoom-parcel-select')?.addEventListener('change', (e) => {
        if (e.target.value) {
            selectParcelById(e.target.value, true);
        }
    });

    // Layer toggles
    document.getElementById('toggle-osm')?.addEventListener('change', (e) => osmLayer.setVisible(e.target.checked));
    document.getElementById('toggle-grid')?.addEventListener('change', (e) => graticuleLayer.setVisible(e.target.checked));
    document.getElementById('toggle-parcels')?.addEventListener('change', (e) => parcelLayer.setVisible(e.target.checked));
    document.getElementById('toggle-points')?.addEventListener('change', (e) => pointLayer.setVisible(e.target.checked));
    document.getElementById('toggle-gaps')?.addEventListener('change', (e) => gapLayer.setVisible(e.target.checked));

    document.getElementById('toggle-parcel-labels')?.addEventListener('change', (e) => {
        showParcelLabels = e.target.checked;
        parcelLayer.changed();
    });
    document.getElementById('toggle-edge-labels')?.addEventListener('change', (e) => {
        showEdgeLabels = e.target.checked;
        edgeLabelLayer.setVisible(showEdgeLabels);
        edgeLabelLayer.changed();
    });
    document.getElementById('toggle-snap')?.addEventListener('change', (e) => {
        snapEnabled = e.target.checked;
        refreshSnapInteractions();
    });
    document.getElementById('edge-unit-select')?.addEventListener('change', (e) => {
        edgeUnit = e.target.value;
        if (workspace) renderVectorData();
    });

    function setText(id, txt) {
        const el = document.getElementById(id);
        if (el) el.textContent = txt;
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function showToast(message, type = 'success') {
        const host = document.getElementById('gis-toast-host');
        if (!host) return;
        const alert = document.createElement('div');
        alert.className = `alert alert-${type} alert-dismissible fade show py-2 px-3 shadow-sm mb-2 small`;
        alert.innerHTML = `${escapeHtml(message)}<button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>`;
        host.appendChild(alert);
        setTimeout(() => alert.remove(), 5500);
    }

    // Boot
    setActiveTool('select');
    loadWorkspace(true);
}
