@extends('layouts.app')

@section('title', 'Audit Events')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h3 class="fw-bold mb-0">Security &amp; Workflow Audit Log</h3>
    <form method="GET" class="d-flex gap-2">
        <select name="event_type" class="form-select form-select-sm" style="width: 240px;">
            <option value="">All Event Types</option>
            @foreach($eventTypes as $et)
                <option value="{{ $et }}" {{ request('event_type') === $et ? 'selected' : '' }}>{{ $et }}</option>
            @endforeach
        </select>
        <button class="btn btn-sm btn-gb">Filter</button>
    </form>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm table-striped small align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Timestamp</th>
                    <th>Event</th>
                    <th>User</th>
                    <th>Description</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
                @foreach($events as $ev)
                    <tr>
                        <td class="text-nowrap">{{ $ev->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td><span class="badge bg-light text-dark border">{{ $ev->event_type }}</span></td>
                        <td>{{ $ev->user?->name ?? 'System' }}</td>
                        <td>{{ $ev->description }}</td>
                        <td><code>{{ $ev->ip_address ?: '—' }}</code></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white">{{ $events->links() }}</div>
</div>
@endsection
