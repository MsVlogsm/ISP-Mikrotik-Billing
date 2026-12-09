<?php

namespace App\Services;

use App\Models\CustomersInfo;
use App\Models\NetworkReminderLog;
use App\Models\SmsTemplate;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Throwable;
use XLink\SmsBridge\Facades\SmsBridge;

class NetworkReminderService
{
    public function run(): array
    {
        $policy = NetworkAutomationPolicy::current();
        if (! $policy['reminders_enabled']) {
            return ['processed' => 0, 'message' => 'Pre-suspension reminders are disabled.'];
        }

        $channels = array_filter([
            'sms' => $policy['reminder_sms'],
            'email' => $policy['reminder_email'],
            'push' => $policy['reminder_push'],
            'voice' => $policy['reminder_voice'],
        ]);
        if ($channels === []) {
            return ['processed' => 0, 'message' => 'No reminder channels are enabled.'];
        }

        $timezone = config('app.timezone') ?: 'Asia/Dhaka';
        $today = Carbon::now($timezone)->startOfDay();
        $stages = [['key' => 'primary', 'days' => (int) $policy['reminder_days_before']]];
        if ($policy['secondary_reminder_enabled']) {
            $stages[] = ['key' => 'secondary', 'days' => (int) $policy['secondary_reminder_days_before']];
        }

        $template = SmsTemplate::query()->where('template_name', 'reminder')->first();
        if ($template && ! $template->is_active) {
            unset($channels['sms']);
            if ($channels === []) {
                return ['processed' => 0, 'message' => 'The reminder SMS template is disabled and no other channels are enabled.'];
            }
            $template = null;
        }

        $processed = 0;
        CustomersInfo::query()
            ->where('status', 'active')
            ->whereNotNull('ppp_user_id')
            ->whereHas('billing', fn ($query) => $query->autoDisable()->unpaid())
            ->with(['pppUser', 'billing'])
            ->chunkById(200, function ($customers) use ($policy, $channels, $today, $stages, $template, &$processed, $timezone): void {
                foreach ($customers as $customer) {
                    $billing = $customer->billing;
                    if (! $billing || (float) $billing->due_amount <= 0 || ! $billing->auto_disable_date) {
                        continue;
                    }

                    $monthlyBill = (float) $billing->monthly_rent + (float) $billing->additional_charge + (float) $billing->vat;
                    if ($monthlyBill * (int) $billing->auto_disable_month >= (float) $billing->due_amount) {
                        continue;
                    }

                    $expiryDates = [Carbon::parse($billing->auto_disable_date, $timezone)->startOfDay()];
                    if ((int) $billing->auto_disable_month > 0) {
                        $expiryDates[] = $expiryDates[0]->copy()->addMonths((int) $billing->auto_disable_month);
                    }

                    foreach ($stages as $stage) {
                        $expectedDate = $today->copy()->addDays($stage['days']);
                        $matchedExpiry = collect($expiryDates)->first(fn (Carbon $date) => $date->isSameDay($expectedDate));
                        if (! $matchedExpiry) {
                            continue;
                        }

                        $paymentLink = $policy['include_payment_link']
                            ? URL::temporarySignedRoute(
                                'billing.reminder-payment',
                                now()->addHours((int) $policy['payment_link_hours']),
                                ['customer' => $customer->getKey()]
                            )
                            : null;

                        $message = $this->message($customer, $billing, $matchedExpiry, $template, $paymentLink);
                        $voiceMessage = $this->message($customer, $billing, $matchedExpiry, $template, null);
                        foreach (array_keys($channels) as $channel) {
                            $this->deliver($channel, $stage['key'], $customer, $billing, $message, $voiceMessage, $paymentLink, $matchedExpiry);
                        }
                        $processed++;
                    }
                }
            });

        return ['processed' => $processed, 'message' => "Reminder stages processed for {$processed} customer(s). Channel delivery results are stored in reminder history."];
    }

    private function message(CustomersInfo $customer, $billing, Carbon $expiry, ?SmsTemplate $template, ?string $paymentLink): string
    {
        $vars = [
            '{CUSTOMER_NAME}' => (string) $customer->customer_name,
            '{AUTO_TEMPORARY_DAY}' => $expiry->format('d-M-Y'),
            '{ID}' => $customer->customer_unique_id.'('.($customer->pppUser?->username ?? '').')',
            '{DUE_AMOUNT}' => number_format((float) $billing->due_amount, 2, '.', ''),
            '{COMPANY_NAME}' => (string) siteUrlSettings('site_name'),
            '{COMPANY_MOBILE}' => (string) siteUrlSettings('site_phone'),
            '{PAYMENT_LINK}' => $paymentLink ?: '',
        ];

        $message = $template
            ? strtr((string) $template->template, $vars)
            : 'Dear '.$customer->customer_name.', your internet bill of '.$vars['{DUE_AMOUNT}'].' BDT is due. Expiry: '.$expiry->format('d-M-Y').'. Please pay to avoid service interruption.';

        $templateIncludesPaymentLink = $template && str_contains((string) $template->template, '{PAYMENT_LINK}');

        return $paymentLink && ! $templateIncludesPaymentLink
            ? $message.' Pay securely: '.$paymentLink
            : $message;
    }

    private function deliver(string $channel, string $stage, CustomersInfo $customer, $billing, string $message, string $voiceMessage, ?string $paymentLink, Carbon $expiry): void
    {
        $findLog = fn () => NetworkReminderLog::query()
            ->where('customer_code', $customer->customer_unique_id)
            ->whereDate('expiry_date', $expiry->toDateString())
            ->where('reminder_stage', $stage)
            ->where('channel', $channel);

        $log = $findLog()->first();
        $createdForThisAttempt = false;
        if (! $log) {
            try {
                $log = NetworkReminderLog::query()->create([
                    'customer_id' => $customer->id,
                    'customer_code' => $customer->customer_unique_id,
                    'expiry_date' => $expiry->toDateString(),
                    'reminder_stage' => $stage,
                    'channel' => $channel,
                    'status' => 'sending',
                    'attempted_at' => now(),
                ]);
                $createdForThisAttempt = true;
            } catch (QueryException $exception) {
                $log = $findLog()->first();
                if (! $log) {
                    throw $exception;
                }
            }
        }

        if (! $createdForThisAttempt && in_array($log->status, ['sent', 'submitted', 'partial'], true)) {
            return;
        }

        if (! $createdForThisAttempt
            && $log->status === 'sending'
            && $log->attempted_at?->greaterThan(now()->subMinutes(15))) {
            return;
        }

        if (! $createdForThisAttempt) {
            $log->forceFill(['status' => 'sending', 'attempted_at' => now(), 'error_message' => null])->save();
        }

        try {
            $result = match ($channel) {
                'sms' => $this->sendSms($customer, $message),
                'email' => $this->sendEmail($customer, $message),
                'push' => app(FcmPushService::class)->sendTo($customer->pppUser, 'X-Link Billing Reminder', $message, [
                    'type' => 'payment_reminder',
                    'customer_id' => $customer->customer_unique_id,
                    'expiry_date' => $expiry->toDateString(),
                    'payment_link' => $paymentLink ?: '',
                ]),
                'voice' => app(DueCallReminderService::class)->sendForCustomer($customer, $billing, $voiceMessage),
                default => ['ok' => false, 'status' => 'skipped', 'message' => 'Unsupported reminder channel.'],
            };

            $status = $result['status'] ?? (($result['ok'] ?? false) ? 'sent' : 'failed');
            $log->forceFill([
                'status' => in_array($status, ['sent', 'submitted', 'partial'], true)
                    ? $status
                    : (in_array($status, ['no_devices', 'not_configured', 'daily_limit', 'duplicate', 'skipped'], true) ? 'skipped' : 'failed'),
                'error_message' => ($result['ok'] ?? false) ? null : ($result['message'] ?? 'Reminder delivery failed.'),
                'attempted_at' => now(),
                'metadata' => ['provider_status' => $status],
            ])->save();
        } catch (Throwable $exception) {
            report($exception);
            $log->forceFill(['status' => 'failed', 'error_message' => $exception->getMessage(), 'attempted_at' => now()])->save();
        }
    }

    private function sendSms(CustomersInfo $customer, string $message): array
    {
        if (! filled($customer->mobile)) {
            return ['ok' => false, 'status' => 'failed', 'message' => 'Customer has no mobile number.'];
        }
        $response = SmsBridge::to($customer->mobile)->message($message)->send();
        return $response && $response->isSuccessful()
            ? ['ok' => true, 'status' => 'sent', 'message' => 'SMS provider accepted the message.']
            : ['ok' => false, 'status' => 'failed', 'message' => $response?->getMessage() ?: 'SMS provider did not confirm delivery.'];
    }

    private function sendEmail(CustomersInfo $customer, string $message): array
    {
        if (! filter_var($customer->email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'status' => 'failed', 'message' => 'Customer email address is missing or invalid.'];
        }
        Mail::raw($message, fn ($mail) => $mail->to($customer->email)->subject('X-Link Internet Bill Reminder'));
        return ['ok' => true, 'status' => 'sent', 'message' => 'Email accepted by the configured mail transport.'];
    }
}
