<?php

namespace App\Livewire;

use App\Services\NetworkAutomationPolicy;
use Livewire\Component;

class NetworkAutomationPolicySettings extends Component
{
    public bool $enabled = true;
    public bool $reminders_enabled = true;
    public bool $reminder_sms = true;
    public bool $reminder_email = false;
    public bool $reminder_push = false;
    public bool $reminder_voice = false;
    public int $reminder_days_before = 2;
    public bool $secondary_reminder_enabled = false;
    public int $secondary_reminder_days_before = 0;
    public bool $include_payment_link = false;
    public int $payment_link_hours = 48;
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
        $this->reminder_email = $policy['reminder_email'];
        $this->reminder_push = $policy['reminder_push'];
        $this->reminder_voice = $policy['reminder_voice'];
        $this->reminder_days_before = $policy['reminder_days_before'];
        $this->secondary_reminder_enabled = $policy['secondary_reminder_enabled'];
        $this->secondary_reminder_days_before = $policy['secondary_reminder_days_before'];
        $this->include_payment_link = $policy['include_payment_link'];
        $this->payment_link_hours = $policy['payment_link_hours'];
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
            'reminder_email' => ['required', 'boolean'],
            'reminder_push' => ['required', 'boolean'],
            'reminder_voice' => ['required', 'boolean'],
            'reminder_days_before' => ['required', 'integer', 'min:0', 'max:30'],
            'secondary_reminder_enabled' => ['required', 'boolean'],
            'secondary_reminder_days_before' => ['required', 'integer', 'min:0', 'max:30'],
            'include_payment_link' => ['required', 'boolean'],
            'payment_link_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'suspension_timing' => ['required', 'in:exact_expiry,fixed_hour,expiry_end_of_day'],
            'fixed_suspend_time' => ['required', 'date_format:H:i'],
        ]);

        if ($data['secondary_reminder_enabled']
            && $data['secondary_reminder_days_before'] >= $data['reminder_days_before']) {
            $this->addError('secondary_reminder_days_before', 'The second reminder must be closer to expiry than the primary reminder.');
            return;
        }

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
