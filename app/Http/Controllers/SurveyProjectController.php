<?php

namespace App\Http\Controllers;

use App\Models\MeasurementStandard;
use App\Models\SurveyProject;
use App\Services\AuditService;
use App\Services\CadastralSpatialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SurveyProjectController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly CadastralSpatialService $spatialService,
    ) {}

    public function index(): View
    {
        $projects = SurveyProject::with('measurementStandard')
            ->withCount(['childParcels', 'orthomosaics', 'beneficiaries'])
            ->latest()
            ->get();

        return view('projects.index', compact('projects'));
    }

    public function create(): View
    {
        $standards = MeasurementStandard::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get();
        if ($standards->isEmpty()) {
            $standards = collect([MeasurementStandard::getDefault()]);
        }

        return view('projects.create', [
            'standards' => $standards,
            'statuses' => SurveyProject::STATUSES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'project_code' => ['required', 'string', 'max:60', 'unique:survey_projects,project_code'],
            'title' => ['required', 'string', 'max:200'],
            'district' => ['required', 'string', 'max:100'],
            'tehsil' => ['required', 'string', 'max:100'],
            'mouza' => ['required', 'string', 'max:120'],
            'patwar_circle' => ['nullable', 'string', 'max:120'],
            'khasra_block' => ['nullable', 'string', 'max:120'],
            'target_area_kanals' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'metric_srid' => ['required', 'integer', 'min:32601', 'max:32760'],
            'measurement_standard_id' => ['required', 'uuid', 'exists:measurement_standards,id'],
            'survey_date' => ['nullable', 'date'],
            'surveyor_name' => ['nullable', 'string', 'max:150'],
            'verifier_name' => ['nullable', 'string', 'max:150'],
            'status' => ['required', Rule::in(array_keys(SurveyProject::STATUSES))],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['created_by'] = $request->user()->id;
        $project = SurveyProject::create($data);

        $this->auditService->log(
            'project.created',
            "Registered survey project {$project->project_code} ({$project->mouza}, District {$project->district})",
            $project,
            null,
            $project->only(['project_code', 'title', 'district', 'tehsil', 'mouza', 'metric_srid'])
        );

        return redirect()->route('projects.show', $project)
            ->with('status', "Survey project {$project->project_code} registered successfully.");
    }

    public function show(SurveyProject $project): View
    {
        $project->load([
            'measurementStandard',
            'orthomosaics.uploader',
            'parcels.allocations.beneficiary',
            'boundaryPoints',
            'beneficiaries',
        ]);

        $reconciliation = $this->spatialService->getProjectReconciliation($project);

        return view('projects.show', [
            'project' => $project,
            'reconciliation' => $reconciliation,
        ]);
    }

    public function edit(SurveyProject $project): View
    {
        $standards = MeasurementStandard::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get();

        return view('projects.edit', [
            'project' => $project,
            'standards' => $standards,
            'statuses' => SurveyProject::STATUSES,
        ]);
    }

    public function update(Request $request, SurveyProject $project): RedirectResponse
    {
        $data = $request->validate([
            'project_code' => ['required', 'string', 'max:60', Rule::unique('survey_projects', 'project_code')->ignore($project->id)],
            'title' => ['required', 'string', 'max:200'],
            'district' => ['required', 'string', 'max:100'],
            'tehsil' => ['required', 'string', 'max:100'],
            'mouza' => ['required', 'string', 'max:120'],
            'patwar_circle' => ['nullable', 'string', 'max:120'],
            'khasra_block' => ['nullable', 'string', 'max:120'],
            'target_area_kanals' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'metric_srid' => ['required', 'integer', 'min:32601', 'max:32760'],
            'measurement_standard_id' => ['required', 'uuid', 'exists:measurement_standards,id'],
            'survey_date' => ['nullable', 'date'],
            'surveyor_name' => ['nullable', 'string', 'max:150'],
            'verifier_name' => ['nullable', 'string', 'max:150'],
            'status' => ['required', Rule::in(array_keys(SurveyProject::STATUSES))],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $old = $project->only(array_keys($data));
        $project->update($data);

        $this->auditService->log(
            'project.updated',
            "Updated survey project {$project->project_code}",
            $project,
            $old,
            $project->only(array_keys($data))
        );

        return redirect()->route('projects.show', $project)
            ->with('status', 'Survey project details updated.');
    }
}
