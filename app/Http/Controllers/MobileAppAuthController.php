<?php

namespace App\Http\Controllers;

use App\Models\PPPSecrets;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class MobileAppAuthController extends Controller
{
    /**
     * Sign in one native app as either a linked PPPoE customer or an approved
     * X-Link staff member. The account type is determined by the matched record.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $login = trim($validated['login']);
        $deviceName = trim((string) ($validated['device_name'] ?? 'X-Link Android'));
        $deviceName = preg_replace('/[^A-Za-z0-9 ._:-]/', '', $deviceName) ?: 'X-Link Android';

        $account = PPPSecrets::query()->where('username', $login)->first();

        if ($account) {
            $provider = Auth::guard('ppp')->getProvider();

            if (
                ! $provider->validateCredentials($account, ['password' => $validated['password']])
                || ! $account->customer()->exists()
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'The supplied credentials are invalid or app access is unavailable.',
                ], 401);
            }

            $customer = $account->customer()->firstOrFail();
            $expiresAt = now()->addDays(30);
            $issuedToken = $account->createToken(
                'x-link-android: '.$deviceName,
                ['customer:portal'],
                $expiresAt
            );

            return response()->json([
                'success' => true,
                'account_type' => 'client',
                'token_type' => 'Bearer',
                'access_token' => $issuedToken->plainTextToken,
                'expires_at' => $expiresAt->toIso8601String(),
                'abilities' => ['customer:portal'],
                'user' => [
                    'id' => $account->getKey(),
                    'username' => $account->username,
                    'customer_id' => $customer->customer_unique_id,
                    'name' => $customer->customer_name,
                ],
            ]);
        }

        $user = User::query()
            ->where('email', mb_strtolower($login))
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'The supplied credentials are invalid.',
            ], 401);
        }

        if (! $user->hasAnyRole(['Super Admin', 'Admin', 'Manager', 'NOC', 'Support'])) {
            return response()->json([
                'success' => false,
                'message' => 'This account is not permitted to use the X-Link admin app.',
            ], 403);
        }

        if ($user->two_factor_secret && $user->two_factor_confirmed_at) {
            return response()->json([
                'success' => false,
                'status' => 'two_factor_required',
                'message' => 'Two-factor verification must be completed before mobile sign-in is enabled for this account.',
            ], 403);
        }

        $supportOnly = $user->hasRole('Support')
            && ! $user->hasAnyRole(['Super Admin', 'Admin', 'Manager', 'NOC']);

        $abilities = $supportOnly ? ['support:manage', 'support:only'] : ['api:customers:read'];
        if (! $supportOnly && ($user->hasRole('Super Admin') || $user->hasAnyPermission(['network-inventory', 'mikrotik-setup', 'view-noc-network']))) {
            $abilities[] = 'network:read';
        }
        if (! $supportOnly && ($user->hasRole('Super Admin') || $user->hasAnyPermission(['view-purchase-requests', 'manage-purchase-requests']))) {
            $abilities[] = 'customer:package-requests:read';
        }
        if (! $supportOnly && ($user->hasRole('Super Admin') || $user->hasAnyPermission(['manage-purchase-requests']))) {
            $abilities[] = 'customer:package-requests:manage';
        }
        if (! $supportOnly && ($user->hasRole('Super Admin') || $user->hasAnyPermission(['view-payment-collections', 'payment-collection']))) {
            $abilities[] = 'payments:read';
        }
        if (! $supportOnly && ($user->hasRole('Super Admin') || $user->hasAnyPermission(['payment-collection']))) {
            $abilities[] = 'payments:collect';
        }

        if (! in_array('support:manage', $abilities, true)) {
            $abilities[] = 'support:manage';
        }

        $expiresAt = now()->addHours(12);
        $issuedToken = $user->createToken(
            'x-link-android: '.$deviceName,
            $abilities,
            $expiresAt
        );

        return response()->json([
            'success' => true,
            'account_type' => 'admin',
            'token_type' => 'Bearer',
            'access_token' => $issuedToken->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'abilities' => $abilities,
            'user' => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->getRoleNames()->values(),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return response()->json([
                'success' => false,
                'message' => 'A valid app bearer token is required.',
            ], 401);
        }

        $token->delete();

        return response()->json([
            'success' => true,
            'message' => 'App token revoked.',
        ]);
    }
}