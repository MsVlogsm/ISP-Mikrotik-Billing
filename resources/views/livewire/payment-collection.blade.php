<div class="px-md-4 zoom-in" x-data @focus-paid-amount.window="document.getElementById('paid_amount').focus()">
    <x-slot name="header">
        <h2 class="h4 font-weight-bold text-dark mb-0">
            <i class="bi bi-wallet2 me-2 text-success"></i>{{ __('Payment Collection') }}
        </h2>
    </x-slot>
    <div class="row g-3 d-flex justify-content-center">
        <!-- Search Box Panel -->
        <div class="col-lg-4 col-md-5 col-sm-12">
            <x-mikrotik.section-form>
                <x-slot name="title">
                    <span class="text-success fw-bold"><i class="bi bi-search me-2"></i>{{ __('Search Customer') }}</span>
                </x-slot>
                <x-slot name="aside">
                    @include('livewire.partials.customer-search')
                </x-slot>
            </x-mikrotik.section-form>
        </div>

        <!-- Customer Detail & Payment Form Panel -->
        <div class="col-lg-7 col-md-7 col-sm-12">
            @if (!empty($info_data))
                <x-mikrotik.section-form :class="'row'" x-init="$dispatch('focus-paid-amount')">
                    <x-slot name="title">
                        <span class="text-success fw-bold"><i class="bi bi-person-badge me-2"></i>{{ __('Customer Bill Summary') }}</span>
                    </x-slot>
                    <x-slot name="aside">
                        <div class="col-md-12">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.9rem;">
                                    <tbody>
                                        <tr>
                                            <td class="text-muted py-2">{{ __('Customer ID') }}</td>
                                            <td class="fw-bold text-dark py-2">{{ $info_data->customer_unique_id }}</td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted py-2">{{ __('Name') }}</td>
                                            <td class="fw-bold text-dark py-2">{{ $info_data->customer_name }}</td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted py-2">{{ __('Billing Type') }}</td>
                                            <td class="text-dark py-2">
                                                <span class="badge bg-light text-dark border px-2 py-1" style="font-size: 0.75rem;">{{ __(ucfirst($info_data->billing->billing_type)) }}</span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted py-2">{{ __('PPPoE Username') }}</td>
                                            <td class="text-dark py-2">{{ $info_data->pppUser->username ?? 'N/A' }}</td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted py-2">{{ __('Address') }}</td>
                                            <td class="text-muted py-2" style="font-size: 0.85rem;">
                                                @foreach ($info_data->customerAddress as $address)
                                                    {{ $address->input_type_dropdown }},
                                                    {{ $address->input_type_test }}
                                                    @if($address->input_type_textarea)
                                                        | {{ $address->input_type_textarea }}
                                                    @endif
                                                @endforeach
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted py-2">{{ __('Status') }}</td>
                                            @php
                                                $badge = match($info_data->status) {
                                                    'active' => 'bg-success',
                                                    'pending' => 'bg-warning text-dark',
                                                    'free' => 'bg-info text-dark',
                                                    default => 'bg-danger',
                                                };
                                            @endphp
                                            <td class="py-2">
                                                <span class="badge rounded-pill {{ $badge }} px-2.5 py-1" style="font-size: 0.75rem;">{{ __(ucfirst($info_data->status)) }}</span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted py-2">{{ __('Expire Date') }}</td>
                                            <td class="text-dark py-2" style="font-size: 0.85rem;">
                                                <i class="bi bi-calendar-event text-success me-1"></i>
                                                {{ \Carbon\Carbon::parse($this->info_data->billing->auto_disable_date)->format('d-M-Y') }} 
                                                <span class="text-muted">({{ __('AutoDisable:') }} {{ $this->info_data->billing->auto_disable }})</span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted py-2">{{ __('Monthly Rent') }}</td>
                                            <td class="text-end fw-semibold py-2">{{ $info_data->billing->monthly_rent }} {{ siteUrlSettings('site_currency') }}</td>
                                        </tr>
                                        @if ($info_data->billing->additional_charge != 0)
                                            <tr>
                                                <td class="text-muted py-2">{{ __('Additional Charge') }}</td>
                                                <td class="text-end text-danger py-2">+{{ $info_data->billing->additional_charge }} {{ siteUrlSettings('site_currency') }}</td>
                                            </tr>
                                        @endif
                                        @if ($info_data->billing->discount != 0)
                                            <tr>
                                                <td class="text-muted py-2">{{ __('Discount') }}</td>
                                                <td class="text-end text-success py-2">-{{ $info_data->billing->discount }} {{ siteUrlSettings('site_currency') }}</td>
                                            </tr>
                                        @endif
                                        @if ($info_data->billing->advance != 0)
                                            <tr>
                                                <td class="text-muted py-2">{{ __('Advance') }}</td>
                                                <td class="text-end text-success py-2">-{{ $info_data->billing->advance }} {{ siteUrlSettings('site_currency') }}</td>
                                            </tr>
                                        @endif
                                        @if ($info_data->billing->vat != 0)
                                            <tr>
                                                <td class="text-muted py-2">{{ __('Vat (%)') }}</td>
                                                <td class="text-end py-2">{{ $info_data->billing->vat }}%</td>
                                            </tr>
                                        @endif
                                        @if ($info_data->billing->previous_due != 0)
                                            <tr>
                                                <td class="text-muted py-2">{{ __('Previous Due') }}</td>
                                                <td class="text-end text-danger py-2">+{{ $info_data->billing->previous_due }} {{ siteUrlSettings('site_currency') }}</td>
                                            </tr>
                                        @endif
                                        <tr class="table-light">
                                            <td class="fw-bold py-2">{{ __('Subtotal Sum') }}</td>
                                            <td class="text-end fw-bold py-2">{{ $info_data->billing->total_amount }} {{ siteUrlSettings('site_currency') }}</td>
                                        </tr>
                                        <tr class="bg-success-subtle">
                                            <th class="text-success py-2">{{ __('Total Payable Amount') }}</th>
                                            <th class="text-end text-success py-2">{{ $info_data->billing->due_amount }} {{ siteUrlSettings('site_currency') }}</th>
                                        </tr>
                                        @if(count($collectionSummary) > 0)
                                        <tr>
                                            <td class="text-muted py-2" colspan="2">
                                                <div class="fw-bold text-dark mb-1">{{ __('Collection History') }}</div>
                                                <div class="small text-muted mb-2">One-click POS-ready bill printing for walk-in collections.</div>
                                                <div class="bg-light p-2 rounded-3" style="font-size: 0.8rem;">
                                                    @foreach ($collectionSummary as $summary)
                                                        @php
                                                            $status = strtolower(trim((string) $summary->payment_status));
                                                            $statusClass = match ($status) {
                                                                'paid' => 'text-success',
                                                                'reversed' => 'text-danger',
                                                                'reconciled' => 'text-warning',
                                                                'pending', 'processing', 'initiated' => 'text-warning',
                                                                default => 'text-muted',
                                                            };
                                                            $amount = (float) $summary->collection_amount;
                                                        @endphp
                                                        <div class="d-flex justify-content-between align-items-center gap-2 border-bottom py-2">
                                                            <span>
                                                                #{{ $summary->customer_collection_unique_id }}
                                                                ({{ \Carbon\Carbon::parse($summary->collection_date)->format('d-M-Y') }})
                                                                <small class="d-block {{ $statusClass }}">
                                                                    {{ $status !== '' ? ucfirst($status) : __('Unspecified status') }}
                                                                    · {{ $summary->payment_method ?: $summary->payment_type ?: '—' }}
                                                                </small>
                                                            </span>
                                                            <span class="text-end">
                                                                <strong class="d-block {{ $amount < 0 ? 'text-danger' : ($status === 'paid' ? 'text-success' : 'text-muted') }}">
                                                                    {{ $amount > 0 ? '+' : '' }}{{ number_format($amount, 2) }} {{ siteUrlSettings('site_currency') }}
                                                                </strong>
                                                                @if($status === 'paid')
                                                                    <button type="button" class="btn btn-sm btn-outline-dark mt-1 pos-receipt-print-button" data-pos-print="{{ $summary->id }}">
                                                                        <i class="bi bi-printer me-1"></i>{{ __('Print 80mm') }}
                                                                    </button>
                                                                @endif
                                                            </span>
                                                        </div>
                                                        @if($status === 'paid')
                                                            <div class="pos-receipt d-none" data-pos-receipt="{{ $summary->id }}" aria-hidden="true">
                                                                <header class="text-center border-bottom pb-2 mb-2">
                                                                    <strong class="d-block fs-6">{{ siteUrlSettings('site_name') ?? config('app.name') }}</strong>
                                                                    @if(siteUrlSettings('site_address'))<small class="d-block">{{ siteUrlSettings('site_address') }}</small>@endif
                                                                    @if(siteUrlSettings('site_phone'))<small class="d-block">{{ siteUrlSettings('site_phone') }}</small>@endif
                                                                </header>
                                                                <h2 class="text-center fs-6 fw-bold mb-2">{{ __('Payment Receipt') }}</h2>
                                                                <div class="d-flex justify-content-between"><span>{{ __('Invoice No') }}</span><strong>{{ $summary->invoice_no ?: '—' }}</strong></div>
                                                                <div class="d-flex justify-content-between"><span>{{ __('Date & Time') }}</span><strong>{{ \Carbon\Carbon::parse($summary->collection_date)->format('d M Y, h:i A') }}</strong></div>
                                                                <hr class="my-2">
                                                                <div class="d-flex justify-content-between"><span>{{ __('Customer') }}</span><strong>{{ $info_data->customer_name }}</strong></div>
                                                                <div class="d-flex justify-content-between"><span>{{ __('Customer ID') }}</span><strong>{{ $summary->customer_collection_unique_id }}</strong></div>
                                                                <div class="d-flex justify-content-between"><span>{{ __('Mobile') }}</span><strong>{{ $info_data->mobile ?: '—' }}</strong></div>
                                                                <div class="d-flex justify-content-between"><span>{{ __('Username') }}</span><strong>{{ $info_data->pppUser?->username ?: '—' }}</strong></div>
                                                                <hr class="my-2">
                                                                <div class="d-flex justify-content-between"><span>{{ __('Payment Method') }}</span><strong>{{ ucfirst($summary->payment_method ?: $summary->payment_type ?: '—') }}</strong></div>
                                                                <div class="d-flex justify-content-between"><span>{{ __('Transaction ID') }}</span><strong>{{ $summary->transaction_id ?: '—' }}</strong></div>
                                                                <div class="d-flex justify-content-between"><span>{{ __('Collected By') }}</span><strong>{{ $summary->collected_by ?: '—' }}</strong></div>
                                                                <div class="d-flex justify-content-between fs-6 fw-bold border-top pt-2 mt-2"><span>{{ __('Amount Received') }}</span><strong>{{ number_format($amount, 2) }} {{ siteUrlSettings('site_currency') }}</strong></div>
                                                                @if($summary->details)<p class="border-top mt-2 pt-2 mb-0">{{ __('Notes') }}: {{ $summary->details }}</p>@endif
                                                                <footer class="text-center border-top mt-3 pt-2"><small>{{ __('Thank you for your payment.') }}</small></footer>
                                                            </div>
                                                        @endif
                                                    @endforeach
                                                </div>
                                            </td>
                                        </tr>
                                        @endif
                                        <tr class="table-warning">
                                            <th class="py-2">{{ __('Current Payable Due') }}</th>
                                            <th class="text-end text-danger py-2">{{$due_amount}} {{ siteUrlSettings('site_currency') }}</th>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        
                        <!-- Advanced payment receipt -->
                        <div class="col-md-12 mt-4 pt-3 border-top">
                            <form wire:submit.prevent="savePayment" class="row g-3 align-items-end">
                                <div class="col-md-3 col-sm-6">
                                    <label class="form-label small fw-semibold">{{ __('Amount Received') }}</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" name="paid_amount" id="paid_amount" wire:model.live.debounce.250ms="paid_amount" wire:input.debounce.300ms="calculatePayment" min="0.01" max="99999999" autofocus placeholder="{{ __('Pay Amount') }}" required>
                                    @error('paid_amount') <span class="text-danger small">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-3 col-sm-6">
                                    <label class="form-label small fw-semibold">{{ __('Payment Method') }}</label>
                                    <select class="form-select form-select-sm" wire:model="payment_method" required>
                                        <option value="cash">Cash</option><option value="bkash">bKash</option><option value="nagad">Nagad</option><option value="rocket">Rocket</option><option value="bank">Bank</option><option value="other">Other</option>
                                    </select>
                                    @error('payment_method') <span class="text-danger small">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-3 col-sm-6">
                                    <label class="form-label small fw-semibold">{{ __('Receipt / Transaction ID') }}</label>
                                    <input type="text" class="form-control form-control-sm" wire:model="transaction_id" maxlength="120" placeholder="Optional receipt or TrxID">
                                    @error('transaction_id') <span class="text-danger small">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-3 col-sm-6">
                                    <label class="form-label small fw-semibold">{{ __('Collection Date & Time') }}</label>
                                    <input type="datetime-local" class="form-control form-control-sm" wire:model.live.debounce.250ms="collection_date" required>
                                    @error('collection_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-12">
                                    <div class="payment-collection-grid">
                                <div class="payment-collection-grid__expiry">
                                    @if($info_data->billing->billing_type === 'prepaid')
                                        <label class="form-label small fw-semibold">{{ __('Expiry Validity') }}</label>
                                        <select class="form-select form-select-sm mb-2" wire:model.live="expiry_mode">
                                            <option value="date_to_date">{{ __('Date-to-date') }}</option>
                                            <option value="fixed_30_days">{{ __('Fixed 30 days') }}</option>
                                            <option value="manual">{{ __('Manual date') }}</option>
                                        </select>
                                    @endif
                                    <label class="form-label small fw-semibold">{{ __('New Expiry Date') }}</label>
                                    <input
                                        type="date"
                                        class="form-control form-control-sm"
                                        wire:model.live="expire_date"
                                        @if($info_data->billing->billing_type === 'prepaid' && $expiry_mode !== 'manual') readonly @endif
                                        @if($info_data->billing->billing_type !== 'prepaid' || $expiry_mode === 'manual') required @endif
                                    >
                                    @if($info_data->billing->billing_type === 'prepaid' && $expiry_mode !== 'manual')
                                        <small class="text-muted d-block mt-1">{{ __('Calculated from Collection Date & Time. Existing future paid validity is preserved.') }}</small>
                                    @elseif($info_data->billing->billing_type === 'prepaid')
                                        <small class="text-muted d-block mt-1">{{ __('Choose the expiry date manually. It must be after the collection date.') }}</small>
                                    @endif
                                    @error('expire_date') <span class="text-danger small">{{ $message }}</span> @enderror
                                </div>
                                <div class="payment-collection-grid__notes">
                                    <label class="form-label small fw-semibold">{{ __('Notes') }}</label>
                                    <input type="text" class="form-control form-control-sm" wire:model="payment_details" maxlength="2000" placeholder="Optional collection note">
                                    @error('payment_details') <span class="text-danger small">{{ $message }}</span> @enderror
                                </div>
                                <div class="payment-collection-grid__actions">
                                    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="send_payment_sms" wire:model="send_sms"><label class="form-check-label small" for="send_payment_sms">{{ __('Send SMS receipt') }}</label></div>
                                    <button class="btn btn-sm btn-success w-100" wire:loading.attr="disabled" wire:target="savePayment"><span wire:loading.remove wire:target="savePayment"><i class="bi bi-check-circle me-1"></i>{{ __('Collect Payment') }}</span><span wire:loading wire:target="savePayment">Saving…</span></button>
                                    @if(in_array($info_data->status, ['pending', 'disable'], true))
                                        <button type="button" class="btn btn-sm btn-outline-primary w-100 mt-2" wire:click="enableSelectedCustomerWithoutPayment" wire:loading.attr="disabled" wire:target="enableSelectedCustomerWithoutPayment">
                                            <i class="bi bi-router me-1"></i>Retry Enable (No Payment)
                                        </button>
                                    @endif
                                </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </x-slot>
                </x-mikrotik.section-form>
            @endif
        </div>
    </div>
</div>

<style>
    .payment-collection-grid {
        display: grid;
        grid-template-columns: minmax(0, 4fr) minmax(0, 5fr) minmax(0, 3fr);
        gap: 1rem;
        width: 100%;
        min-width: 0;
    }

    .payment-collection-grid > div,
    .payment-collection-grid .form-control,
    .payment-collection-grid .form-select {
        min-width: 0;
        max-width: 100%;
        width: 100%;
    }

    @media (max-width: 767.98px) {
        .payment-collection-grid {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    .pos-receipt {
        display: none !important;
    }

    @media print {
        @page {
            size: 80mm auto;
            margin: 3mm;
        }

        body.pos-receipt-printing * {
            visibility: hidden !important;
        }

        body.pos-receipt-printing .pos-receipt-print-target,
        body.pos-receipt-printing .pos-receipt-print-target * {
            visibility: visible !important;
        }

        body.pos-receipt-printing .pos-receipt.d-none.pos-receipt-print-target {
            display: block !important;
            position: absolute !important;
            left: 0 !important;
            top: 0 !important;
            width: 74mm !important;
            margin: 0 auto !important;
            padding: 2mm 1mm !important;
            background: #fff !important;
            color: #111 !important;
            box-shadow: none !important;
            border: 0 !important;
            font-family: Arial, sans-serif !important;
            font-size: 10px !important;
            line-height: 1.4 !important;
        }

        .pos-receipt-print-target .text-muted {
            color: #333 !important;
        }
    }
</style>

@push('scripts')
<script>
    Livewire.on('focusInput', () => {
        document.getElementById('customer_list').focus();
    });

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-pos-print]');
        if (!button) return;

        const receipt = document.querySelector('[data-pos-receipt="' + button.dataset.posPrint + '"]');
        if (!receipt) return;

        document.querySelectorAll('.pos-receipt-print-target').forEach((item) => {
            item.classList.remove('pos-receipt-print-target');
        });

        receipt.classList.add('pos-receipt-print-target');
        document.body.classList.add('pos-receipt-printing');
        window.print();
    });

    window.addEventListener('afterprint', () => {
        document.body.classList.remove('pos-receipt-printing');
        document.querySelectorAll('.pos-receipt-print-target').forEach((item) => {
            item.classList.remove('pos-receipt-print-target');
        });
    });
</script>
@endpush
