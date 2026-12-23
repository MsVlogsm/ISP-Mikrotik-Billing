<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-xs font-semibold uppercase tracking-wider text-primary-600">Customer payment review</p>
            <h2 class="mt-1 text-xl font-bold text-gray-950 dark:text-white">Manual Payment Submission</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Submit cash/bank deposit slips for manual verification by the admin team. Pending submissions do not change your balance or create a paid receipt.</p>
            @if($this->customer)<div class="mt-3 text-sm text-gray-500">Customer: <strong class="text-gray-900 dark:text-white">{{ $this->customer->customer_unique_id }}</strong></div>@endif
        </div>
        @if(!$this->customer)
            <div class="rounded-xl border border-warning-300 bg-warning-50 p-5 text-sm text-warning-800 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-200">Your PPP account is not linked to a customer profile. Contact support to complete the account link.</div>
        @else
            @if(session('submission_success'))<div class="rounded-xl border border-success-300 bg-success-50 p-4 text-sm text-success-800 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-200">{{ session('submission_success') }}</div>@endif
            <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
                <section class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-white/10 dark:bg-gray-900">
                    <h3 class="mb-4 text-base font-bold text-gray-950 dark:text-white">Submit payment proof</h3>
                    <form wire:submit="submit" class="space-y-4">
                        <div><label class="mb-1 block text-sm font-medium">Amount</label><input type="number" step="0.01" min="0.01" max="1000000" wire:model="amount" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-950" required>@error('amount')<p class="mt-1 text-xs text-danger-600">{{ $message }}</p>@enderror</div>
                        <div><label class="mb-1 block text-sm font-medium">Payment Method</label><select wire:model="paymentMethod" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-950"><option value="cash">Cash</option><option value="bank">Bank Deposit</option><option value="bkash">bKash</option><option value="nagad">Nagad</option><option value="rocket">Rocket</option><option value="other">Other</option></select>@error('paymentMethod')<p class="mt-1 text-xs text-danger-600">{{ $message }}</p>@enderror</div>
                        <div><label class="mb-1 block text-sm font-medium">Payment Date &amp; Time</label><input type="datetime-local" wire:model="paidAt" max="{{ now()->format('Y-m-d\TH:i') }}" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-950" required>@error('paidAt')<p class="mt-1 text-xs text-danger-600">{{ $message }}</p>@enderror</div>
                        <div><label class="mb-1 block text-sm font-medium">Transaction / Deposit Reference</label><input type="text" wire:model="transactionReference" maxlength="120" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-950" placeholder="Optional when proof is attached">@error('transactionReference')<p class="mt-1 text-xs text-danger-600">{{ $message }}</p>@enderror</div>
                        <div><label class="mb-1 block text-sm font-medium">Deposit Slip / Receipt (JPG, PNG, PDF · max 5 MB)</label><input type="file" wire:model="proof" accept=".jpg,.jpeg,.png,.pdf" class="block w-full text-sm">@error('proof')<p class="mt-1 text-xs text-danger-600">{{ $message }}</p>@enderror<div wire:loading wire:target="proof" class="mt-1 text-xs text-gray-500">Uploading proof…</div></div>
                        <div><label class="mb-1 block text-sm font-medium">Note</label><textarea wire:model="customerNote" rows="2" maxlength="1000" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-950"></textarea></div>
                        <button type="submit" wire:loading.attr="disabled" class="w-full rounded-lg bg-primary-600 px-4 py-3 text-sm font-semibold text-white hover:bg-primary-500 disabled:opacity-50">Submit for Verification</button>
                    </form>
                </section>
                <section class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-white/10 dark:bg-gray-900">
                    <div class="mb-4 flex items-center justify-between"><h3 class="text-base font-bold text-gray-950 dark:text-white">Submission History</h3><span class="text-xs text-gray-500">Latest 20</span></div>
                    <div class="space-y-3">
                        @forelse($this->submissions as $item)
                            <article class="rounded-xl border border-gray-200 p-4 dark:border-white/10">
                                <div class="flex flex-wrap items-center justify-between gap-2"><strong class="text-lg text-gray-950 dark:text-white">{{ siteUrlSettings('site_currency') ?: '৳' }}{{ number_format((float) $item->amount, 2) }}</strong><span @class(['rounded-full px-3 py-1 text-xs font-semibold','bg-warning-100 text-warning-800 dark:bg-warning-500/15 dark:text-warning-300'=>$item->status==='pending','bg-success-100 text-success-800 dark:bg-success-500/15 dark:text-success-300'=>$item->status==='approved','bg-danger-100 text-danger-800 dark:bg-danger-500/15 dark:text-danger-300'=>$item->status==='rejected'])>{{ ucfirst($item->status) }}</span></div>
                                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ ucfirst($item->payment_method) }} · {{ $item->paid_at?->format('d M Y, h:i A') }}</p>
                                @if($item->transaction_reference)<p class="mt-1 break-all text-xs text-gray-500">Reference: {{ $item->transaction_reference }}</p>@endif
                                @if($item->review_note)<p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Admin note: {{ $item->review_note }}</p>@endif
                            </article>
                        @empty<div class="rounded-xl border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500 dark:border-gray-700">No payment submissions yet.</div>@endforelse
                    </div>
                </section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
