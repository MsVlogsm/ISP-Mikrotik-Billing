<?php

namespace App\Http\Controllers;

use App\Models\CustomersInfo;
use Illuminate\Http\Request;

class ReminderPaymentLinkController extends Controller
{
    public function show(Request $request, CustomersInfo $customer)
    {
        $customer->load('billing');

        abort_unless($customer->billing, 404, 'Billing record was not found.');

        $portalCustomer = auth()->guard('ppp')->user();
        $canOpenPaymentDesk = $portalCustomer
            && (int) $portalCustomer->customer()?->value('id') === (int) $customer->id;

        return view('billing.reminder-payment-link', [
            'customer' => $customer,
            'billing' => $customer->billing,
            'canOpenPaymentDesk' => (bool) $canOpenPaymentDesk,
            'paymentDeskUrl' => url('/portal/pay-bill'),
            'portalLoginUrl' => url('/portal/login'),
        ]);
    }
}
