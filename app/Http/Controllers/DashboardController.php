<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Beneficiary;
use App\Models\Parcel;
use App\Models\SurveyProject;
use App\Services\MeasurementService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(MeasurementService $measurementService): View
    {
        $projects = SurveyProject::with('measurementStandard')
            ->withCount([
                'parcels',
                'childParcels',
                'orthomosaics',
                'beneficiaries',
            ])
            ->latest()
            ->get();

        $totalChildParcels = Parcel::where('parcel_type', Parcel::TYPE_CHILD)->count();
        $overlapParcels = Parcel::where('parcel_type', Parcel::TYPE_CHILD)->where('has_overlap', true)->count();
        $totalBeneficiaries = Beneficiary::count();
        $recentAudits = AuditEvent::with('user')->latest('created_at')->limit(8)->get();

        return view('dashboard', [
            'projects' => $projects,
            'stats' => [
                'projects' => $projects->count(),
                'child_parcels' => $totalChildParcels,
                'overlaps' => $overlapParcels,
                'beneficiaries' => $totalBeneficiaries,
                'postgis_active' => $measurementService->isPostGisConnection(),
            ],
            'recentAudits' => $recentAudits,
        ]);
    }
}
