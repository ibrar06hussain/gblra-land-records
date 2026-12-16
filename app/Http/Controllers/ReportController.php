<?php

namespace App\Http\Controllers;

use App\Models\Parcel;
use App\Models\SurveyProject;
use App\Services\AuditService;
use App\Services\CadastralSpatialService;
use App\Services\FieldBookService;
use App\Services\GeoExportService;
use App\Services\MusaviService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(
        private readonly CadastralSpatialService $spatialService,
        private readonly MusaviService $musaviService,
        private readonly FieldBookService $fieldBookService,
        private readonly GeoExportService $geoExportService,
        private readonly AuditService $auditService,
    ) {}

    public function hub(SurveyProject $project): View
    {
        $reconciliation = $this->spatialService->getProjectReconciliation($project);

        return view('reports.hub', [
            'project' => $project,
            'reconciliation' => $reconciliation,
            'paperSpecs' => MusaviService::PAPER_SPECS,
            'standardScales' => MusaviService::STANDARD_SCALES,
        ]);
    }

    public function parcelRegister(SurveyProject $project): View
    {
        $parcels = $project->parcels()->with(['allocations.beneficiary', 'measurementStandard'])->get();
        $reconciliation = $this->spatialService->getProjectReconciliation($project);

        return view('reports.parcel_register', compact('project', 'parcels', 'reconciliation'));
    }

    public function beneficiaryRegister(SurveyProject $project): View
    {
        $parcels = $project->childParcels()->with(['allocations.beneficiary'])->get();
        $beneficiaries = $project->beneficiaries()->with(['allocations.parcel'])->get();

        return view('reports.beneficiary_register', compact('project', 'parcels', 'beneficiaries'));
    }

    public function reconciliation(SurveyProject $project): View
    {
        $reconciliation = $this->spatialService->getProjectReconciliation($project);
        $childParcels = $project->childParcels()->get();

        return view('reports.reconciliation', compact('project', 'reconciliation', 'childParcels'));
    }

    public function unallocated(SurveyProject $project): View
    {
        $reconciliation = $this->spatialService->getProjectReconciliation($project);
        $unassignedParcels = $project->childParcels()->doesntHave('allocations')->get();

        return view('reports.unallocated', compact('project', 'reconciliation', 'unassignedParcels'));
    }

    public function validation(SurveyProject $project): View
    {
        $reconciliation = $this->spatialService->getProjectReconciliation($project);
        $parcels = $project->parcels()->get();

        return view('reports.validation', compact('project', 'reconciliation', 'parcels'));
    }

    public function musavi(Request $request, SurveyProject $project): View
    {
        $paperKey = (string) $request->query('paper', 'A4_landscape');
        $scale = $request->query('scale') ? (int) $request->query('scale') : null;
        $lengthUnit = (string) $request->query('unit', 'karam');

        $musavi = $this->musaviService->buildMusaviData($project, $paperKey, $scale, $lengthUnit);

        return view('reports.musavi', [
            'musavi' => $musavi,
            'paperSpecs' => MusaviService::PAPER_SPECS,
            'standardScales' => MusaviService::STANDARD_SCALES,
        ]);
    }

    public function fieldBookProject(SurveyProject $project): View
    {
        $book = $this->fieldBookService->buildProjectFieldBook($project);

        return view('reports.field_book', [
            'project' => $book['project'],
            'standard' => $book['standard'],
            'sheets' => $book['sheets'],
            'disclaimer' => $book['disclaimer'],
            'singleParcel' => null,
        ]);
    }

    public function fieldBookParcel(Parcel $parcel): View
    {
        $sheet = $this->fieldBookService->buildParcelSheet($parcel);

        return view('reports.field_book', [
            'project' => $sheet['project'],
            'standard' => $sheet['standard'],
            'sheets' => [$sheet],
            'disclaimer' => $sheet['disclaimer'],
            'singleParcel' => $parcel,
        ]);
    }

    public function exportGeoJson(SurveyProject $project): Response
    {
        $payload = $this->geoExportService->buildProjectGeoJson($project);
        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $project->project_code).'_parcels.geojson';

        $this->auditService->log('export.geojson', "Exported GeoJSON for project {$project->project_code}", $project);

        return response(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/geo+json',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function exportKml(SurveyProject $project): Response
    {
        $kml = $this->geoExportService->buildProjectKml($project);
        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $project->project_code).'_parcels.kml';

        $this->auditService->log('export.kml', "Exported KML for project {$project->project_code}", $project);

        return response($kml, 200, [
            'Content-Type' => 'application/vnd.google-earth.kml+xml',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
