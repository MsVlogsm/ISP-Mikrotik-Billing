<div class="container-fluid px-1">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <div class="text-uppercase text-muted small fw-semibold">Operation Centre</div>
            <h3 class="mb-1">Auto Suspend Policy</h3>
            <div class="text-muted small">Configure the global schedule used by the existing customer suspension worker.</div>
        </div>
        <a href="{{ route('device-manager') }}" class="btn btn-outline-secondary">Device Manager</a>
    </div>

    @if (session('automation_policy_message'))<div class="alert alert-success">{{ session('automation_policy_message') }}</div>@endif

    <div class="row g-3 mb-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <div class="small text-muted">Automatic Suspension</div>
                <div class="fs-4 fw-bold {{ $enabled ? 'text-success' : 'text-secondary' }}">{{ $enabled ? 'Enabled' : 'Paused' }}</div>
                <div class="small text-muted">A global pause does not change individual customer expiry dates or billing records.</div>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <div class="small text-muted">Pre-Suspension Reminder</div>
                <div class="fs-4 fw-bold">{{ $reminders_enabled ? $reminder_days_before.' day(s)' : 'Disabled' }}</div>
                <div class="small text-muted">Channels: {{ collect(['SMS'=>$reminder_sms,'Email'=>$reminder_email,'Push'=>$reminder_push,'Voice'=>$reminder_voice])->filter()->keys()->implode(', ') ?: 'None' }}</div>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <div class="small text-muted">Suspension Timing</div>
                <div class="fs-5 fw-bold">{{ $suspension_timing === 'expiry_end_of_day' ? 'End of expiry day' : ($suspension_timing === 'fixed_hour' ? 'Fixed hour' : 'Exact expiry date') }}</div>
                <div class="small text-muted">{{ $suspension_timing === 'fixed_hour' ? $fixed_suspend_time : 'Timezone: '.(config('app.timezone') ?: 'Asia/Dhaka') }}</div>
            </div></div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-semibold">Global Automation Rules</div>
        <div class="card-body">
            <form wire:submit="save" class="row g-3">
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="auto-suspend-enabled" wire:model="enabled">
                        <label class="form-check-label fw-semibold" for="auto-suspend-enabled">Enable automatic suspension</label>
                    </div>
                    <div class="small text-muted ms-4">When paused, the scheduled worker will not issue automatic MikroTik disable actions. Manual customer enable/disable actions remain separate.</div>
                    @error('enabled')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>

                <div class="col-12"><hr class="my-1"></div>

                <div class="col-md-6">
                    <label class="form-label fw-semibold">Suspension Timing</label>
                    <select class="form-select" wire:model.live="suspension_timing">
                        <option value="exact_expiry">Exact expiry date (existing behavior)</option>
                        <option value="fixed_hour">Fixed hour on expiry date</option>
                        <option value="expiry_end_of_day">After the expiry day ends</option>
                    </select>
                    @error('suspension_timing')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                @if ($suspension_timing === 'fixed_hour')
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Suspension Time</label>
                        <input type="time" class="form-control" wire:model="fixed_suspend_time" required>
                        @error('fixed_suspend_time')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                @endif

                <div class="col-12"><hr class="my-1"></div>

                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="auto-suspend-reminders" wire:model="reminders_enabled">
                        <label class="form-check-label fw-semibold" for="auto-suspend-reminders">Enable pre-suspension reminders</label>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Primary Reminder Lead Time</label>
                    <select class="form-select" wire:model="reminder_days_before" @disabled(!$reminders_enabled)>
                        @for ($day = 0; $day <= 30; $day++)
                            <option value="{{ $day }}">{{ $day === 0 ? 'On expiry date' : $day.' day(s) before expiry' }}</option>
                        @endfor
                    </select>
                    @error('reminder_days_before')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">Primary Reminder Channels</label>
                    <div class="d-flex flex-wrap gap-4">
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="reminder-sms" wire:model="reminder_sms" @disabled(!$reminders_enabled)><label class="form-check-label" for="reminder-sms">SMS Bridge</label></div>
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="reminder-email" wire:model="reminder_email" @disabled(!$reminders_enabled)><label class="form-check-label" for="reminder-email">Email</label></div>
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="reminder-push" wire:model="reminder_push" @disabled(!$reminders_enabled)><label class="form-check-label" for="reminder-push">Mobile Push</label></div>
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="reminder-voice" wire:model="reminder_voice" @disabled(!$reminders_enabled)><label class="form-check-label" for="reminder-voice">Voice Call</label></div>
                    </div>
                    @error('reminder_sms')<div class="text-danger small">{{ $message }}</div>@enderror
                    @error('reminder_email')<div class="text-danger small">{{ $message }}</div>@enderror
                    @error('reminder_push')<div class="text-danger small">{{ $message }}</div>@enderror
                    @error('reminder_voice')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>

                <div class="col-12"><hr class="my-1"></div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="secondary-reminder-enabled" wire:model="secondary_reminder_enabled" @disabled(!$reminders_enabled)>
                        <label class="form-check-label fw-semibold" for="secondary-reminder-enabled">Enable second reminder</label>
                    </div>
                    <div class="small text-muted">The second reminder must be scheduled closer to expiry than the primary reminder.</div>
                </div>
                @if ($secondary_reminder_enabled)
                    <div class="col-md-6">
                        <label class="form-label">Second Reminder Lead Time</label>
                        <select class="form-select" wire:model="secondary_reminder_days_before" @disabled(!$reminders_enabled)>
                            @for ($day = 0; $day <= 30; $day++)
                                <option value="{{ $day }}">{{ $day === 0 ? 'On expiry date' : $day.' day(s) before expiry' }}</option>
                            @endfor
                        </select>
                        @error('secondary_reminder_days_before')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="small text-muted mb-2">Uses the primary reminder channel selections above. Each stage is logged separately to prevent duplicate dispatch.</div>
                    </div>
                @endif

                <div class="col-12"><hr class="my-1"></div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="reminder-payment-link" wire:model="include_payment_link" @disabled(!$reminders_enabled)>
                        <label class="form-check-label fw-semibold" for="reminder-payment-link">Include secure customer payment link</label>
                    </div>
                    <div class="small text-muted">The signed link only shows the latest due balance; customers must still sign in to the portal to pay.</div>
                </div>
                @if ($include_payment_link)
                    <div class="col-md-6">
                        <label class="form-label">Payment Link Validity</label>
                        <select class="form-select" wire:model="payment_link_hours" @disabled(!$reminders_enabled)>
                            <option value="12">12 hours</option>
                            <option value="24">24 hours</option>
                            <option value="48">48 hours</option>
                            <option value="72">72 hours</option>
                            <option value="168">7 days</option>
                        </select>
                        @error('payment_link_hours')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                @endif
                <div class="col-12">
                    <div class="alert alert-info mb-0 small">SMS uses the existing SMS Bridge/template. Voice calls use the configured Protiddhoni/Twilio reminder provider. Push requires Firebase service-account settings and a registered app device token. Disabled or unconfigured channels are recorded as skipped rather than reported as sent.</div>
                </div>

                <div class="col-12 d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <div class="small text-muted">Successful payments continue to use the existing payment service to restore eligible customer connectivity. Manual grace remains controlled by each customer's recorded grace date.</div>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save Auto Suspend Policy</button>
                </div>
                @error('saved')<div class="text-danger small">{{ $message }}</div>@enderror
            </form>
        </div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <strong>Suspended Profile / Walled Garden</strong>
                <p class="text-muted small mt-2 mb-3">The existing MikroTik setup keeps walled-garden configuration in its dedicated module. This policy page does not overwrite router profiles or credentials.</p>
                <a href="{{ route('mikrotik-walled-garden') }}" class="btn btn-sm btn-outline-primary">Open Walled Garden Setup</a>
            </div></div>
        </div>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <strong>Existing Per-Customer Controls</strong>
                <p class="text-muted small mt-2 mb-0">Customer Auto Disable, expiry, grace date and prepaid paid-through protection remain in the existing customer and payment workflows. This policy only controls the global worker and reminder schedule.</p>
            </div></div>
        </div>
    </div>
</div>
