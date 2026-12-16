<?php

namespace App\Http\Controllers;

use App\Models\FieldMeasurement;
use App\Models\Parcel;
use App\Models\SurveyProject;
use App\Services\AuditService;
use App\Services\CadastralSpatialService;
use App\Services\FieldBookService;
use App\Services\MeasurementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class ParcelController extends Controller
{
    public function __construct(
        private readonly CadastralSpatialService $spatialService,
        private readonly MeasurementService $measurementService,
        private readonly FieldBookService $fieldBookService,
        private readonly AuditService $auditService,
    ) {}

    public function show(Parcel $parcel): View
    {
        $sheet = $this->fieldBookService->buildParcelSheet($parcel);
        $projectBeneficiaries = $parcel->surveyProject->beneficiaries()->orderBy('full_name')->get();

        return view('parcels.show', [
            'parcel' => $sheet['parcel'],
            'project' => $sheet['project'],
            'standard' => $sheet['standard'],
            'gisSegments' => $sheet['gis_segments'],
            'fieldMeasurements' => $sheet['field_measurements'],
            'boundaryPoints' => $sheet['boundary_points'],
            'allocations' => $sheet['allocations'],
            'versions' => $sheet['versions'],
            'projectBeneficiaries' => $projectBeneficiaries,
            'classifications' => Parcel::CLASSIFICATIONS,
            'surveyStatuses' => Parcel::SURVEY_STATUSES,
            'measurementCategories' => FieldMeasurement::CATEGORIES,
            'measurementMethods' => FieldMeasurement::METHODS,
            'inputUnits' => FieldMeasurement::INPUT_UNITS,
        ]);
    }

    /**
     * Create parcel via GIS workstation API.
     */
    public function store(Request $request, SurveyProject $project): JsonResponse
    {
        $data = $request->validate([
            'parcel_number' => [
                'required', 'string', 'max:60',
                Rule::unique('parcels', 'parcel_number')->where('survey_project_id', $project->id),
            ],
            'parcel_type' => ['required', Rule::in([Parcel::TYPE_PARENT, Parcel::TYPE_CHILD])],
            'classification' => ['required', Rule::in(array_keys(Parcel::CLASSIFICATIONS))],
            'survey_status' => ['nullable', Rule::in(array_keys(Parcel::SURVEY_STATUSES))],
            'geometry_geojson' => ['required', 'array'],
            'change_reason' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $parcel = $this->spatialService->createParcel($project, $data, $request->user());

            return response()->json(['parcel' => $parcel], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Update parcel metadata and/or geometry (supports both JSON GIS calls and HTML form updates).
     */
    public function update(Request $request, Parcel $parcel): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'parcel_number' => [
                'sometimes', 'required', 'string', 'max:60',
                Rule::unique('parcels', 'parcel_number')
                    ->where('survey_project_id', $parcel->survey_project_id)
                    ->ignore($parcel->id),
            ],
            'classification' => ['sometimes', 'required', Rule::in(array_keys(Parcel::CLASSIFICATIONS))],
            'survey_status' => ['sometimes', 'required', Rule::in(array_keys(Parcel::SURVEY_STATUSES))],
            'geometry_geojson' => ['sometimes', 'array'],
            'change_reason' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'sanctioned_area_sqm' => ['nullable', 'numeric', 'min:0'],
            'sanction_remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $updated = $this->spatialService->updateParcel($parcel, $data, $request->user());
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['parcel' => $e->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json(['parcel' => $updated]);
        }

        return redirect()->route('parcels.show', $updated)->with('status', "Parcel {$updated->parcel_number} updated.");
    }

    public function destroy(Request $request, Parcel $parcel): JsonResponse|RedirectResponse
    {
        $project = $parcel->surveyProject;
        $this->spatialService->deleteParcel($parcel, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['status' => 'deleted']);
        }

        return redirect()->route('projects.show', $project)->with('status', 'Parcel deleted and area reconciliation refreshed.');
    }

    /**
     * Record an original manual field measurement (preserved separately from GIS-calculated & sanctioned measurements).
     */
    public function storeFieldMeasurement(Request $request, Parcel $parcel): RedirectResponse
    {
        $data = $request->validate([
            'from_point_ref' => ['nullable', 'string', 'max:60'],
            'to_point_ref' => ['nullable', 'string', 'max:60'],
            'measurement_category' => ['required', Rule::in(array_keys(FieldMeasurement::CATEGORIES))],
            'measurement_method' => ['required', Rule::in(array_keys(FieldMeasurement::METHODS))],
            'input_unit' => ['required', Rule::in(array_keys(FieldMeasurement::INPUT_UNITS))],
            'measured_length' => ['nullable', 'numeric', 'min:0.0001'],
            'dim_a' => ['nullable', 'numeric', 'min:0.0001'],
            'dim_b' => ['nullable', 'numeric', 'min:0.0001'],
            'dim_c' => ['nullable', 'numeric', 'min:0.0001'],
            'measured_at' => ['nullable', 'date'],
            'measured_by_name' => ['nullable', 'string', 'max:140'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $standard = $parcel->measurementStandard
            ?? $parcel->surveyProject->measurementStandard
            ?? $this->measurementService->resolveStandard();

        $record = [
            'parcel_id' => $parcel->id,
            'from_point_ref' => $data['from_point_ref'] ?? null,
            'to_point_ref' => $data['to_point_ref'] ?? null,
            'measurement_category' => $data['measurement_category'],
            'measurement_method' => $data['measurement_method'],
            'input_unit' => $data['input_unit'],
            'measured_at' => $data['measured_at'] ?? now()->toDateString(),
            'measured_by_name' => $data['measured_by_name'] ?? $request->user()->name,
            'remarks' => $data['remarks'] ?? null,
            'recorded_by' => $request->user()->id,
        ];

        try {
            if (in_array($data['measurement_category'], ['boundary_segment', 'diagonal_check'], true)) {
                if (empty($data['measured_length'])) {
                    return back()->withErrors(['measured_length' => 'Please enter the measured segment length.'])->withInput();
                }
                $conv = $this->measurementService->convertLength((float) $data['measured_length'], $data['input_unit'], $standard);
                $record['measured_length'] = (float) $data['measured_length'];
                $record['length_meters'] = $conv['meters'];
                $record['length_feet'] = $conv['feet'];
                $record['length_karam'] = $conv['karam'];
            } elseif ($data['measurement_category'] === 'rectangular_area') {
                if (empty($data['dim_a']) || empty($data['dim_b'])) {
                    return back()->withErrors(['dim_a' => 'Enter both Length (Dim A) and Width (Dim B) for rectangular calculation.'])->withInput();
                }
                $area = $this->measurementService->calculateRectangularArea((float) $data['dim_a'], (float) $data['dim_b'], $data['input_unit'], $standard);
                $record['dim_a'] = (float) $data['dim_a'];
                $record['dim_b'] = (float) $data['dim_b'];
                $record['computed_area_sqm'] = $area['sq_meters'];
                $record['computed_area_sqft'] = $area['sq_feet'];
                $record['computed_traditional_label'] = $area['traditional_label'];
            } elseif ($data['measurement_category'] === 'triangular_area') {
                if (empty($data['dim_a']) || empty($data['dim_b'])) {
                    return back()->withErrors(['dim_a' => 'Enter Side A, Side B (and Side C for Heron formula, or leave Side C blank for Base x Height).'])->withInput();
                }
                if (! empty($data['dim_c'])) {
                    $area = $this->measurementService->calculateTriangularAreaBySides(
                        (float) $data['dim_a'],
                        (float) $data['dim_b'],
                        (float) $data['dim_c'],
                        $data['input_unit'],
                        $standard
                    );
                    $record['dim_c'] = (float) $data['dim_c'];
                } else {
                    $area = $this->measurementService->calculateTriangularAreaByBaseHeight(
                        (float) $data['dim_a'],
                        (float) $data['dim_b'],
                        $data['input_unit'],
                        $standard
                    );
                }
                $record['dim_a'] = (float) $data['dim_a'];
                $record['dim_b'] = (float) $data['dim_b'];
                $record['computed_area_sqm'] = $area['sq_meters'];
                $record['computed_area_sqft'] = $area['sq_feet'];
                $record['computed_traditional_label'] = $area['traditional_label'];
            }
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['field_measurement' => $e->getMessage()])->withInput();
        }

        $fm = FieldMeasurement::create($record);

        if ($parcel->survey_status === 'draft') {
            $parcel->update(['survey_status' => 'field_measured', 'updated_by' => $request->user()->id]);
        }

        $this->auditService->log(
            'field_measurement.recorded',
            "Recorded {$fm->measurement_category} ({$fm->measurement_method}) for parcel {$parcel->parcel_number}",
            $fm,
            null,
            $fm->only(['measurement_category', 'measurement_method', 'input_unit', 'measured_length', 'computed_area_sqm', 'computed_traditional_label'])
        );

        return back()->with('status', 'Original field measurement saved separately from GIS measurements.');
    }

    public function destroyFieldMeasurement(FieldMeasurement $fieldMeasurement): RedirectResponse
    {
        $parcel = $fieldMeasurement->parcel;
        $fieldMeasurement->delete();

        $this->auditService->log('field_measurement.deleted', "Removed field measurement entry from parcel {$parcel->parcel_number}");

        return back()->with('status', 'Field measurement record deleted.');
    }
}
