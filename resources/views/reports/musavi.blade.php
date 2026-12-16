<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Draft Digital Musavi — {{ $musavi['project']->project_code }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page {
            size: {{ $musavi['paper']['css_size'] }};
            margin: 8mm;
        }
        body {
            background: #dce2df;
            color: #111;
            font-family: Arial, Helvetica, sans-serif;
        }
        .musavi-sheet {
            width: {{ $musavi['paper']['page_w_mm'] - 16 }}mm;
            min-height: {{ $musavi['paper']['page_h_mm'] - 16 }}mm;
            margin: 12px auto;
            background: #ffffff;
            border: 1.5pt solid #14452f;
            padding: 4mm;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.15);
            position: relative;
            box-sizing: border-box;
        }
        .musavi-header {
            border-bottom: 1.2pt solid #14452f;
            padding-bottom: 2mm;
            margin-bottom: 2.5mm;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .musavi-map-frame {
            border: 1pt solid #1c2420;
            position: relative;
            display: inline-block;
            background: #fcfdfc;
            overflow: hidden;
        }
        .musavi-footer-grid {
            display: grid;
            grid-template-columns: 1.3fr 1fr 1.2fr;
            gap: 3mm;
            margin-top: 2.5mm;
            font-size: 7.5pt;
        }
        .musavi-box {
            border: 0.75pt solid #555;
            padding: 2mm;
        }
        .sig-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 4mm;
            margin-top: 2.5mm;
            font-size: 7.5pt;
        }
        .sig-cell {
            border-top: 0.7pt solid #333;
            padding-top: 1.2mm;
            margin-top: 7mm;
            text-align: center;
        }
        @media print {
            body { background: #ffffff !important; margin: 0; }
            .musavi-sheet { margin: 0; box-shadow: none; width: auto; min-height: auto; }
        }
    </style>
</head>
<body>
<!-- Print Controls (Hidden when printing) -->
<div class="bg-dark text-white py-2 px-3 no-print">
    <form method="GET" action="{{ route('reports.musavi', $musavi['project']) }}" class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('reports.hub', $musavi['project']) }}" class="btn btn-sm btn-outline-light">Back</a>
            <select name="paper" class="form-select form-select-sm" style="width: 210px;">
                @foreach($paperSpecs as $k => $spec)
                    <option value="{{ $k }}" {{ $musavi['paper_key'] === $k ? 'selected' : '' }}>{{ $spec['label'] }}</option>
                @endforeach
            </select>
            <select name="scale" class="form-select form-select-sm" style="width: 155px;">
                <option value="">Auto (1 : {{ number_format($musavi['recommended_scale']) }})</option>
                @foreach($standardScales as $sc)
                    <option value="{{ $sc }}" {{ $musavi['scale_denominator'] === $sc ? 'selected' : '' }}>1 : {{ number_format($sc) }}</option>
                @endforeach
            </select>
            <select name="unit" class="form-select form-select-sm" style="width: 115px;">
                <option value="karam" {{ $musavi['length_unit'] === 'karam' ? 'selected' : '' }}>Edges: Karam</option>
                <option value="meters" {{ $musavi['length_unit'] === 'meters' ? 'selected' : '' }}>Edges: Metres</option>
                <option value="feet" {{ $musavi['length_unit'] === 'feet' ? 'selected' : '' }}>Edges: Feet</option>
            </select>
            <button type="submit" class="btn btn-sm btn-warning fw-semibold">Update Layout</button>
        </div>
        <div class="d-flex align-items-center gap-2">
            @if($musavi['fits_page'])
                <span class="badge bg-success">Scale Verified: Full Extent Fits {{ $musavi['paper']['label'] }}</span>
            @else
                <span class="badge bg-danger">Warning: Extent exceeds page at {{ $musavi['scale_label'] }} (Recommended: 1 : {{ number_format($musavi['recommended_scale']) }})</span>
            @endif
            <button type="button" onclick="window.print()" class="btn btn-sm btn-success fw-semibold">
                <i class="bi bi-printer me-1"></i>Print at 100% Scale (No Fit-to-Page)
            </button>
        </div>
    </form>
</div>

<div class="musavi-sheet">
    <!-- Government & Jurisdiction Header -->
    <div class="musavi-header">
        <div>
            <div style="font-size: 8.5pt; font-weight: 700; color: #14452f; text-transform: uppercase;">
                {{ config('lrmis.government_name') }} — {{ config('lrmis.department_name') }}
            </div>
            <div style="font-size: 13pt; font-weight: 800; letter-spacing: 0.4px;">
                DIGITAL CADASTRAL MUSAVI (DRAFT / PROVISIONAL PILOT SHEET)
            </div>
            <div style="font-size: 8pt;">
                <strong>District:</strong> {{ $musavi['project']->district }} &nbsp;|&nbsp;
                <strong>Tehsil:</strong> {{ $musavi['project']->tehsil }} &nbsp;|&nbsp;
                <strong>Mouza:</strong> {{ $musavi['project']->mouza }} &nbsp;|&nbsp;
                <strong>Patwar Circle:</strong> {{ $musavi['project']->patwar_circle ?: '—' }}
            </div>
        </div>
        <div style="text-align: right; font-size: 8pt;">
            <div><strong>Survey Ref:</strong> {{ $musavi['project']->project_code }}</div>
            <div><strong>Survey Date:</strong> {{ optional($musavi['project']->survey_date)->format('d M Y') ?? date('d M Y') }}</div>
            <div><strong>CRS:</strong> EPSG:{{ $musavi['metric_srid'] }} (UTM) &nbsp;|&nbsp; <strong>Scale:</strong> {{ $musavi['scale_label'] }}</div>
            <div><strong>Standard:</strong> {{ $musavi['standard']->code }} (1 Karam = {{ $musavi['standard']->karam_feet }} ft)</div>
        </div>
    </div>

    <!-- True-Scale SVG Map Frame (width & height in physical millimetres!) -->
    <div style="text-align: center;">
        <div class="musavi-map-frame">
            <svg width="{{ $musavi['paper']['map_w_mm'] }}mm"
                 height="{{ $musavi['paper']['map_h_mm'] }}mm"
                 viewBox="0 0 {{ $musavi['paper']['map_w_mm'] }} {{ $musavi['paper']['map_h_mm'] }}"
                 xmlns="http://www.w3.org/2000/svg">

                <!-- Subtle coordinate grid lines every 25mm on paper -->
                @for($gx = 25; $gx < $musavi['paper']['map_w_mm']; $gx += 25)
                    <line x1="{{ $gx }}" y1="0" x2="{{ $gx }}" y2="{{ $musavi['paper']['map_h_mm'] }}" stroke="#e5ece8" stroke-width="0.2" />
                @endfor
                @for($gy = 25; $gy < $musavi['paper']['map_h_mm']; $gy += 25)
                    <line x1="0" y1="{{ $gy }}" x2="{{ $musavi['paper']['map_w_mm'] }}" y2="{{ $gy }}" stroke="#e5ece8" stroke-width="0.2" />
                @endfor

                <!-- Diagonal DRAFT Watermark -->
                <g transform="translate({{ $musavi['paper']['map_w_mm'] / 2 }}, {{ $musavi['paper']['map_h_mm'] / 2 }}) rotate(-24)">
                    <text x="0" y="0" text-anchor="middle" fill="rgba(185, 28, 28, 0.11)" font-size="14" font-weight="bold" letter-spacing="2">
                        DRAFT MUSAVI — PROVISIONAL PILOT
                    </text>
                    <text x="0" y="10" text-anchor="middle" fill="rgba(185, 28, 28, 0.10)" font-size="7" font-weight="bold">
                        NOT A LEGAL RECORD OF RIGHTS
                    </text>
                </g>

                <!-- Parcels -->
                @foreach($musavi['svg_parcels'] as $sp)
                    @php
                        $isParent = $sp['parcel_type'] === 'parent_common_land';
                        $fill = $isParent ? 'none' : ($sp['has_overlap'] ? 'rgba(220,38,38,0.18)' : 'rgba(20,69,47,0.08)');
                        $stroke = $isParent ? '#b91c1c' : ($sp['has_overlap'] ? '#dc2626' : '#14452f');
                        $strokeW = $isParent ? '0.65' : '0.35';
                        $dash = $isParent ? '3,1.5' : '';
                    @endphp
                    <polygon points="{{ $sp['points_attr'] }}"
                             fill="{{ $fill }}"
                             stroke="{{ $stroke }}"
                             stroke-width="{{ $strokeW }}"
                             @if($dash) stroke-dasharray="{{ $dash }}" @endif />

                    <!-- Boundary dimension labels on edges -->
                    @foreach($sp['edge_labels'] as $edge)
                        @if($edge['paper_len_mm'] >= 8)
                            <text x="{{ $edge['x'] }}" y="{{ $edge['y'] }}"
                                  text-anchor="middle"
                                  dominant-baseline="central"
                                  font-size="{{ $isParent ? '2.4' : '2.0' }}"
                                  fill="{{ $isParent ? '#991b1b' : '#1f2937' }}"
                                  stroke="#ffffff"
                                  stroke-width="0.45"
                                  paint-order="stroke"
                                  transform="rotate({{ $edge['angle'] }} {{ $edge['x'] }} {{ $edge['y'] }})">
                                {{ $edge['text'] }}
                            </text>
                        @endif
                    @endforeach

                    <!-- Parcel Identifier & Traditional Area Label -->
                    @if(!$isParent)
                        <text x="{{ $sp['centroid_x'] }}" y="{{ $sp['centroid_y'] - 1.3 }}"
                              text-anchor="middle" font-size="2.7" font-weight="bold" fill="#0d3020"
                              stroke="#ffffff" stroke-width="0.5" paint-order="stroke">
                            {{ $sp['parcel_number'] }}
                        </text>
                        <text x="{{ $sp['centroid_x'] }}" y="{{ $sp['centroid_y'] + 1.8 }}"
                              text-anchor="middle" font-size="2.2" fill="#14452f"
                              stroke="#ffffff" stroke-width="0.45" paint-order="stroke">
                            {{ $sp['traditional_area'] }}
                        </text>
                    @else
                        <text x="4" y="6" font-size="2.8" font-weight="bold" fill="#991b1b">
                            Parent Boundary: {{ $sp['parcel_number'] }} ({{ $sp['traditional_area'] }})
                        </text>
                    @endif
                @endforeach

                <!-- Boundary Points (Burji) -->
                @foreach($musavi['svg_points'] as $pt)
                    <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="0.9" fill="#0d6efd" stroke="#ffffff" stroke-width="0.25" />
                    <text x="{{ $pt['x'] + 1.4 }}" y="{{ $pt['y'] - 1.0 }}" font-size="2.1" font-weight="bold" fill="#0d3b66">{{ $pt['code'] }}</text>
                @endforeach

                <!-- North Arrow (Top Right of Map Frame) -->
                @php $nx = $musavi['paper']['map_w_mm'] - 12; $ny = 14; @endphp
                <g transform="translate({{ $nx }}, {{ $ny }})">
                    <circle cx="0" cy="0" r="8" fill="rgba(255,255,255,0.9)" stroke="#14452f" stroke-width="0.35" />
                    <polygon points="0,-6.5 -2.2,2.5 0,0.8 2.2,2.5" fill="#14452f" />
                    <text x="0" y="6.3" text-anchor="middle" font-size="3" font-weight="bold" fill="#14452f">N</text>
                </g>

                <!-- Calibrated Graphical Scale Bar (Bottom Left of Map Frame) -->
                @php
                    $sbX = 6;
                    $sbY = $musavi['paper']['map_h_mm'] - 10;
                    $sbW = $musavi['scale_bar']['width_mm'];
                @endphp
                <g transform="translate({{ $sbX }}, {{ $sbY }})">
                    <rect x="-2" y="-5" width="{{ $sbW + 18 }}" height="12" fill="rgba(255,255,255,0.92)" stroke="#555" stroke-width="0.25" />
                    <rect x="0" y="0" width="{{ $sbW / 2 }}" height="2.2" fill="#14452f" stroke="#14452f" stroke-width="0.25" />
                    <rect x="{{ $sbW / 2 }}" y="0" width="{{ $sbW / 2 }}" height="2.2" fill="#ffffff" stroke="#14452f" stroke-width="0.25" />
                    <text x="0" y="-1.4" font-size="2.2" fill="#111">0</text>
                    <text x="{{ $sbW / 2 }}" y="-1.4" text-anchor="middle" font-size="2.2" fill="#111">{{ $musavi['scale_bar']['meters'] / 2 }}m</text>
                    <text x="{{ $sbW }}" y="-1.4" text-anchor="middle" font-size="2.2" fill="#111">{{ $musavi['scale_bar']['meters'] }}m</text>
                    <text x="0" y="5.2" font-size="2.0" fill="#333">
                        Scale {{ $musavi['scale_label'] }} (1 cm = {{ $musavi['cm_to_meters'] }} m · {{ $musavi['scale_bar']['meters'] }}m = {{ $musavi['scale_bar']['karam'] }} Karam)
                    </text>
                </g>
            </svg>
        </div>
    </div>

    <!-- Legend, Scale Verification & Verification Signatures -->
    <div class="musavi-footer-grid">
        <div class="musavi-box">
            <strong>LEGEND</strong>
            <div class="mt-1">
                <span style="display:inline-block;width:14px;border-top:2px dashed #b91c1c;vertical-align:middle;"></span> Parent Common Land Boundary &nbsp;&nbsp;
                <span style="display:inline-block;width:12px;height:8px;background:rgba(20,69,47,0.12);border:1px solid #14452f;vertical-align:middle;"></span> Child Cadastral Parcel
            </div>
            <div class="mt-1">
                <span style="display:inline-block;width:12px;height:8px;background:rgba(220,38,38,0.2);border:1px solid #dc2626;vertical-align:middle;"></span> Overlap / Issue &nbsp;&nbsp;
                <span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:#0d6efd;vertical-align:middle;"></span> Boundary Pillar (Burji)
            </div>
        </div>

        <div class="musavi-box">
            <strong>SCALE &amp; PROJECTION VERIFICATION</strong>
            <div>Paper: {{ $musavi['paper']['label'] }} ({{ $musavi['paper']['map_w_mm'] }} × {{ $musavi['paper']['map_h_mm'] }} mm map)</div>
            <div>Frame Span: {{ $musavi['frame_ground_width_m'] }} m × {{ $musavi['frame_ground_height_m'] }} m (Data: {{ $musavi['extent_width_m'] }} × {{ $musavi['extent_height_m'] }} m)</div>
            <div>Status: <strong>{{ $musavi['fits_page'] ? 'Scale Verified — Fits Frame' : 'Clipped — Increase Scale Denominator' }}</strong></div>
        </div>

        <div class="musavi-box">
            <strong>LEGAL NOTICE (PILOT EDITION)</strong>
            <div>{{ $musavi['disclaimer'] }}</div>
        </div>
    </div>

    <div class="sig-row">
        <div class="sig-cell">
            <strong>Prepared By (Patwari / Surveyor)</strong><br>
            {{ $musavi['project']->surveyor_name ?: '____________________________' }}
        </div>
        <div class="sig-cell">
            <strong>Checked By (Girdawar Qanoongo)</strong><br>
            {{ $musavi['project']->verifier_name ?: '____________________________' }}
        </div>
        <div class="sig-cell">
            <strong>Countersigned (Tehsildar / Settlement Officer)</strong><br>
            Date: ____ / ____ / 202__
        </div>
    </div>
</div>
</body>
</html>
