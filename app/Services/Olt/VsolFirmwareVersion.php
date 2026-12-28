<?php

namespace App\Services\Olt;

class VsolFirmwareVersion
{
    public static function release(mixed $firmware): string
    {
        $firmware = strtoupper(trim((string) ($firmware ?? '')));

        if (preg_match('/^(V\\d+(?:\\.\\d+)*[A-Z]?)(?:[_-]\\d{12})$/', $firmware, $matches)) {
            return $matches[1];
        }

        return $firmware;
    }

    public static function matches(mixed $firmware, string $release): bool
    {
        return self::release($firmware) === strtoupper(trim($release));
    }

    public static function matchesAny(mixed $firmware, array $releases): bool
    {
        foreach ($releases as $release) {
            if (is_string($release) && self::matches($firmware, $release)) {
                return true;
            }
        }

        return false;
    }
}
