<?php

namespace App\Http\Controllers;

use App\Models\PPPSecrets;
use App\Models\PushNotificationToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class MobilePushTokenController extends Controller
{
    private function recipient(Request $request): User|PPPSecrets
    {
        $user = $request->user('sanctum');
        abort_unless($user instanceof PPPSecrets || ($user instanceof User && $user->hasAnyRole([
            'Super Admin', 'Admin', 'Manager', 'NOC', 'Support',
        ])), 403, 'This account cannot register push notifications.');

        return $user;
    }

    public function store(Request $request): JsonResponse
    {
        $recipient = $this->recipient($request);
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:4096'],
            'platform' => ['nullable', 'in:android,ios,web'],
        ]);

        $token = trim($data['token']);
        $record = PushNotificationToken::query()->updateOrCreate(
            ['token_hash' => hash('sha256', $token)],
            [
                'tokenable_type' => $recipient->getMorphClass(),
                'tokenable_id' => $recipient->getKey(),
                'token' => Crypt::encryptString($token),
                'platform' => $data['platform'] ?? 'android',
                'active' => true,
                'last_seen_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'data' => ['id' => $record->id, 'platform' => $record->platform, 'registered' => true],
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $recipient = $this->recipient($request);
        $data = $request->validate(['token' => ['required', 'string', 'min:20', 'max:4096']]);

        PushNotificationToken::query()
            ->where('tokenable_type', $recipient->getMorphClass())
            ->where('tokenable_id', $recipient->getKey())
            ->where('token_hash', hash('sha256', trim($data['token'])))
            ->delete();

        return response()->json(['success' => true, 'data' => ['unregistered' => true]]);
    }
}
