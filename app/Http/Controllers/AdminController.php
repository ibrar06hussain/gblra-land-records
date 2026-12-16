<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\MeasurementStandard;
use App\Models\User;
use App\Services\AuditService;
use App\Services\MeasurementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {}

    public function users(): View
    {
        $users = User::orderBy('role')->orderBy('name')->get();

        return view('admin.users', compact('users'));
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'max:80', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'role' => ['required', Rule::in([User::ROLE_ADMINISTRATOR, User::ROLE_SURVEY_OPERATOR])],
            'designation' => ['nullable', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'role' => $data['role'],
            'designation' => $data['designation'] ?? null,
            'is_active' => true,
            'password' => Hash::make($data['password']),
        ]);

        $this->auditService->log('user.created', "Created user {$user->username} ({$user->role})", $user);

        return back()->with('status', "User {$user->username} created.");
    }

    public function toggleUserStatus(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['user' => 'You cannot deactivate your own active administrator account.']);
        }

        $user->update(['is_active' => ! $user->is_active]);
        $state = $user->is_active ? 'activated' : 'deactivated';
        $this->auditService->log('user.status_changed', "Account {$user->username} {$state}", $user);

        return back()->with('status', "Account {$user->username} has been {$state}.");
    }

    public function standards(): View
    {
        $standards = MeasurementStandard::orderByDesc('is_default')->orderBy('code')->get();

        return view('admin.standards', compact('standards'));
    }

    public function storeStandard(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', 'unique:measurement_standards,code'],
            'name' => ['required', 'string', 'max:160'],
            'version' => ['required', 'string', 'max:30'],
            'karam_feet' => ['required', 'numeric', 'min:1', 'max:20'],
            'sq_karam_per_sarsahi' => ['required', 'numeric', 'min:0.1', 'max:20'],
            'sarsahi_per_marla' => ['required', 'numeric', 'min:1', 'max:50'],
            'marla_per_kanal' => ['required', 'numeric', 'min:1', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $karamFeet = (float) $data['karam_feet'];
        $karamMeters = $karamFeet * MeasurementService::METERS_PER_FOOT;
        $sqFeetPerSqKaram = $karamFeet * $karamFeet;
        $sqKaramPerSarsahi = (float) $data['sq_karam_per_sarsahi'];
        $sarsahiPerMarla = (float) $data['sarsahi_per_marla'];
        $marlaPerKanal = (float) $data['marla_per_kanal'];

        $sqMetersPerSarsahi = ($karamMeters * $karamMeters) * $sqKaramPerSarsahi;
        $sqMetersPerMarla = $sqMetersPerSarsahi * $sarsahiPerMarla;
        $sqMetersPerKanal = $sqMetersPerMarla * $marlaPerKanal;

        if (! empty($data['is_default'])) {
            MeasurementStandard::query()->update(['is_default' => false]);
        }

        $standard = MeasurementStandard::create([
            'code' => strtoupper(trim($data['code'])),
            'name' => $data['name'],
            'version' => $data['version'],
            'karam_feet' => $karamFeet,
            'feet_per_meter' => 1 / MeasurementService::METERS_PER_FOOT,
            'karam_meters' => $karamMeters,
            'sq_feet_per_sq_karam' => $sqFeetPerSqKaram,
            'sq_karam_per_sarsahi' => $sqKaramPerSarsahi,
            'sarsahi_per_marla' => $sarsahiPerMarla,
            'marla_per_kanal' => $marlaPerKanal,
            'sq_meters_per_sarsahi' => $sqMetersPerSarsahi,
            'sq_meters_per_marla' => $sqMetersPerMarla,
            'sq_meters_per_kanal' => $sqMetersPerKanal,
            'is_default' => ! empty($data['is_default']),
            'is_active' => true,
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        $this->auditService->log('standard.created', "Created measurement standard {$standard->code} v{$standard->version}", $standard);

        return back()->with('status', "Measurement standard {$standard->code} saved.");
    }

    public function auditLog(Request $request): View
    {
        $query = AuditEvent::with('user')->latest('created_at');

        if ($eventType = $request->query('event_type')) {
            $query->where('event_type', $eventType);
        }

        $events = $query->paginate(30)->withQueryString();
        $eventTypes = AuditEvent::query()->select('event_type')->distinct()->orderBy('event_type')->pluck('event_type');

        return view('admin.audit', compact('events', 'eventTypes'));
    }

    public function backups(): View
    {
        $disk = Storage::disk(config('lrmis.storage.private_disk', 'lrmis_private'));
        $dir = config('lrmis.backup.directory', 'backups');
        $files = [];

        if ($disk->exists($dir)) {
            foreach ($disk->files($dir) as $file) {
                $files[] = [
                    'name' => basename($file),
                    'path' => $file,
                    'size' => $disk->size($file),
                    'modified' => date('Y-m-d H:i:s', $disk->lastModified($file)),
                ];
            }
        }

        return view('admin.backups', [
            'files' => collect($files)->sortByDesc('modified')->values(),
            'dbConfig' => config('database.connections.'.config('database.default')),
        ]);
    }
}
