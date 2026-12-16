<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign In — {{ config('lrmis.app_title') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100" style="background: linear-gradient(160deg, #0f3524 0%, #1d573c 55%, #e8efeb 55.2%, #f4f6f5 100%);">
    <div class="container" style="max-width: 460px;">
        <div class="card shadow border-0">
            <div class="card-header text-white text-center py-4" style="background-color: #14452f;">
                <div class="fs-2 mb-1"><i class="bi bi-map-fill"></i></div>
                <h4 class="mb-0 fw-bold">{{ config('lrmis.app_title') }}</h4>
                <div class="small text-white-50 mt-1">{{ config('lrmis.department_name') }}</div>
            </div>
            <div class="card-body p-4">
                <div class="alert alert-warning py-2 small mb-3">
                    <strong>Internal Government Pilot Only:</strong> Minimarg, District Astore Cadastral Survey Pilot. All records are provisional drafts.
                </div>

                @if(session('status'))
                    <div class="alert alert-success py-2 small">{{ session('status') }}</div>
                @endif

                @if($errors->any())
                    <div class="alert alert-danger py-2 small">
                        @foreach($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('login.submit') }}">
                    @csrf
                    <div class="mb-3">
                        <label for="login" class="form-label fw-semibold">Username or Email</label>
                        <input id="login" type="text" name="login" value="{{ old('login') }}" class="form-control form-control-lg" placeholder="e.g., patwari or admin" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label fw-semibold">Password</label>
                        <input id="password" type="password" name="password" class="form-control form-control-lg" required>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember">
                        <label class="form-check-label small" for="remember">Keep me signed in on this workstation</label>
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-gb btn-lg">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Sign In
                        </button>
                    </div>
                </form>
            </div>
            <div class="card-footer bg-light text-muted small text-center py-2">
                {{ config('lrmis.government_name') }} · Local Server Storage · No External Cloud Processing
            </div>
        </div>
    </div>
</body>
</html>
