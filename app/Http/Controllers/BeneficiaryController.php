<?php

namespace App\Http\Controllers;

use App\Models\Beneficiary;
use App\Models\Parcel;
use App\Models\ParcelBeneficiary;
use App\Models\SurveyProject;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BeneficiaryController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {}

    public function index(SurveyProject $project): View
    {
        $beneficiaries = $project->beneficiaries()->with('allocations.parcel')->orderBy('full_name')->get();
        $childParcels = $project->childParcels()->with('allocations.beneficiary')->orderBy('parcel_number')->get();

        return view('beneficiaries.index', [
            'project' => $project,
            'beneficiaries' => $beneficiaries,
            'childParcels' => $childParcels,
            'allocationStatuses' => ParcelBeneficiary::ALLOCATION_STATUSES,
        ]);
    }

    public function store(Request $request, SurveyProject $project): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:160'],
            'father_or_husband_name' => ['required', 'string', 'max:160'],
            'cnic' => ['nullable', 'string', 'max:30'],
            'household_number' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:40'],
            'village_mohalla' => ['nullable', 'string', 'max:120'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $data['survey_project_id'] = $project->id;
        $data['created_by'] = $request->user()->id;

        $beneficiary = Beneficiary::create($data);

        $this->auditService->log(
            'beneficiary.created',
            "Registered proposed beneficiary '{$beneficiary->full_name}' in project {$project->project_code}",
            $beneficiary,
            null,
            $beneficiary->only(['full_name', 'father_or_husband_name', 'cnic', 'household_number'])
        );

        return back()->with('status', "Proposed beneficiary '{$beneficiary->full_name}' registered.");
    }

    public function destroy(Beneficiary $beneficiary): RedirectResponse
    {
        $name = $beneficiary->full_name;
        $beneficiary->delete();

        $this->auditService->log('beneficiary.deleted', "Deleted proposed beneficiary '{$name}'");

        return back()->with('status', "Proposed beneficiary '{$name}' removed.");
    }

    /**
     * Associate a proposed beneficiary with a child parcel as a PROVISIONAL allocation only.
     * NEVER establishes legal ownership.
     */
    public function assignToParcel(Request $request, Parcel $parcel): RedirectResponse
    {
        if ($parcel->isParent()) {
            return back()->withErrors(['parcel' => 'Provisional beneficiaries can only be associated with child plots, not the parent common land boundary.']);
        }

        $data = $request->validate([
            'beneficiary_id' => ['required', 'uuid', 'exists:beneficiaries,id'],
            'share_numerator' => ['required', 'numeric', 'gt:0', 'max:10000'],
            'share_denominator' => ['required', 'numeric', 'gt:0', 'max:10000'],
            'allocation_status' => ['required', Rule::in(array_keys(ParcelBeneficiary::ALLOCATION_STATUSES))],
            'allocated_at' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $beneficiary = Beneficiary::where('id', $data['beneficiary_id'])
            ->where('survey_project_id', $parcel->survey_project_id)
            ->firstOrFail();

        if ((float) $data['share_numerator'] > (float) $data['share_denominator']) {
            return back()->withErrors(['share_numerator' => 'Share numerator cannot exceed denominator.'])->withInput();
        }

        $sharePct = round(((float) $data['share_numerator'] / (float) $data['share_denominator']) * 100.0, 4);

        $existingOtherPct = (float) ParcelBeneficiary::where('parcel_id', $parcel->id)
            ->where('beneficiary_id', '!=', $beneficiary->id)
            ->sum('share_percentage');

        if (($existingOtherPct + $sharePct) > 100.01) {
            return back()->withErrors([
                'share_numerator' => sprintf(
                    'Total provisional entitlement shares for parcel %s would exceed 100%% (existing %.2f%% + new %.2f%%).',
                    $parcel->parcel_number,
                    $existingOtherPct,
                    $sharePct
                ),
            ])->withInput();
        }

        $allocation = ParcelBeneficiary::updateOrCreate(
            [
                'parcel_id' => $parcel->id,
                'beneficiary_id' => $beneficiary->id,
            ],
            [
                'share_numerator' => (float) $data['share_numerator'],
                'share_denominator' => (float) $data['share_denominator'],
                'share_percentage' => $sharePct,
                'allocation_status' => $data['allocation_status'],
                'is_legal_ownership' => false, // Always provisional in pilot
                'allocated_at' => $data['allocated_at'] ?? now()->toDateString(),
                'remarks' => $data['remarks'] ?? null,
                'recorded_by' => $request->user()->id,
            ]
        );

        if (! $parcel->has_overlap && in_array($parcel->survey_status, ['draft', 'field_measured', 'verified_draft'], true)) {
            $parcel->update(['survey_status' => 'provisional_allocated', 'updated_by' => $request->user()->id]);
        }

        $this->auditService->log(
            'beneficiary.allocated_provisional',
            "Assigned provisional share {$allocation->shareFractionLabel()} ({$sharePct}%) on parcel {$parcel->parcel_number} to {$beneficiary->full_name} (NON-LEGAL PILOT RECORD)",
            $allocation,
            null,
            [
                'parcel_number' => $parcel->parcel_number,
                'beneficiary' => $beneficiary->full_name,
                'share_percentage' => $sharePct,
                'allocation_status' => $allocation->allocation_status,
                'is_legal_ownership' => false,
            ]
        );

        return back()->with('status', "Provisional share assigned to {$beneficiary->full_name} on parcel {$parcel->parcel_number} (provisional pilot entry — does not confer legal title).");
    }

    public function removeAllocation(ParcelBeneficiary $allocation): RedirectResponse
    {
        $parcelNumber = $allocation->parcel?->parcel_number ?? 'Unknown';
        $benName = $allocation->beneficiary?->full_name ?? 'Unknown';
        $allocation->delete();

        $this->auditService->log(
            'beneficiary.allocation_removed',
            "Removed provisional allocation for {$benName} on parcel {$parcelNumber}"
        );

        return back()->with('status', 'Provisional beneficiary allocation removed.');
    }
}
