<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('lrmis.app_title')) — {{ config('lrmis.app_title') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark navbar-gb no-print">
        <div class="container-fluid px-3">
            <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="{{ route('dashboard') }}">
                <i class="bi bi-map-fill"></i>
                <span>GB-LRMIS Pilot</span>
                <span class="badge bg-warning text-dark" style="font-size: 0.68rem;">PILOT</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNav">
                @auth
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
                            <i class="bi bi-speedometer2 me-1"></i>Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('projects.*') ? 'active' : '' }}" href="{{ route('projects.index') }}">
                            <i class="bi bi-folder2-open me-1"></i>Survey Projects
                        </a>
                    </li>
                    @if(auth()->user()->isAdministrator())
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle {{ request()->routeIs('admin.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-shield-lock me-1"></i>Administration
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="{{ route('admin.users') }}"><i class="bi bi-people me-2"></i>Users &amp; Roles</a></li>
                            <li><a class="dropdown-item" href="{{ route('admin.standards') }}"><i class="bi bi-rulers me-2"></i>Measurement Standards</a></li>
                            <li><a class="dropdown-item" href="{{ route('admin.audit') }}"><i class="bi bi-journal-check me-2"></i>Audit Events</a></li>
                            <li><a class="dropdown-item" href="{{ route('admin.backups') }}"><i class="bi bi-hdd-stack me-2"></i>Database Backup</a></li>
                        </ul>
                    </li>
                    @endif
                </ul>
                <div class="d-flex align-items-center gap-3 text-white small">
                    <div>
                        <div class="fw-semibold">{{ auth()->user()->name }}</div>
                        <div class="text-white-50" style="font-size: 0.74rem;">{{ auth()->user()->roleLabel() }}</div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-light">
                            <i class="bi bi-box-arrow-right me-1"></i>Sign Out
                        </button>
                    </form>
                </div>
                @endauth
            </div>
        </div>
    </nav>

    <div class="pilot-banner py-1 px-3 text-center no-print">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>
        {{ config('lrmis.pilot_disclaimer') }}
    </div>

    <main class="container-fluid px-3 px-md-4 py-3">
        @if(session('status'))
            <div class="alert alert-success alert-dismissible fade show no-print" role="alert">
                <i class="bi bi-check-circle-fill me-1"></i> {{ session('status') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show no-print" role="alert">
                <strong>Please review the following:</strong>
                <ul class="mb-0 mt-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>
