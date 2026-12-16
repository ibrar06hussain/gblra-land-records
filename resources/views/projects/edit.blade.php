@extends('layouts.app')

@section('title', 'Edit Project '.$project->project_code)

@section('content')
<div class="mb-3">
    <a href="{{ route('projects.show', $project) }}" class="text-decoration-none small"><i class="bi bi-arrow-left me-1"></i>Back to {{ $project->project_code }}</a>
    <h3 class="fw-bold mt-1">Edit Survey Project — {{ $project->project_code }}</h3>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ route('projects.update', $project) }}">
            @csrf
            @method('PUT')
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Project Code *</label>
                    <input type="text" name="project_code" class="form-control" value="{{ old('project_code', $project->project_code) }}" required>
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-semibold">Project Title *</label>
                    <input type="text" name="title" class="form-control" value="{{ old('title', $project->title) }}" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">District *</label>
                    <input type="text" name="district" class="form-control" value="{{ old('district', $project->district) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Tehsil *</label>
                    <input type="text" name="tehsil" class="form-control" value="{{ old('tehsil', $project->tehsil) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Mouza *</label>
                    <input type="text" name="mouza" class="form-control" value="{{ old('mouza', $project->mouza) }}" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Patwar Circle</label>
                    <input type="text" name="patwar_circle" class="form-control" value="{{ old('patwar_circle', $project->patwar_circle) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Khasra / Block</label>
                    <input type="text" name="khasra_block" class="form-control" value="{{ old('khasra_block', $project->khasra_block) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Target Area (Kanals)</label>
                    <input type="number" step="0.01" name="target_area_kanals" class="form-control" value="{{ old('target_area_kanals', $project->target_area_kanals) }}">
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Projected Metric CRS *</label>
                    <select name="metric_srid" class="form-select" required>
                        <option value="32643" {{ old('metric_srid', $project->metric_srid) == 32643 ? 'selected' : '' }}>EPSG:32643 (UTM 43N — Astore / Minimarg)</option>
                        <option value="32642" {{ old('metric_srid', $project->metric_srid) == 32642 ? 'selected' : '' }}>EPSG:32642 (UTM 42N)</option>
                        <option value="32644" {{ old('metric_srid', $project->metric_srid) == 32644 ? 'selected' : '' }}>EPSG:32644 (UTM 44N)</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Measurement Standard *</label>
                    <select name="measurement_standard_id" class="form-select" required>
                        @foreach($standards as $std)
                            <option value="{{ $std->id }}" {{ old('measurement_standard_id', $project->measurement_standard_id) == $std->id ? 'selected' : '' }}>
                                {{ $std->code }} v{{ $std->version }} — {{ $std->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Status *</label>
                    <select name="status" class="form-select" required>
                        @foreach($statuses as $k => $lbl)
                            <option value="{{ $k }}" {{ old('status', $project->status) === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Survey Date</label>
                    <input type="date" name="survey_date" class="form-control" value="{{ old('survey_date', optional($project->survey_date)->format('Y-m-d')) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Surveyor Name</label>
                    <input type="text" name="surveyor_name" class="form-control" value="{{ old('surveyor_name', $project->surveyor_name) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Verifier Name</label>
                    <input type="text" name="verifier_name" class="form-control" value="{{ old('verifier_name', $project->verifier_name) }}">
                </div>

                <div class="col-12">
                    <label class="form-label fw-semibold">Remarks</label>
                    <textarea name="remarks" rows="3" class="form-control">{{ old('remarks', $project->remarks) }}</textarea>
                </div>
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-gb">Save Changes</button>
                <a href="{{ route('projects.show', $project) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection
