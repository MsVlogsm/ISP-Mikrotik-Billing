<?php

namespace App\Http\Controllers;

use App\Models\UserDashboardLayout;
use Illuminate\Http\Request;

class DashboardLayoutController extends Controller
{
    private const WIDGETS = [
        'daily-expiry',
        'subscriber-health',
        'billing-health',
        'business-split',
        'business-overview',
        'ticket-overview',
        'new-connections',
        'revenue',
        'recent-transactions',
        'router-telemetry',
        'system-status',
        'network-overview',
    ];

    private const TYPES = ['main', 'business', 'network'];

    public function show(string $dashboardType)
    {
        $this->authorizeDashboard($dashboardType);

        $record = UserDashboardLayout::query()
            ->where('user_id', auth()->id())
            ->where('dashboard_type', $dashboardType)
            ->first();

        return response()->json(['layout' => $record?->layout]);
    }

    public function update(Request $request, string $dashboardType)
    {
        $this->authorizeDashboard($dashboardType);

        $validated = $request->validate([
            'layout' => ['required', 'array'],
            'layout.widgets' => ['required', 'array', 'max:20'],
            'layout.widgets.*.visible' => ['required', 'boolean'],
            'layout.widgets.*.order' => ['required', 'integer', 'min:0', 'max:30'],
            'layout.widgets.*.span' => ['required', 'integer', 'in:1,2'],
            'layout.widgets.*.tone' => ['required', 'string', 'in:default,blue,cyan,green,amber,purple,red'],
        ]);

        $allowedWidgets = match ($dashboardType) {
            'business' => ['subscriber-health', 'billing-health', 'business-overview', 'business-split', 'new-connections', 'revenue', 'recent-transactions'],
            'network' => ['router-telemetry', 'system-status', 'network-overview'],
            default => self::WIDGETS,
        };
        $unknown = array_diff(array_keys($validated['layout']['widgets']), $allowedWidgets);
        abort_if($unknown !== [], 422, 'Unknown dashboard widget for this dashboard.');

        $record = UserDashboardLayout::query()->updateOrCreate(
            ['user_id' => auth()->id(), 'dashboard_type' => $dashboardType],
            ['layout' => $validated['layout']]
        );

        return response()->json(['saved' => true, 'layout' => $record->layout]);
    }

    public function destroy(string $dashboardType)
    {
        $this->authorizeDashboard($dashboardType);

        UserDashboardLayout::query()
            ->where('user_id', auth()->id())
            ->where('dashboard_type', $dashboardType)
            ->delete();

        return response()->json(['reset' => true]);
    }

    private function authorizeDashboard(string $dashboardType): void
    {
        abort_unless(in_array($dashboardType, self::TYPES, true), 404);

        $user = auth()->user();
        abort_unless($user && ! $user->hasRole('Reseller'), 403);

        if ($dashboardType === 'business') {
            abort_unless($user->hasRole('Super Admin') || (! $user->hasRole('NOC') && $user->can('payment-collection-report')), 403);
        }

        if ($dashboardType === 'network') {
            abort_unless(
                $user->hasRole('Super Admin')
                || $user->can('view-noc-network')
                || $user->can('network-inventory')
                || $user->can('mikrotik-setup'),
                403
            );
        }
    }
}
