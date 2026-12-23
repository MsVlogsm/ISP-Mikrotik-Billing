<?php

namespace App\Services;

use App\Models\PushNotificationToken;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

class FcmPushService
{
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    public function configured(): bool
    {
        return filled(config('services.firebase.project_id'))
            && filled(config('services.firebase.client_email'))
            && filled(config('services.firebase.private_key'));
    }

    public function sendTo(Model $recipient, string $title, string $body, array $data = []): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'status' => 'not_configured', 'message' => 'Firebase service-account settings are not configured.'];
        }

        $tokens = PushNotificationToken::query()
            ->where('tokenable_type', $recipient->getMorphClass())
            ->where('tokenable_id', $recipient->getKey())
            ->where('active', true)
            ->get();

        if ($tokens->isEmpty()) {
            return ['ok' => false, 'status' => 'no_devices', 'message' => 'No active push devices are registered for this account.'];
        }

        try {
            $accessToken = $this->accessToken();
            $endpoint = 'https://fcm.googleapis.com/v1/projects/'.rawurlencode((string) config('services.firebase.project_id')).'/messages:send';
            $sent = 0;
            $failed = 0;

            foreach ($tokens as $token) {
                try {
                    $deviceToken = Crypt::decryptString((string) $token->token);
                } catch (Throwable $exception) {
                    $token->forceFill(['active' => false])->save();
                    $failed++;
                    report($exception);
                    continue;
                }

                $response = Http::timeout(15)->acceptJson()->withToken($accessToken)->post($endpoint, [
                    'message' => [
                        'token' => $deviceToken,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data' => collect($data)->map(fn ($value) => is_scalar($value) ? (string) $value : json_encode($value))->all(),
                        'android' => ['priority' => 'HIGH'],
                    ],
                ]);

                if ($response->successful()) {
                    $token->forceFill(['last_seen_at' => now()])->save();
                    $sent++;
                    continue;
                }

                $errorStatus = (string) $response->json('error.status', '');
                if ($errorStatus === 'UNREGISTERED') {
                    $token->forceFill(['active' => false])->save();
                }
                $failed++;
                logger()->warning('FCM reminder delivery failed.', [
                    'token_id' => $token->id,
                    'http_status' => $response->status(),
                    'fcm_status' => $errorStatus,
                ]);
            }

            return [
                'ok' => $sent > 0 && $failed === 0,
                'status' => $failed === 0 ? 'sent' : ($sent > 0 ? 'partial' : 'failed'),
                'message' => "FCM sent: {$sent}; failed: {$failed}.",
            ];
        } catch (Throwable $exception) {
            report($exception);
            return ['ok' => false, 'status' => 'failed', 'message' => $exception->getMessage()];
        }
    }

    private function accessToken(): string
    {
        $project = (string) config('services.firebase.project_id');

        return Cache::remember('firebase_fcm_access_token:'.$project, now()->addMinutes(55), function (): string {
            $now = time();
            $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
            $claims = $this->base64Url(json_encode([
                'iss' => config('services.firebase.client_email'),
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => self::TOKEN_ENDPOINT,
                'iat' => $now,
                'exp' => $now + 3600,
            ], JSON_THROW_ON_ERROR));
            $unsigned = $header.'.'.$claims;
            $privateKey = str_replace('\\n', "\n", (string) config('services.firebase.private_key'));
            $key = openssl_pkey_get_private($privateKey);
            abort_unless($key, 503, 'Firebase service-account private key is invalid.');

            $signature = '';
            abort_unless(openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256), 503, 'Unable to sign Firebase OAuth assertion.');
            $response = Http::asForm()->timeout(15)->post(self::TOKEN_ENDPOINT, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$this->base64Url($signature),
            ])->throw();

            $token = (string) $response->json('access_token');
            abort_unless($token !== '', 503, 'Firebase OAuth did not return an access token.');

            return $token;
        });
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
