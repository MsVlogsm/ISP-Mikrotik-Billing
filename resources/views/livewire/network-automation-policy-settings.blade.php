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
                <div class="fs-4 fw-bold">{{ $reminders_enabled && $reminder_sms ? $reminder_days_before.' day(s)' : 'Disabled' }}</div>
                <div class="small text-muted">Uses the existing SMS Bridge and reminder template.</div>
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
                    <label class="form-label">Reminder Lead Time</label>
                    <select class="form-select" wire:model="reminder_days_before" @disabled(!$reminders_enabled)>
                        @for ($day = 0; $day <= 30; $day++)
                            <option value="{{ $day }}">{{ $day === 0 ? 'On expiry date' : $day.' day(s) before expiry' }}</option>
                        @endfor
                    </select>
                    @error('reminder_days_before')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6 d-flex align-items-end">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="auto-suspend-reminder-sms" wire:model="reminder_sms" @disabled(!$reminders_enabled)>
                        <label class="form-check-label" for="auto-suspend-reminder-sms">Send reminder through SMS Bridge</label>
                    </div>
                </div>
                <div class="col-12">
                    <div class="alert alert-info mb-0 small">SMS is the currently connected reminder channel. Email, push and voice reminders are not enabled by this policy screen. The reminder runs through the existing scheduled SMS service and its active reminder template.</div>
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
