# Realtime Support and Automated Billing Reminders

This note covers the runtime settings required by the Laravel implementation. The code and tests live in the Development repository; enabling external services still requires deployment configuration and valid provider credentials.

## Realtime support chat (Laravel Reverb)

The app uses Laravel Reverb, Laravel Echo and Pusher JS. Support ticket message and typing events use private support-ticket channels. Channel authorization accepts authenticated staff accounts and the matching customer PPPoE account only.

Configure the application environment:

~~~dotenv
BROADCAST_CONNECTION=reverb

REVERB_APP_ID=
REVERB_APP_KEY=
REVERB_APP_SECRET=

# Public WebSocket endpoint served over TLS by the existing reverse proxy.
REVERB_HOST=bill.xlinkbd.net
REVERB_PORT=443
REVERB_SCHEME=https

# Reverb listener behind the reverse proxy.
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080

VITE_REVERB_APP_KEY=
VITE_REVERB_HOST=bill.xlinkbd.net
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https
~~~

Set VITE_REVERB_APP_KEY to exactly the same public key as REVERB_APP_KEY, and set the other VITE_REVERB values to the corresponding public host, port and scheme. Set REVERB_ALLOWED_ORIGINS to a comma-separated list of the actual browser hostnames used for the admin and customer portal. When it is omitted, the config defaults to the hostname in APP_URL. Do not use a wildcard in production.

Run the WebSocket server as a supervised long-running process under the same application release and an unprivileged application account:

~~~bash
php artisan reverb:start --host=127.0.0.1 --port=8080
~~~

The existing HTTPS reverse proxy must forward WebSocket upgrades for /app/ to http://127.0.0.1:8080 and pass the Upgrade and Connection headers. Keep TLS termination on the existing public HTTPS endpoint; do not expose the internal Reverb listener directly to the Internet.

After configuring the environment and proxy:

~~~bash
npm ci
npm run build
php artisan optimize:clear
php artisan config:cache
~~~

Reverb must remain running after deployment. A normal PHP request or queue worker does not start it. If BROADCAST_CONNECTION remains log, or the Vite Reverb key is missing, the chat UI keeps its 30-second refresh fallback and does not claim that realtime delivery is active.

## Automated reminder channels

The Network Centre / Auto Suspend policy controls the primary reminder, optional second reminder, channels, and secure payment-link validity. The scheduled daily-due-warning-sms task invokes the reminder service each day. Each customer, expiry date, stage and channel has a unique delivery log; sent/submitted/partial deliveries are not sent again. Failed deliveries can be retried, while unconfigured channels are recorded as skipped.

### Email

Configure Laravel's normal MAIL_* transport values. The reminder is recorded as sent only after the configured mail transport accepts the send operation; transport exceptions are recorded as failures.

### Mobile push (Firebase Cloud Messaging)

Provide a Firebase service account with Firebase Cloud Messaging API access:

~~~dotenv
FIREBASE_PROJECT_ID=
FIREBASE_CLIENT_EMAIL=
FIREBASE_PRIVATE_KEY=
~~~

The private key may contain escaped newline characters. Keep service-account credentials only in the deployment secret store or server environment; never commit them.

Authenticated mobile APIs are available for both app modes:

- Admin/NOC: POST and DELETE /api/mobile/v1/push-tokens
- Customer: POST and DELETE /api/portal/v1/push-tokens

Send a JSON object with token and platform (android) using the authenticated Sanctum bearer token. The app must call registration after Firebase issues or refreshes a device token, and call unregister on logout when appropriate. The Laravel repository does not contain Android/Kotlin source, so this registration call must be wired in the separate APK source before customer devices can receive push reminders.

No active device tokens or missing Firebase settings are reported as skipped, not sent.

### Voice calls

Voice reminders reuse the existing DueCallReminderService. Enable and configure the existing voice provider settings (Protiddhoni, Twilio or the configured HTTPS custom provider), including its credentials, caller ID/template and the existing daily call limit. The Auto Suspend reminder channel also requires the global voice-call setting to be enabled. A missing or disabled provider is logged as skipped, not sent.

### Secure payment links

Payment links are signed URLs with an expiry selected in the policy UI. They show the current outstanding amount and customer reference; actual payment still requires signing in to the customer portal. Expired or tampered links are rejected by Laravel's signed-route middleware.

## Verification before enabling in production

1. Set Reverb credentials, allowed origins and reverse-proxy WebSocket routing; run the supervised reverb:start process.
2. Build the Vite assets with the production Reverb public key.
3. Register an Android FCM token from the separate APK source and verify it is attached to the authenticated account.
4. Configure the mail and voice providers before enabling those channels in Auto Suspend.
5. Check reminder delivery history for sent, submitted, partial, skipped or failed rather than assuming an enabled checkbox means the provider is configured.
