<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffffff">
    <title>{{ siteUrlSettings('site_title') ?? config('app.name') }} — Bill Reminder</title>
    <link rel="shortcut icon" href="{{ site_image(siteUrlSettings('site_favicon'), 'images/favicon.png') }}" type="image/x-icon">
    @vite(['resources/sass/guest.scss', 'resources/js/app.js'])
</head>
<body>
    <main class="container py-5" style="max-width:640px">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4 p-md-5">
                <div class="text-uppercase small text-muted fw-semibold mb-2">X-Link LTD Billing</div>
                <h1 class="h4 fw-bold mb-1">Internet bill reminder</h1>
                <p class="text-muted mb-4">This secure reminder link shows the latest outstanding balance. Payment still requires signing in to the customer portal.</p>

                <div class="border rounded-3 p-3 mb-3">
                    <div class="small text-muted">Customer</div>
                    <div class="fw-semibold">{{ $customer->customer_name }}</div>
                    <div class="small text-muted">{{ $customer->customer_unique_id }}</div>
                </div>

                <div class="border rounded-3 p-3 mb-4">
                    <div class="small text-muted">Current outstanding due</div>
                    <div class="display-6 fw-bold">{{ number_format((float) $billing->due_amount, 2) }} {{ siteUrlSettings('site_currency') ?: 'BDT' }}</div>
                    <div class="small text-muted mt-1">Balance shown at {{ now()->format('d M Y, h:i A') }}.</div>
                </div>

                @if ($canOpenPaymentDesk)
                    <a href="{{ $paymentDeskUrl }}" class="btn btn-primary w-100">Continue to secure payment</a>
                @else
                    <a href="{{ $portalLoginUrl }}" class="btn btn-primary w-100">Sign in to pay securely</a>
                @endif
                <p class="small text-muted mt-3 mb-0">Never share your portal password or payment OTP. This link expires automatically.</p>
            </div>
        </div>
    </main>
</body>
</html>
