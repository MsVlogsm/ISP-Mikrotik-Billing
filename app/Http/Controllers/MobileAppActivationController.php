<?php

namespace App\Http\Controllers;

use App\Models\MobileAppDevice;
use App\Models\MobileAppPairingSession;
use App\Models\User;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QROutputInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MobileAppActivationController extends Controller
{
    private const API_BASE_URL = 'https://bill.xlinkbd.net/api';

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);

        return view('xlink.mobile-app-activation', [
            'devices' => MobileAppDevice::query()->latest('activated_at')->limit(100)->get(),
            'qrImage' => null,
            'pairingSession' => null,
            'expiresAt' => null,
        ]);
    }

    public function createPairingSession(Request $request): View
    {
        $this->authorizeAdmin($request);

        MobileAppPairingSession::query()
            ->where('expires_at', '<', now()->subDay())
            ->delete();

        $pairingToken = Str::random(64);
        $pairingSession = MobileAppPairingSession::query()->create([
            'id' => (string) Str::uuid(),
            'token_hash' => hash('sha256', $pairingToken),
            'created_by' => $request->user()->getKey(),
            'expires_at' => now()->addMinutes(5),
        ]);

        $payload = json_encode([
            'version' => 1,
            'api_base_url' => self::API_BASE_URL,
            'pairing_id' => $pairingSession->getKey(),
            'pairing_token' => $pairingToken,
            'expires_at' => $pairingSession->expires_at->toIso8601String(),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $options = new QROptions;
        $options->outputType = QROutputInterface::MARKUP_SVG;
        $options->scale = 6;
        $qrImage = (new QRCode($options))->render($payload);

        return view('xlink.mobile-app-activation', [
            'devices' => MobileAppDevice::query()->latest('activated_at')->limit(100)->get(),
            'qrImage' => $qrImage,
            'pairingSession' => $pairingSession,
            'expiresAt' => $pairingSession->expires_at,
        ]);
    }

    public function pairingSessionStatus(Request $request, MobileAppPairingSession $pairingSession): JsonResponse
    {
        $this->authorizeAdmin($request);
        abort_unless($pairingSession->created_by === $request->user()->getKey(), 404);

        $pairingSession->load('device');
        $status = $pairingSession->claimed_at
            ? 'activated'
            : ($pairingSession->expires_at->isPast() ? 'expired' : 'waiting');

        return response()->json([
            'success' => true,
            'status' => $status,
            'device' => $pairingSession->device ? [
                'device_name' => $pairingSession->device->device_name,
                'model' => $pairingSession->device->model,
                'platform' => $pairingSession->device->platform,
                'activated_at' => $pairingSession->device->activated_at?->toIso8601String(),
            ] : null,
        ]);
    }

    public function pair(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pairing_id' => ['required', 'uuid'],
            'pairing_token' => ['required', 'string', 'size:64'],
            'installation_id' => ['required', 'uuid'],
            'device_name' => ['required', 'string', 'max:120'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:160'],
            'platform' => ['required', 'in:android'],
            'os_version' => ['nullable', 'string', 'max:80'],
            'app_version' => ['nullable', 'string', 'max:80'],
        ]);

        $device = DB::transaction(function () use ($request, $validated) {
            $pairingSession = MobileAppPairingSession::query()
                ->whereKey($validated['pairing_id'])
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(hash_equals($pairingSession->token_hash, hash('sha256', $validated['pairing_token'])), 403, 'The activation QR code is invalid.');
            abort_if($pairingSession->expires_at->isPast(), 410, 'The activation QR code has expired. Generate a new QR code from the Admin Panel.');

            if ($pairingSession->claimed_at) {
                abort_unless(
                    $pairingSession->device?->installation_id === $validated['installation_id'],
                    409,
                    'This activation QR code has already been used by another device.'
                );

                return $pairingSession->device;
            }

            $device = MobileAppDevice::query()->updateOrCreate(
                ['installation_id' => $validated['installation_id']],
                [
                    'device_name' => trim($validated['device_name']),
                    'manufacturer' => $validated['manufacturer'] ?? null,
                    'model' => $validated['model'] ?? null,
                    'platform' => $validated['platform'],
                    'os_version' => $validated['os_version'] ?? null,
                    'app_version' => $validated['app_version'] ?? null,
                    'ip_address' => $request->ip(),
                    'activated_at' => now(),
                ]
            );

            $pairingSession->update([
                'mobile_app_device_id' => $device->getKey(),
                'claimed_at' => now(),
            ]);

            return $device;
        });

        return response()->json([
            'success' => true,
            'message' => 'X-Link Billing is connected to this server.',
            'api_base_url' => self::API_BASE_URL,
            'device' => [
                'installation_id' => $device->installation_id,
                'device_name' => $device->device_name,
                'platform' => $device->platform,
            ],
        ]);
    }

    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasAnyRole(['Super Admin', 'Admin']), 403);
    }
}

[executed on device: aix.xlinkbd.net (a87a5a4d-4660-4979-a6af-48f7cb1908ba)]