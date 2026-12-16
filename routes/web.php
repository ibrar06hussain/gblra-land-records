<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BeneficiaryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GisWorkstationController;
use App\Http\Controllers\OrthomosaicController;
use App\Http\Controllers\ParcelController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SurveyProjectController;
use Illuminate\Support\Facades\Route;

// Authentication
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'role:administrator,survey_operator'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Survey Projects
    Route::get('/projects', [SurveyProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/create', [SurveyProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects', [SurveyProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}', [SurveyProjectController::class, 'show'])->name('projects.show');
    Route::get('/projects/{project}/edit', [SurveyProjectController::class, 'edit'])->name('projects.edit');
    Route::put('/projects/{project}', [SurveyProjectController::class, 'update'])->name('projects.update');

    // Full-Screen Interactive GIS Workstation & Spatial API
    Route::get('/projects/{project}/gis', [GisWorkstationController::class, 'show'])->name('gis.workstation');
    Route::get('/projects/{project}/gis/data', [GisWorkstationController::class, 'workspaceData'])->name('gis.data');
    Route::post('/projects/{project}/gis/measure-preview', [GisWorkstationController::class, 'previewMeasurement'])->name('gis.measure-preview');
    Route::post('/projects/{project}/gis/points', [GisWorkstationController::class, 'storeBoundaryPoint'])->name('gis.points.store');
    Route::delete('/boundary-points/{boundaryPoint}', [GisWorkstationController::class, 'destroyBoundaryPoint'])->name('gis.points.destroy');
    Route::post('/projects/{project}/gis/import-geojson', [GisWorkstationController::class, 'importGeoJson'])->name('gis.import-geojson');

    // Cadastral Parcels & Field Measurements
    Route::post('/projects/{project}/parcels', [ParcelController::class, 'store'])->name('parcels.store');
    Route::get('/parcels/{parcel}', [ParcelController::class, 'show'])->name('parcels.show');
    Route::put('/parcels/{parcel}', [ParcelController::class, 'update'])->name('parcels.update');
    Route::delete('/parcels/{parcel}', [ParcelController::class, 'destroy'])->name('parcels.destroy');
    Route::post('/parcels/{parcel}/field-measurements', [ParcelController::class, 'storeFieldMeasurement'])->name('parcels.field-measurements.store');
    Route::delete('/field-measurements/{fieldMeasurement}', [ParcelController::class, 'destroyFieldMeasurement'])->name('field-measurements.destroy');

    // Drone Orthomosaics & Private Authenticated Raster Serving
    Route::post('/projects/{project}/orthomosaics', [OrthomosaicController::class, 'store'])->name('orthomosaics.store');
    Route::get('/orthomosaics/{orthomosaic}/file', [OrthomosaicController::class, 'serveFile'])->name('orthomosaics.file');
    Route::get('/orthomosaics/{orthomosaic}/tiles/{z}/{x}/{y}', [OrthomosaicController::class, 'serveTile'])
        ->where(['z' => '[0-9]+', 'x' => '[0-9]+', 'y' => '[0-9]+'])
        ->name('orthomosaics.tile');
    Route::delete('/orthomosaics/{orthomosaic}', [OrthomosaicController::class, 'destroy'])->name('orthomosaics.destroy');

    // Provisional Beneficiary Management
    Route::get('/projects/{project}/beneficiaries', [BeneficiaryController::class, 'index'])->name('beneficiaries.index');
    Route::post('/projects/{project}/beneficiaries', [BeneficiaryController::class, 'store'])->name('beneficiaries.store');
    Route::delete('/beneficiaries/{beneficiary}', [BeneficiaryController::class, 'destroy'])->name('beneficiaries.destroy');
    Route::post('/parcels/{parcel}/allocations', [BeneficiaryController::class, 'assignToParcel'])->name('parcels.allocations.store');
    Route::delete('/allocations/{allocation}', [BeneficiaryController::class, 'removeAllocation'])->name('allocations.destroy');

    // Reports, Digital Musavi, Field Book, GeoJSON & KML Exports
    Route::get('/projects/{project}/reports', [ReportController::class, 'hub'])->name('reports.hub');
    Route::get('/projects/{project}/reports/parcel-register', [ReportController::class, 'parcelRegister'])->name('reports.parcel-register');
    Route::get('/projects/{project}/reports/beneficiary-register', [ReportController::class, 'beneficiaryRegister'])->name('reports.beneficiary-register');
    Route::get('/projects/{project}/reports/reconciliation', [ReportController::class, 'reconciliation'])->name('reports.reconciliation');
    Route::get('/projects/{project}/reports/unallocated', [ReportController::class, 'unallocated'])->name('reports.unallocated');
    Route::get('/projects/{project}/reports/validation', [ReportController::class, 'validation'])->name('reports.validation');
    Route::get('/projects/{project}/reports/musavi', [ReportController::class, 'musavi'])->name('reports.musavi');
    Route::get('/projects/{project}/reports/field-book', [ReportController::class, 'fieldBookProject'])->name('reports.field-book.project');
    Route::get('/parcels/{parcel}/field-book', [ReportController::class, 'fieldBookParcel'])->name('reports.field-book.parcel');
    Route::get('/projects/{project}/export/geojson', [ReportController::class, 'exportGeoJson'])->name('reports.export.geojson');
    Route::get('/projects/{project}/export/kml', [ReportController::class, 'exportKml'])->name('reports.export.kml');

    // Administrator-Only Security, Standards, Audit & Backup Controls
    Route::middleware('role:administrator')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', [AdminController::class, 'users'])->name('users');
        Route::post('/users', [AdminController::class, 'storeUser'])->name('users.store');
        Route::post('/users/{user}/toggle', [AdminController::class, 'toggleUserStatus'])->name('users.toggle');

        Route::get('/standards', [AdminController::class, 'standards'])->name('standards');
        Route::post('/standards', [AdminController::class, 'storeStandard'])->name('standards.store');

        Route::get('/audit', [AdminController::class, 'auditLog'])->name('audit');
        Route::get('/backups', [AdminController::class, 'backups'])->name('backups');
    });
});
