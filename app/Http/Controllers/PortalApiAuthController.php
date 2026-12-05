<?php

namespace App\Http\Controllers;

use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class PortalApiAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        // Use the same PPPoE user provider and encrypted-password validation
        // as the existing customer portal. Do not authenticate staff accounts.
        $provider = Auth::guard('ppp')->getProvider();
        $account = $provider->retrieveByCredentials([
            'username' => trim($validated['username']),
        ]);

        if (
            ! $account instanceof PPPSecrets
            || ! $provider->validateCredentials($account, ['password' => $validated['password']])
        ) {
            return response()->json([
                'success' => false,
                'message' => 'The supplied credentials are invalid.',
            ], 401);
        }

        $customer = CustomersInfo::query()
            ->where('ppp_user_id', $account->getKey())
            ->first();

        if (! $customer) {
            return response()->json([
                'success' => false,
                'message' => 'No customer profile is linked to this portal account.',
            ], 403);
        }

        $expiresAt = now()->addDays(30);
        $deviceName = trim((string) ($validated['device_name'] ?? 'Android app'));
        $deviceName = preg_replace('/[^A-Za-z0-9 ._:-]/', '', $deviceName) ?: 'Android app';

        $issuedToken = $account->createToken(
            'xlink-portal-android: '.$deviceName,
            ['portal:account:read', 'portal:payments:read'],
            $expiresAt
        );

        return response()->json([
            'success' => true,
            'token_type' => 'Bearer',
            'access_token' => $issuedToken->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'abilities' => ['portal:account:read', 'portal:payments:read'],
            'user' => [
                'id' => $account->getKey(),
                'username' => $account->username,
                'customer_id' => $customer->customer_unique_id,
                'name' => $customer->customer_name,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $account = $this->requirePortalAccount($request);
        if ($account instanceof JsonResponse) {
            return $account;
        }

        if (! $account->currentAccessToken()->can('portal:account:read')) {
            return response()->json([
                'success' => false,
                'message' => 'This API token does not have permission for this operation.',
            ], 403);
        }

        $customer = CustomersInfo::query()
            ->where('ppp_user_id', $account->getKey())
            ->first();

        if (! $customer) {
            return response()->json([
                'success' => false,
                'message' => 'No customer profile is linked to this portal account.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $account->getKey(),
                'username' => $account->username,
                'customer_id' => $customer->customer_unique_id,
                'name' => $customer->customer_name,
            ],
            'expires_at' => $account->currentAccessToken()->expires_at?->toIso8601String(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $account = $this->requirePortalAccount($request);
        if ($account instanceof JsonResponse) {
            return $account;
        }

        $account->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Portal API token revoked.',
        ]);
    }

    private function requirePortalAccount(Request $request): PPPSecrets|JsonResponse
    {
        $account = $request->user();
        $token = $account?->currentAccessToken();

        if (! $account instanceof PPPSecrets || ! $token instanceof PersonalAccessToken) {
            return response()->json([
                'success' => false,
                'message' => 'A valid customer portal bearer token is required.',
            ], 401);
        }

        return $account;
    }
}
