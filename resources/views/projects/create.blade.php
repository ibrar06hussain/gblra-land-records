@extends('layouts.app')

@section('title', 'Register Survey Project')

@section('content')
<div class="mb-3">
    <a href="{{ route('projects.index') }}" class="text-decoration-none small"><i class="bi bi-arrow-left me-1"></i>Back to Survey Projects</a>
    <h3 class="fw-bold mt-1">Register New Survey Project</h3>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ route('projects.store') }}">
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Project Code *</label>
                    <input type="text" name="project_code" class="form-control" value="{{ old('project_code', 'GB-AST-MMG-'.date('Y').'-002') }}" required>
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-semibold">Project Title *</label>
                    <input type="text" name="title" class="form-control" value="{{ old('title', 'Minimarg Common Land Pilot Survey') }}" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">District *</label>
                    <input type="text" name="district" class="form-control" value="{{ old('district', 'Astore') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Tehsil *</label>
                    <input type="text" name="tehsil" class="form-control" value="{{ old('tehsil', 'Astore') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Mouza *</label>
                    <input type="text" name="mouza" class="form-control" value="{{ old('mouza', 'Minimarg') }}" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Patwar Circle</label>
                    <input type="text" name="patwar_circle" class="form-control" value="{{ old('patwar_circle', 'Minimarg') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Khasra / Block Reference</label>
                    <input type="text" name="khasra_block" class="form-control" value="{{ old('khasra_block') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Approximate Target Area (Kanals)</label>
                    <input type="number" step="0.01" name="target_area_kanals" class="form-control" value="{{ old('target_area_kanals', '60') }}">
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Projected Metric CRS (UTM SRID) *</label>
                    <select name="metric_srid" class="form-select" required>
                        <option value="32643" {{ old('metric_srid', 32643) == 32643 ? 'selected' : '' }}>EPSG:32643 — WGS 84 / UTM Zone 43N (Astore / Minimarg / Gilgit)</option>
                        <option value="32642" {{ old('metric_srid') == 32642 ? 'selected' : '' }}>EPSG:32642 — WGS 84 / UTM Zone 42N (Western GB)</option>
                        <option value="32644" {{ old('metric_srid') == 32644 ? 'selected' : '' }}>EPSG:32644 — WGS 84 / UTM Zone 44N (Eastern Baltistan)</option>
                    </select>
                    <div class="form-text">Official areas are always calculated in UTM metres, never Web Mercator.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Measurement Standard *</label>
                    <select name="measurement_standard_id" class="form-select" required>
                        @foreach($standards as $std)
                            <option value="{{ $std->id }}" {{ old('measurement_standard_id') == $std->id ? 'selected' : '' }}>
                                {{ $std->code }} v{{ $std->version }} — {{ $std->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Survey Status *</label>
                    <select name="status" class="form-select" required>
                        @foreach($statuses as $k => $lbl)
                            <option value="{{ $k }}" {{ old('status', 'draft') === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Survey Date</label>
                    <input type="date" name="survey_date" class="form-control" value="{{ old('survey_date', date('Y-m-d')) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Surveyor (Patwari) Name</label>
                    <input type="text" name="surveyor_name" class="form-control" value="{{ old('surveyor_name', auth()->user()->name) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Verifying Officer (Girdawar / Tehsildar)</label>
                    <input type="text" name="verifier_name" class="form-control" value="{{ old('verifier_name') }}">
                </div>

                <div class="col-12">
                    <label class="form-label fw-semibold">Remarks / Provenance Notes</label>
                    <textarea name="remarks" rows="3" class="form-control">{{ old('remarks') }}</textarea>
                </div>
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-gb btn-lg"><i class="bi bi-check-lg me-1"></i>Register Survey Project</button>
                <a href="{{ route('projects.index') }}" class="btn btn-outline-secondary btn-lg">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection
