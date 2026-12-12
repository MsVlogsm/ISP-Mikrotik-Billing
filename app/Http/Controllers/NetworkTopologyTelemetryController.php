<?php

namespace App\Http\Controllers;

use App\Services\NetworkTopologyTelemetryService;
use Illuminate\Http\JsonResponse;

class NetworkTopologyTelemetryController extends Controller
{
    public function __invoke(NetworkTopologyTelemetryService $telemetry): JsonResponse
    {
        abort_unless(hasAccess(['Super Admin'], ['mikrotik-setup', 'network-inventory']), 403);

        return response()->json($telemetry->snapshot());
    }
}
