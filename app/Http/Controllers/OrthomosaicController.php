<?php

namespace App\Http\Controllers;

use App\Models\Orthomosaic;
use App\Models\SurveyProject;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrthomosaicController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {}

    public function store(Request $request, SurveyProject $project): RedirectResponse
    {
        $maxKb = (int) config('lrmis.storage.max_orthomosaic_mb', 512) * 1024;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'layer_type' => ['required', Rule::in(array_keys(Orthomosaic::LAYER_TYPES))],
            'orthomosaic_file' => ['nullable', 'file', "max:{$maxKb}"],
            'tile_url_template' => ['nullable', 'string', 'max:500'],
            'tile_directory_path' => ['nullable', 'string', 'max:300'],
            'source_crs' => ['required', 'string', 'max:60'],
            'min_lon' => ['nullable', 'numeric', 'between:-180,180'],
            'min_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'max_lon' => ['nullable', 'numeric', 'between:-180,180'],
            'max_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gsd_cm' => ['nullable', 'numeric', 'min:0.01', 'max:500'],
            'capture_date' => ['nullable', 'date'],
            'drone_platform' => ['nullable', 'string', 'max:120'],
            'processing_software' => ['nullable', 'string', 'max:120'],
            'provenance_notes' => ['nullable', 'string', 'max:2000'],
            'opacity' => ['nullable', 'numeric', 'between:0.1,1'],
        ]);

        $diskName = config('lrmis.storage.private_disk', 'lrmis_private');
        $disk = Storage::disk($diskName);

        $filePath = null;
        $origName = null;
        $fileSize = null;
        $sha256 = null;

        if ($request->hasFile('orthomosaic_file')) {
            $file = $request->file('orthomosaic_file');
            $ext = strtolower($file->getClientOriginalExtension());
            $allowedExts = ['tif', 'tiff', 'png', 'jpg', 'jpeg', 'webp'];
            if (! in_array($ext, $allowedExts, true)) {
                return back()->withErrors([
                    'orthomosaic_file' => 'Unsupported file extension. Allowed formats: GeoTIFF/COG (.tif, .tiff) or raster overlay (.png, .jpg, .webp).',
                ])->withInput();
            }

            $origName = $file->getClientOriginalName();
            $fileSize = $file->getSize();
            $sha256 = hash_file('sha256', $file->getRealPath());
            $filePath = $file->store("orthomosaics/{$project->id}", $diskName);
        } elseif ($data['layer_type'] !== 'xyz_tiles') {
            return back()->withErrors([
                'orthomosaic_file' => 'Please upload a georeferenced WebODM GeoTIFF/COG or raster overlay file.',
            ])->withInput();
        }

        if ($data['layer_type'] === 'image_overlay' && (
            $data['min_lon'] === null || $data['min_lat'] === null || $data['max_lon'] === null || $data['max_lat'] === null
        )) {
            return back()->withErrors([
                'min_lon' => 'Image overlays require WGS84 bounding coordinates (Min/Max Lon & Lat).',
            ])->withInput();
        }

        $bounds = null;
        if ($data['min_lon'] !== null && $data['min_lat'] !== null && $data['max_lon'] !== null && $data['max_lat'] !== null) {
            $bounds = [
                (float) $data['min_lon'],
                (float) $data['min_lat'],
                (float) $data['max_lon'],
                (float) $data['max_lat'],
            ];
        }

        $ortho = Orthomosaic::create([
            'survey_project_id' => $project->id,
            'name' => $data['name'],
            'layer_type' => $data['layer_type'],
            'source_file_path' => $filePath,
            'source_original_filename' => $origName,
            'source_file_size_bytes' => $fileSize,
            'source_sha256' => $sha256,
            'tile_url_template' => $data['tile_url_template'] ?? null,
            'tile_directory_path' => $data['tile_directory_path'] ?? null,
            'source_crs' => $data['source_crs'],
            'bounds_wgs84' => $bounds,
            'gsd_cm' => $data['gsd_cm'] ?? null,
            'capture_date' => $data['capture_date'] ?? null,
            'drone_platform' => $data['drone_platform'] ?? null,
            'processing_software' => $data['processing_software'] ?: 'WebODM',
            'provenance_notes' => $data['provenance_notes'] ?? null,
            'is_visible_default' => true,
            'opacity' => $data['opacity'] ?? 0.90,
            'uploaded_by' => $request->user()->id,
        ]);

        $this->auditService->log(
            'orthomosaic.registered',
            "Registered orthomosaic '{$ortho->name}' ({$ortho->layer_type}) for project {$project->project_code}",
            $ortho,
            null,
            $ortho->only(['name', 'layer_type', 'source_original_filename', 'source_crs', 'source_sha256', 'gsd_cm'])
        );

        return redirect()->route('projects.show', $project)
            ->with('status', "Orthomosaic '{$ortho->name}' registered in private local storage.");
    }

    /**
     * Serve private orthomosaic GeoTIFF/COG or raster overlay with HTTP Range support (required for COG streaming).
     */
    public function serveFile(Orthomosaic $orthomosaic): BinaryFileResponse
    {
        $disk = Storage::disk(config('lrmis.storage.private_disk', 'lrmis_private'));
        if (! $orthomosaic->source_file_path || ! $disk->exists($orthomosaic->source_file_path)) {
            abort(404, 'Orthomosaic source file not found in private storage.');
        }

        $absolutePath = $disk->path($orthomosaic->source_file_path);

        return response()->file($absolutePath, [
            'Cache-Control' => 'private, max-age=3600',
            'Accept-Ranges' => 'bytes',
        ]);
    }

    /**
     * Serve locally stored XYZ/TMS raster tiles from private storage (storage/app/private/lrmis/tiles/...).
     */
    public function serveTile(Orthomosaic $orthomosaic, int $z, int $x, int $y): BinaryFileResponse|StreamedResponse
    {
        if (! $orthomosaic->tile_directory_path) {
            abort(404);
        }

        // Prevent path traversal
        $baseDir = trim(str_replace(['..', '\\'], ['', '/'], $orthomosaic->tile_directory_path), '/');
        $disk = Storage::disk(config('lrmis.storage.private_disk', 'lrmis_private'));

        foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
            $candidate = "{$baseDir}/{$z}/{$x}/{$y}.{$ext}";
            if ($disk->exists($candidate)) {
                return response()->file($disk->path($candidate), [
                    'Cache-Control' => 'private, max-age=86400',
                ]);
            }
        }

        abort(404);
    }

    public function destroy(Orthomosaic $orthomosaic): RedirectResponse
    {
        $project = $orthomosaic->surveyProject;
        $name = $orthomosaic->name;

        if ($orthomosaic->source_file_path) {
            Storage::disk(config('lrmis.storage.private_disk', 'lrmis_private'))->delete($orthomosaic->source_file_path);
        }
        $orthomosaic->delete();

        $this->auditService->log('orthomosaic.deleted', "Deleted orthomosaic '{$name}' from project {$project->project_code}");

        return back()->with('status', "Orthomosaic '{$name}' removed.");
    }
}
