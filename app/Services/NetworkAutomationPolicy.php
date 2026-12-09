<?php

namespace App\Services;

use App\Models\MainSiteData;
use Carbon\Carbon;

class NetworkAutomationPolicy
{
    public const SETTING_KEY = 'network_automation_policy';

    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'reminders_enabled' => true,
            'reminder_sms' => true,
            'reminder_days_before' => 2,
            // Exact expiry date at 00:00 preserves the existing scheduler behavior.
            'suspension_timing' => 'exact_expiry',
            'fixed_suspend_time' => '23:59',
        ];
    }

    public static function current(): array
    {
        $stored = MainSiteData::getValue(self::SETTING_KEY, []);
        $policy = array_replace(self::defaults(), is_array($stored) ? $stored : []);

        foreach (['enabled', 'reminders_enabled', 'reminder_sms'] as $field) {
            $policy[$field] = filter_var($policy[$field], FILTER_VALIDATE_BOOLEAN);
        }

        $policy['reminder_days_before'] = max(0, min(30, (int) $policy['reminder_days_before']));

        if (! in_array($policy['suspension_timing'], ['exact_expiry', 'fixed_hour', 'expiry_end_of_day'], true)) {
            $policy['suspension_timing'] = 'exact_expiry';
        }

        if (! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', (string) $policy['fixed_suspend_time'])) {
            $policy['fixed_suspend_time'] = '23:59';
        }

        return $policy;
    }

    public static function save(array $values): array
    {
        $policy = [
            'enabled' => (bool) ($values['enabled'] ?? false),
            'reminders_enabled' => (bool) ($values['reminders_enabled'] ?? false),
            'reminder_sms' => (bool) ($values['reminder_sms'] ?? false),
            'reminder_days_before' => max(0, min(30, (int) ($values['reminder_days_before'] ?? 2))),
            'suspension_timing' => in_array(($values['suspension_timing'] ?? ''), ['exact_expiry', 'fixed_hour', 'expiry_end_of_day'], true)
                ? $values['suspension_timing']
                : 'exact_expiry',
            'fixed_suspend_time' => preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', (string) ($values['fixed_suspend_time'] ?? ''))
                ? $values['fixed_suspend_time']
                : '23:59',
        ];

        MainSiteData::setValue(self::SETTING_KEY, $policy);

        return $policy;
    }

    public static function suspensionThreshold(mixed $expiryDate, array $policy, ?string $timezone = null): Carbon
    {
        $timezone = $timezone ?: (config('app.timezone') ?: 'Asia/Dhaka');
        $threshold = Carbon::parse($expiryDate, $timezone);
        $threshold->startOfDay();

        return match ($policy['suspension_timing'] ?? 'exact_expiry') {
            'expiry_end_of_day' => $threshold->endOfDay(),
            'fixed_hour' => self::atFixedHour($threshold, (string) ($policy['fixed_suspend_time'] ?? '23:59')),
            default => $threshold,
        };
    }

    public static function isSuspensionDue(mixed $expiryDate, array $policy, ?Carbon $now = null, ?string $timezone = null): bool
    {
        $timezone = $timezone ?: (config('app.timezone') ?: 'Asia/Dhaka');
        $now = ($now ?: Carbon::now($timezone))->copy()->setTimezone($timezone);

        return $now->greaterThanOrEqualTo(self::suspensionThreshold($expiryDate, $policy, $timezone));
    }

    private static function atFixedHour(Carbon $date, string $time): Carbon
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $date->setTime($hour, $minute, 0);
    }
}
