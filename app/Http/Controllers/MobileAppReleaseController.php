<?php

namespace App\Http\Controllers;

use App\Models\MobileAppRelease;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class MobileAppReleaseController extends Controller
{
    public function check(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'track' => ['required', 'in:staging,production'],
            'package_name' => ['required', 'in:bd.xlink.billing,bd.xlink.billing.staging'],
            'version_code' => ['required', 'integer', 'min:1'],
        ]);

        $expectedPackage = $validated['track'] === 'staging'
            ? 'bd.xlink.billing.staging'
            : 'bd.xlink.billing';
        abort_unless($validated['package_name'] === $expectedPackage, 422);

        $release = MobileAppRelease::query()
            ->where('track', $validated['track'])
            ->where('package_name', $validated['package_name'])
            ->where('published', true)
            ->orderByDesc('version_code')
            ->first();

        if (! $release) {
            return response()->json([
                'success' => true,
                'update_available' => false,
                'message' => 'No app release is published for this update track.',
            ]);
        }

        $available = $release->version_code > (int) $validated['version_code'];

        return response()->json([
            'success' => true,
            'update_available' => $available,
            'latest_version_code' => $release->version_code,
            'latest_version_name' => $release->version_name,
            'minimum_supported_version_code' => $release->minimum_supported_version_code,
            'mandatory' => $release->mandatory || (int) $validated['version_code'] < $release->minimum_supported_version_code,
            'release_notes' => $release->release_notes,
            'file_size' => $release->file_size,
            'sha256' => $release->file_sha256,
            'download_url' => $request->getSchemeAndHttpHost().route(
                'api.mobile.v1.app-updates.download',
                ['release' => $release->id],
                false
            ),
            'published_at' => $release->created_at?->toIso8601String(),
        ]);
    }

    public function download(string $release)
    {
        $release = MobileAppRelease::query()->findOrFail($release);
        abort_unless($release->published && Storage::disk('local')->exists($release->file_path), 404);

        return Storage::disk('local')->download(
            $release->file_path,
            'x-link-billing-'.$release->track.'-'.$release->version_code.'.apk',
            [
                'Content-Type' => 'application/vnd.android.package-archive',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasAnyRole(['Super Admin', 'Admin']), 403);

        return response()->json([
            'success' => true,
            'data' => MobileAppRelease::query()->latest('id')->limit(100)->get([
                'id', 'track', 'package_name', 'version_code', 'version_name',
                'minimum_supported_version_code', 'release_notes', 'mandatory',
                'file_sha256', 'file_size', 'published', 'published_by', 'created_at',
            ]),
        ]);
    }

    public function publish(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasAnyRole(['Super Admin', 'Admin']), 403);

        $validated = $request->validate([
            'track' => ['required', 'in:staging,production'],
            'package_name' => ['required', 'in:bd.xlink.billing,bd.xlink.billing.staging'],
            'version_code' => ['required', 'integer', 'min:1'],
            'version_name' => ['required', 'string', 'max:80'],
            'minimum_supported_version_code' => ['nullable', 'integer', 'min:1'],
            'release_notes' => ['nullable', 'string', 'max:10000'],
            'mandatory' => ['nullable', 'boolean'],
            'apk' => ['required', 'file', 'max:204800'],
        ]);

        $expectedPackage = $validated['track'] === 'staging' ? 'bd.xlink.billing.staging' : 'bd.xlink.billing';
        if ($validated['package_name'] !== $expectedPackage) {
            throw ValidationException::withMessages([
                'package_name' => 'The selected package ID does not match the selected release track.',
            ]);
        }

        $apk = $validated['apk'];
        if (strtolower($apk->getClientOriginalExtension()) !== 'apk') {
            throw ValidationException::withMessages(['apk' => 'Upload an Android APK file.']);
        }

        $zip = new ZipArchive();
        if ($zip->open($apk->getRealPath()) !== true) {
            throw ValidationException::withMessages(['apk' => 'The uploaded file is not a valid Android APK.']);
        }
        $hasManifest = $zip->locateName('AndroidManifest.xml') !== false;
        $zip->close();
        if (! $hasManifest) {
            throw ValidationException::withMessages(['apk' => 'The APK manifest is missing.']);
        }

        $current = MobileAppRelease::query()
            ->where('track', $validated['track'])
            ->where('package_name', $validated['package_name'])
            ->max('version_code');
        if ($current !== null && (int) $validated['version_code'] <= (int) $current) {
            throw ValidationException::withMessages([
                'version_code' => 'The new version code must be greater than the latest published version.',
            ]);
        }

        $relativePath = 'mobile-app-releases/'.$validated['track'].'/'.$validated['package_name'].'-'.$validated['version_code'].'.apk';
        $stored = Storage::disk('local')->putFileAs(
            'mobile-app-releases/'.$validated['track'],
            $apk,
            $validated['package_name'].'-'.$validated['version_code'].'.apk'
        );
        if (! $stored) {
            return response()->json(['success' => false, 'message' => 'The APK could not be stored.'], 500);
        }

        $release = MobileAppRelease::query()->create([
            'track' => $validated['track'],
            'package_name' => $validated['package_name'],
            'version_code' => $validated['version_code'],
            'version_name' => $validated['version_name'],
            'minimum_supported_version_code' => $validated['minimum_supported_version_code'] ?? 1,
            'release_notes' => $validated['release_notes'] ?? null,
            'mandatory' => $request->boolean('mandatory'),
            'file_path' => $relativePath,
            'file_sha256' => hash_file('sha256', $apk->getRealPath()),
            'file_size' => $apk->getSize(),
            'published' => true,
            'published_by' => $user->getKey(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'App release published successfully.',
            'data' => [
                'id' => $release->id,
                'track' => $release->track,
                'package_name' => $release->package_name,
                'version_code' => $release->version_code,
                'version_name' => $release->version_name,
                'file_size' => $release->file_size,
                'sha256' => $release->file_sha256,
            ],
        ], 201);
    }
}