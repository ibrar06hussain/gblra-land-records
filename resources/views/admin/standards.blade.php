@extends('layouts.app')

@section('title', 'Measurement Standards')

@section('content')
<h3 class="fw-bold mb-3">Configurable &amp; Versioned Measurement Standards</h3>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-bold">Add Versioned Conversion Standard</div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.standards.store') }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Standard Code *</label>
                        <input type="text" name="code" class="form-control form-control-sm" placeholder="e.g., GB-STD-5.5FT-V2" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Name *</label>
                        <input type="text" name="name" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-0">Version *</label>
                            <input type="text" name="version" value="1.0" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-0">Karam Length (ft) *</label>
                            <input type="number" step="0.0001" name="karam_feet" value="5.5" class="form-control form-control-sm" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <label class="form-label small mb-0">Sq.Karam/Sarsahi</label>
                            <input type="number" step="0.01" name="sq_karam_per_sarsahi" value="1" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-0">Sarsahi/Marla</label>
                            <input type="number" step="0.01" name="sarsahi_per_marla" value="9" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-0">Marla/Kanal</label>
                            <input type="number" step="0.01" name="marla_per_kanal" value="20" class="form-control form-control-sm" required>
                        </div>
                    </div>
                    <div class="form-check mb-2">
                        <input type="checkbox" name="is_default" value="1" class="form-check-input" id="isDefaultChk">
                        <label class="form-check-label small" for="isDefaultChk">Set as system default standard</label>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small mb-0">Notes</label>
                        <textarea name="notes" rows="2" class="form-control form-control-sm"></textarea>
                    </div>
                    <button type="submit" class="btn btn-gb w-100">Save Standard</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white fw-bold">Active Standards</div>
            <div class="table-responsive">
                <table class="table table-sm small align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Code &amp; Ver.</th>
                            <th>Name</th>
                            <th>1 Karam</th>
                            <th>1 Sarsahi</th>
                            <th>1 Marla</th>
                            <th>1 Kanal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($standards as $std)
                            <tr>
                                <td>
                                    <strong>{{ $std->code }}</strong> v{{ $std->version }}
                                    @if($std->is_default)<br><span class="badge bg-success">Default</span>@endif
                                </td>
                                <td>{{ $std->name }}</td>
                                <td>{{ $std->karam_feet }} ft ({{ number_format($std->karam_meters, 4) }} m)</td>
                                <td>{{ number_format($std->sq_feet_per_sq_karam * $std->sq_karam_per_sarsahi, 2) }} sq ft<br>({{ number_format($std->sq_meters_per_sarsahi, 4) }} m²)</td>
                                <td>{{ number_format($std->sq_feet_per_sq_karam * $std->sq_karam_per_sarsahi * $std->sarsahi_per_marla, 2) }} sq ft<br>({{ number_format($std->sq_meters_per_marla, 4) }} m²)</td>
                                <td>{{ number_format($std->sq_feet_per_sq_karam * $std->sq_karam_per_sarsahi * $std->sarsahi_per_marla * $std->marla_per_kanal, 2) }} sq ft<br>({{ number_format($std->sq_meters_per_kanal, 4) }} m²)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
