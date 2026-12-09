<?php

namespace App\Livewire;

use App\Services\NetworkAutomationPolicy;
use Livewire\Component;

class NetworkAutomationPolicySettings extends Component
{
    public bool $enabled = true;
    public bool $reminders_enabled = true;
    public bool $reminder_sms = true;
    public int $reminder_days_before = 2;
    public string $suspension_timing = 'exact_expiry';
    public string $fixed_suspend_time = '23:59';
    public bool $saved = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['Super Admin', 'Admin']), 403);

        $policy = NetworkAutomationPolicy::current();
        $this->enabled = $policy['enabled'];
        $this->reminders_enabled = $policy['reminders_enabled'];
        $this->reminder_sms = $policy['reminder_sms'];
        $this->reminder_days_before = $policy['reminder_days_before'];
        $this->suspension_timing = $policy['suspension_timing'];
        $this->fixed_suspend_time = $policy['fixed_suspend_time'];
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['Super Admin', 'Admin']), 403);

        $data = $this->validate([
            'enabled' => ['required', 'boolean'],
            'reminders_enabled' => ['required', 'boolean'],
            'reminder_sms' => ['required', 'boolean'],
            'reminder_days_before' => ['required', 'integer', 'min:0', 'max:30'],
            'suspension_timing' => ['required', 'in:exact_expiry,fixed_hour,expiry_end_of_day'],
            'fixed_suspend_time' => ['required', 'date_format:H:i'],
        ]);

        NetworkAutomationPolicy::save($data);
        $this->saved = true;
        session()->flash('automation_policy_message', 'Auto Suspend policy saved.');
    }

    public function render()
    {
        return view('livewire.network-automation-policy-settings', [
            'policy' => NetworkAutomationPolicy::current(),
        ])->layout('layouts.app');
    }
}
