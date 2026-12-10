<?php

namespace App\Http\Controllers;

use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class FirebaseMobileAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_token' => ['required', 'string', 'max:8192'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $apiKey = (string) config('services.firebase.api_key');
        if ($apiKey === '' || (string) config('services.firebase.project_id') === '') {
            return response()->json([
                'success' => false,
                'message' => 'Firebase Authentication is not configured on this server.',
            ], 503);
        }

        $lookup = Http::acceptJson()->timeout(10)->post(
            'https://identitytoolkit.googleapis.com/v1/accounts:lookup?key='.urlencode($apiKey),
            ['idToken' => $validated['id_token']]
        );

        if (! $lookup->successful()) {
            return response()->json([
                'success' => false,
                'message' => 'The Firebase sign-in session is invalid or expired.',
            ], 401);
        }

        $identity = $lookup->json('users.0');
        if (! is_array($identity) || (bool) ($identity['disabled'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'This Firebase account is unavailable.',
            ], 401);
        }

        $firebaseUid = trim((string) ($identity['localId'] ?? ''));
        $email = mb_strtolower(trim((string) ($identity['email'] ?? '')));
        $emailVerified = (bool) ($identity['emailVerified'] ?? false);
        $phoneNumber = trim((string) ($identity['phoneNumber'] ?? ''));
        $providerIds = collect($identity['providerUserInfo'] ?? [])
            ->pluck('providerId')
            ->filter(fn ($provider): bool => is_string($provider) && $provider !== '')
            ->unique()
            ->values()
            ->all();

        if ($firebaseUid === '' || ! array_intersect($providerIds, ['password', 'google.com', 'phone'])) {
            return response()->json([
                'success' => false,
                'message' => 'Use Email/Password, Google, or Phone Authentication for X-Link Billing.',
            ], 403);
        }

        $hasVerifiedEmail = $emailVerified && (bool) array_intersect($providerIds, ['password', 'google.com']);
        $hasVerifiedPhone = in_array('phone', $providerIds, true) && $phoneNumber !== '';
        if (! $hasVerifiedEmail && ! $hasVerifiedPhone) {
            return response()->json([
                'success' => false,
                'message' => 'Verify your Firebase email address or phone number before continuing.',
            ], 403);
        }

        $link = DB::table('firebase_auth_links')->where('firebase_uid', $firebaseUid)->first();
        if ($link) {
            $account = $this->resolveLinkedAccount($link);
            if (! $account) {
                return response()->json([
                    'success' => false,
                    'message' => 'The linked X-Link account is no longer available.',
                ], 403);
            }
        } else {
            [$account, $ambiguous] = $this->findLinkedAccount(
                $email,
                $emailVerified,
                $phoneNumber,
                $providerIds
            );

            if ($ambiguous) {
                return response()->json([
                    'success' => false,
                    'message' => 'More than one X-Link account matches this verified identity. Contact X-Link Support to link the correct account.',
                ], 409);
            }

            if (! $account) {
                return response()->json([
                    'success' => false,
                    'message' => 'No X-Link Billing customer or approved staff account matches this verified email or phone number.',
                ], 403);
            }
        }

        if ($account instanceof User) {
            if (! $account->hasAnyRole(['Super Admin', 'Admin', 'Manager', 'NOC', 'Support'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'This staff account is not permitted to use the X-Link mobile app.',
                ], 403);
            }

            if ($account->two_factor_secret && $account->two_factor_confirmed_at) {
                return response()->json([
                    'success' => false,
                    'status' => 'two_factor_required',
                    'message' => 'Complete the configured two-factor sign-in before using this account in the mobile app.',
                ], 403);
            }
        } elseif (! $account instanceof PPPSecrets || ! $account->customer()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'The linked customer account is no longer available.',
            ], 403);
        }

        $deviceName = trim((string) ($validated['device_name'] ?? 'X-Link Android'));
        $deviceName = preg_replace('/[^A-Za-z0-9 ._:-]/', '', $deviceName) ?: 'X-Link Android';
        $provider = in_array('phone', $providerIds, true) && $phoneNumber !== ''
            ? 'phone'
            : (in_array('google.com', $providerIds, true) ? 'google.com' : 'password');

        if (! $link) {
            DB::table('firebase_auth_links')->insertOrIgnore([
                'firebase_uid' => $firebaseUid,
                'authenticatable_type' => get_class($account),
                'authenticatable_id' => $account->getKey(),
                'provider' => $provider,
                'email' => $email !== '' ? $email : null,
                'phone_number' => $phoneNumber !== '' ? $phoneNumber : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $link = DB::table('firebase_auth_links')->where('firebase_uid', $firebaseUid)->first();
        }

        if (
            ! $link
            || $link->authenticatable_type !== get_class($account)
            || (int) $link->authenticatable_id !== (int) $account->getKey()
        ) {
            return response()->json([
                'success' => false,
                'message' => 'This Firebase identity is already linked to another X-Link account.',
            ], 409);
        }

        if ($account instanceof PPPSecrets) {
            $expiresAt = now()->addDays(30);
            $abilities = ['customer:portal'];
            $issuedToken = $account->createToken('x-link-android: '.$deviceName, $abilities, $expiresAt);
            $customer = $account->customer()->firstOrFail();

            return response()->json([
                'success' => true,
                'account_type' => 'client',
                'token_type' => 'Bearer',
                'access_token' => $issuedToken->plainTextToken,
                'expires_at' => $expiresAt->toIso8601String(),
                'abilities' => $abilities,
                'firebase_uid' => $firebaseUid,
                'user' => [
                    'id' => $account->getKey(),
                    'username' => $account->username,
                    'customer_id' => $customer->customer_unique_id,
                    'name' => $customer->customer_name,
                ],
            ]);
        }

        $abilities = ['api:customers:read'];
        if ($account->hasRole('Super Admin') || $account->hasAnyPermission(['network-inventory', 'mikrotik-setup'])) {
            $abilities[] = 'network:read';
        }
        if ($account->hasRole('Super Admin') || $account->hasAnyPermission(['manage-purchase-requests'])) {
            $abilities[] = 'customer:package-requests:manage';
        }
        $abilities[] = 'support:manage';

        $expiresAt = now()->addHours(12);
        $issuedToken = $account->createToken('x-link-android: '.$deviceName, $abilities, $expiresAt);

        return response()->json([
            'success' => true,
            'account_type' => 'admin',
            'token_type' => 'Bearer',
            'access_token' => $issuedToken->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'abilities' => $abilities,
            'firebase_uid' => $firebaseUid,
            'user' => [
                'id' => $account->getKey(),
                'name' => $account->name,
                'email' => $account->email,
                'roles' => $account->getRoleNames()->values(),
            ],
        ]);
    }

    private function resolveLinkedAccount(object $link): User|PPPSecrets|null
    {
        return match ($link->authenticatable_type) {
            User::class => User::query()->find($link->authenticatable_id),
            PPPSecrets::class => PPPSecrets::query()->find($link->authenticatable_id),
            default => null,
        };
    }

    /**
     * Only verified Firebase email addresses and verified phone identities
     * can be matched to existing ISP account records.
     *
     * @return array{0: User|PPPSecrets|null, 1: bool}
     */
    private function findLinkedAccount(
        string $email,
        bool $emailVerified,
        string $phoneNumber,
        array $providerIds
    ): array {
        $candidates = collect();

        if ($emailVerified && $email !== '') {
            User::query()->whereRaw('LOWER(email) = ?', [$email])->get()
                ->each(fn (User $user) => $candidates->push($user));

            CustomersInfo::query()
                ->with('pppUser')
                ->whereNotNull('ppp_user_id')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->get()
                ->each(fn (CustomersInfo $customer) => $customer->pppUser
                    ? $candidates->push($customer->pppUser)
                    : null);
        }

        if (in_array('phone', $providerIds, true) && $phoneNumber !== '') {
            $mobile = CustomersInfo::normalizeBangladeshMobile($phoneNumber);
            if ($mobile !== null) {
                $phoneValues = array_values(array_unique([
                    $mobile,
                    '+88'.$mobile,
                    '88'.$mobile,
                ]));

                User::query()->whereIn('mobile', $phoneValues)->get()
                    ->each(fn (User $user) => $candidates->push($user));

                CustomersInfo::query()
                    ->with('pppUser')
                    ->whereNotNull('ppp_user_id')
                    ->where(function ($query) use ($phoneValues): void {
                        $query->whereIn('mobile', $phoneValues)
                            ->orWhereIn('alternative_mobile', $phoneValues);
                    })
                    ->get()
                    ->each(fn (CustomersInfo $customer) => $customer->pppUser
                        ? $candidates->push($customer->pppUser)
                        : null);
            }
        }

        $unique = $candidates->unique(
            fn (User|PPPSecrets $candidate): string => get_class($candidate).':'.$candidate->getKey()
        )->values();

        if ($unique->count() !== 1) {
            return [null, $unique->count() > 1];
        }

        return [$unique->first(), false];
    }
}
