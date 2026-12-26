<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Broadcast;
use App\Http\Controllers\Payment\WebhookPaymentController;
use App\Http\Controllers\ApiV1Controller;
use App\Http\Controllers\ApiV1AuthController;
use App\Http\Controllers\CustomerPortalApiController;
use App\Http\Controllers\MobileAppAuthController;
use App\Http\Controllers\MobileAppReleaseController;
use App\Http\Controllers\MobileSupportController;
use App\Http\Controllers\MobilePushTokenController;
use App\Http\Controllers\MobileSupportCenterController;
use App\Http\Middleware\UseAppAuthorizationHeader;

Broadcast::routes([
    'middleware' => [UseAppAuthorizationHeader::class, 'auth:sanctum'],
    'prefix' => 'mobile/v1',
]);

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// One Android application; the matched account determines admin or client mode.
Route::prefix('mobile/v1')->name('api.mobile.v1.')->group(function () {
    Route::get('/app-updates/check', [MobileAppReleaseController::class, 'check'])
        ->middleware('throttle:60,1')->name('app-updates.check');
    Route::get('/app-updates/{release}/download', [MobileAppReleaseController::class, 'download'])
        ->middleware('throttle:20,1')->name('app-updates.download');
    Route::post('/auth/login', [MobileAppAuthController::class, 'login'])
        ->middleware('throttle:6,1')->name('auth.login');
    Route::post('/devices/pair', [\App\Http\Controllers\MobileAppActivationController::class, 'pair'])
        ->middleware('throttle:10,1')->name('devices.pair');

    Route::middleware([UseAppAuthorizationHeader::class, 'auth:sanctum', 'throttle:60,1'])->group(function () {
        Route::post('/auth/logout', [MobileAppAuthController::class, 'logout'])->name('auth.logout');
        Route::post('/push-tokens', [MobilePushTokenController::class, 'store'])->middleware('throttle:20,1')->name('push-tokens.store');
        Route::delete('/push-tokens', [MobilePushTokenController::class, 'destroy'])->middleware('throttle:20,1')->name('push-tokens.destroy');
        Route::get('/support/tickets', [MobileSupportController::class, 'tickets'])->name('support.tickets.index');
        Route::post('/support/tickets', [MobileSupportController::class, 'createTicket'])->middleware('throttle:10,1')->name('support.tickets.store');
        Route::get('/support/tickets/{ticket}/messages', [MobileSupportController::class, 'messages'])->name('support.messages.index');
        Route::post('/support/tickets/{ticket}/messages', [MobileSupportController::class, 'sendMessage'])->middleware('throttle:20,1')->name('support.messages.store');
        Route::patch('/support/tickets/{ticket}/typing', [MobileSupportController::class, 'setTyping'])->middleware('throttle:30,1')->name('support.typing.update');
        Route::post('/support/calls', [MobileSupportController::class, 'startCall'])->middleware('throttle:support-calls')->name('support.calls.store');
        Route::get('/support/calls/incoming', [MobileSupportController::class, 'incomingCalls'])->name('support.calls.incoming');
        Route::get('/support/calls/overview', [MobileSupportCenterController::class, 'overview'])->name('support.calls.overview');
        Route::get('/support/calls/history', [MobileSupportCenterController::class, 'history'])->name('support.calls.history');
        Route::get('/support/calls/agents', [MobileSupportCenterController::class, 'agents'])->name('support.calls.agents');
        Route::patch('/support/agents/presence', [MobileSupportCenterController::class, 'setPresence'])->name('support.agents.presence');
        Route::get('/support/callbacks', [MobileSupportCenterController::class, 'callbacks'])->name('support.callbacks.index');
        Route::post('/support/callbacks', [MobileSupportCenterController::class, 'requestCallback'])->middleware('throttle:support-callbacks')->name('support.callbacks.store');
        Route::patch('/support/callbacks/{callback}', [MobileSupportCenterController::class, 'updateCallback'])->name('support.callbacks.update');
        Route::get('/support/calls/{call}', [MobileSupportController::class, 'callStatus'])->name('support.calls.show');
        Route::patch('/support/calls/{call}', [MobileSupportController::class, 'updateCall'])->name('support.calls.update');
        Route::get('/support/calls/{call}/token', [MobileSupportController::class, 'callToken'])->name('support.calls.token');
    });
});

Route::post('/payment/bkash/ipn', [WebhookPaymentController::class, 'handleBkashIpn']);
Route::middleware('auth:sanctum')->post('/payment/mfs/sms-receiver', [WebhookPaymentController::class, 'handleSmsReceiver']);

// Versioned API for the X-Link Android app / trusted server-side integration.
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('/auth/login', [ApiV1AuthController::class, 'login'])
        ->middleware('throttle:6,1')
        ->name('auth.login');

    Route::middleware([UseAppAuthorizationHeader::class, 'auth:sanctum', 'throttle:60,1'])->group(function () {
        Route::get('/mobile-app/releases', [MobileAppReleaseController::class, 'index'])->name('mobile-app.releases.index');
        Route::post('/mobile-app/releases', [MobileAppReleaseController::class, 'publish'])->middleware('throttle:5,1')->name('mobile-app.releases.publish');
        Route::get('/auth/me', [ApiV1AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [ApiV1AuthController::class, 'logout'])->name('auth.logout');
        Route::get('/customers', [ApiV1Controller::class, 'customers'])->name('customers.index');
        Route::get('/customers/{customerId}', [ApiV1Controller::class, 'customerDetail'])->name('customers.show');
        Route::get('/collections', [ApiV1Controller::class, 'collections'])->name('collections.index');
        Route::post('/collections', [ApiV1Controller::class, 'createCollection'])->middleware('throttle:30,1')->name('collections.store');
        Route::get('/network/routers', [ApiV1Controller::class, 'routers'])->name('network.routers');
        Route::get('/network/olts', [ApiV1Controller::class, 'olts'])->name('network.olts');
        Route::get('/network/onus', [ApiV1Controller::class, 'onus'])->name('network.onus');
        Route::get('/network/traffic', [ApiV1Controller::class, 'networkTraffic'])->name('network.traffic');
        Route::post('/network/olts/{device}/diagnostics', [ApiV1Controller::class, 'diagnoseOlt'])->name('network.olts.diagnostics');
        Route::get('/customer-package-change-requests', [ApiV1Controller::class, 'packageChangeRequests'])->name('customer-package-change-requests.index');
        Route::patch('/customer-package-change-requests/{changeRequest}', [ApiV1Controller::class, 'updatePackageChangeRequest'])->name('customer-package-change-requests.update');
        Route::post('/payments', [ApiV1Controller::class, 'createPayment'])->middleware('throttle:30,1')->name('payments.store');
    });
});

// Customer-only API for the X-Link Android customer companion app.
Broadcast::routes([
    'middleware' => [UseAppAuthorizationHeader::class, 'auth:sanctum'],
    'prefix' => 'portal/v1',
]);

Route::prefix('portal/v1')->name('api.portal.v1.')->group(function () {
    Route::post('/auth/login', [CustomerPortalApiController::class, 'login'])
        ->middleware('throttle:6,1')
        ->name('auth.login');

    Route::middleware([UseAppAuthorizationHeader::class, 'auth:sanctum', 'throttle:60,1'])->group(function () {
        Route::post('/push-tokens', [MobilePushTokenController::class, 'store'])->middleware('throttle:20,1')->name('push-tokens.store');
        Route::delete('/push-tokens', [MobilePushTokenController::class, 'destroy'])->middleware('throttle:20,1')->name('push-tokens.destroy');
        Route::get('/packages', [CustomerPortalApiController::class, 'packages'])->name('packages.index');
        Route::get('/package-change-requests', [CustomerPortalApiController::class, 'packageChangeRequests'])->name('package-change-requests.index');
        Route::post('/package-change-requests', [CustomerPortalApiController::class, 'createPackageChangeRequest'])->middleware('throttle:10,1')->name('package-change-requests.store');
        Route::get('/payment-submissions', [CustomerPortalApiController::class, 'paymentSubmissions'])->name('payment-submissions.index');
        Route::post('/payment-submissions', [CustomerPortalApiController::class, 'submitPayment'])->middleware('throttle:10,1')->name('payment-submissions.store');
        Route::get('/dashboard', [CustomerPortalApiController::class, 'dashboard'])->name('dashboard');
        Route::get('/payments', [CustomerPortalApiController::class, 'payments'])->name('payments.index');
        Route::get('/traffic', [CustomerPortalApiController::class, 'traffic'])->name('traffic');
        Route::post('/auth/logout', [CustomerPortalApiController::class, 'logout'])->name('auth.logout');
    });
});


// iPilot API v2: client-credential token exchange and scoped read-only resources.
Route::prefix('v2')->name('api.v2.')->group(function () {
    Route::post('/auth/token', [\App\Http\Controllers\ApiV2AuthController::class, 'token'])
        ->middleware('throttle:6,1')->name('auth.token');

    Route::middleware([
        'auth:sanctum',
        \App\Http\Middleware\ApplyApiClientRateLimit::class,
        'throttle:600,1',
    ])->group(function () {
        Route::post('/auth/revoke', [\App\Http\Controllers\ApiV2AuthController::class, 'revoke'])->name('auth.revoke');
        Route::get('/customers', [\App\Http\Controllers\ApiV2Controller::class, 'customers'])->name('customers.index');
        Route::get('/network/routers', [\App\Http\Controllers\ApiV2Controller::class, 'routers'])->name('network.routers');
        Route::get('/network/olts', [\App\Http\Controllers\ApiV2Controller::class, 'olts'])->name('network.olts');
        Route::get('/network/onus', [\App\Http\Controllers\ApiV2Controller::class, 'onus'])->name('network.onus');
        Route::get('/reports/summary', [\App\Http\Controllers\ApiV2Controller::class, 'summary'])->name('reports.summary');
        Route::get('/payment/customers/{customerId}/quote', [\App\Http\Controllers\ApiV2PaymentController::class, 'quote'])
            ->middleware('throttle:30,1')->name('payments.customer-quote');
        Route::post('/payments/collections', [\App\Http\Controllers\ApiV2PaymentController::class, 'store'])
            ->middleware('throttle:30,1')->name('payments.collections.store');
    });
});