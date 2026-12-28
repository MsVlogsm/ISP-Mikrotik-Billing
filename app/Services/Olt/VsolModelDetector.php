<?php

namespace App\Services\Olt;

use RuntimeException;

class VsolModelDetector
{
    public function detect(string $output): array
    {
        $normalized = strtoupper(preg_replace('/\s+/', ' ', trim($output)));
        $evidence = $this->parseVersionEvidence($output);
        $versionModel = strtoupper(trim((string) ($evidence['model'] ?? '')));
        if ($versionModel !== '') {
            $versionMatches = [];
            foreach (config('olt_vsol.profiles', []) as $key => $profile) {
                $models = array_map('strtoupper', array_map('strval', (array) ($profile['models'] ?? [])));
                if (in_array($versionModel, $models, true)) {
                    $versionMatches[] = [
                        'key' => $key,
                        'models' => $profile['models'] ?? [],
                        'label' => $profile['label'] ?? $key,
                    ];
                }
            }

            if (count($versionMatches) === 1 && count($versionMatches[0]['models']) === 1) {
                return [
                    'status' => 'detected',
                    'profile' => $versionMatches[0]['key'],
                    'model' => $versionMatches[0]['models'][0],
                    'label' => $versionMatches[0]['label'],
                    'evidence' => $evidence,
                ];
            }

            if (count($versionMatches) > 1) {
                return ['status' => 'ambiguous', 'matches' => $versionMatches, 'evidence' => $evidence];
            }
        }

        $matches = [];

        foreach (config('olt_vsol.profiles', []) as $key => $profile) {
            foreach (($profile['detect'] ?? []) as $pattern) {
                if (@preg_match($pattern, $normalized) === 1) {
                    $matches[] = ['key' => $key, 'models' => $profile['models'] ?? [], 'label' => $profile['label'] ?? $key];
                    break;
                }
            }
        }

        $matches = collect($matches)->unique('key')->values()->all();

        if (count($matches) === 1 && count($matches[0]['models']) === 1) {
            return [
                'status' => 'detected',
                'profile' => $matches[0]['key'],
                'model' => $matches[0]['models'][0],
                'label' => $matches[0]['label'],
                'evidence' => $evidence,
            ];
        }

        if (count($matches) > 1) {
            return ['status' => 'ambiguous', 'matches' => $matches, 'evidence' => $evidence];
        }

        return ['status' => 'unknown', 'evidence' => $evidence];
    }

    private function parseVersionEvidence(string $output): array
    {
        $fields = [
            'serial_no' => '/^\s*OLT Serial Number:\s*([A-Z0-9-]+)/im',
            'model' => '/^\s*OLT Device Model:\s*([A-Z0-9.-]+)/im',
            'hardware_version' => '/^\s*Hardware Version:\s*([A-Z0-9.-]+)/im',
            'software_version' => '/^\s*Software Version:\s*([A-Z0-9._-]+)/im',
            'rootfs' => '/^\s*Current Kernel \+ Rootfs:\s*([A-Z0-9_-]+)/im',
        ];
        $evidence = [];

        foreach ($fields as $field => $pattern) {
            $evidence[$field] = preg_match($pattern, $output, $matches) === 1
                ? trim($matches[1])
                : null;
        }

        return $evidence;
    }
}
