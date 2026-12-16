@extends('layouts.app')

@section('title', 'Users & Roles')

@section('content')
<h3 class="fw-bold mb-3">User &amp; Role Management (Administrator Only)</h3>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-bold">Create Pilot Account</div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.users.store') }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Full Name *</label>
                        <input type="text" name="name" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Username *</label>
                        <input type="text" name="username" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Email *</label>
                        <input type="email" name="email" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Role *</label>
                        <select name="role" class="form-select form-select-sm" required>
                            <option value="survey_operator">Survey Operator (Patwari)</option>
                            <option value="administrator">Administrator</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Designation</label>
                        <input type="text" name="designation" class="form-control form-control-sm" placeholder="e.g., Patwari Halqa Minimarg">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-0">Password (min 8 chars) *</label>
                        <input type="password" name="password" class="form-control form-control-sm" minlength="8" required>
                    </div>
                    <button type="submit" class="btn btn-gb w-100">Create User</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white fw-bold">Registered Users ({{ $users->count() }})</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Name &amp; Designation</th>
                            <th>Username / Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $u)
                            <tr>
                                <td>
                                    <div class="fw-bold">{{ $u->name }}</div>
                                    <div class="small text-muted">{{ $u->designation ?: '—' }}</div>
                                </td>
                                <td class="small"><code>{{ $u->username }}</code><br>{{ $u->email }}</td>
                                <td><span class="badge {{ $u->isAdministrator() ? 'bg-dark' : 'bg-primary' }}">{{ $u->roleLabel() }}</span></td>
                                <td><span class="badge {{ $u->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $u->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td class="text-end">
                                    @if($u->id !== auth()->id())
                                        <form method="POST" action="{{ route('admin.users.toggle', $u) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-secondary">{{ $u->is_active ? 'Deactivate' : 'Activate' }}</button>
                                        </form>
                                    @else
                                        <span class="text-muted small">Current user</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
