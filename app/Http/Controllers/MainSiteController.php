<?php

namespace App\Http\Controllers;

use App\Models\MainSiteData;
use App\Models\PackageList;
use App\Models\SalesQuery;
use Illuminate\Http\Request;

class MainSiteController extends Controller
{
    public function index()
    {
        $siteData = MainSiteData::getActive();
        $packages = PackageList::orderBy('sort_order')
            ->where('show_on_site', true)
            ->limit(10)
            ->get();

        $reviews = \App\Models\CustomerReview::with(['pppUser.customer'])
            ->where('show_on_site', true)
            ->latest()
            ->get();

        // Record the visitor hit
        try {
            \App\Models\SiteVisitor::create([
                'ip_address' => request()->ip(),
                'visited_date' => now()->toDateString(),
            ]);
        } catch (\Exception $e) {
            // Log warning but prevent app crash on DB errors
            \Log::warning('Visitor tracking failed: ' . $e->getMessage());
        }

        $uniqueVisitors = 2000 + \App\Models\SiteVisitor::distinct('ip_address')->count();
        $totalVisits = 5000 + \App\Models\SiteVisitor::count();

        return view('main-site', compact('siteData', 'packages', 'reviews', 'uniqueVisitors', 'totalVisits'));
    }

    public function allPackages()
    {
        $siteData = MainSiteData::getActive();
        $packages = PackageList::orderBy('sort_order')
            ->where('show_on_site', true)
            ->get();

        // Record the visitor hit
        try {
            \App\Models\SiteVisitor::create([
                'ip_address' => request()->ip(),
                'visited_date' => now()->toDateString(),
            ]);
        } catch (\Exception $e) {
            \Log::warning('Visitor tracking failed in allPackages: ' . $e->getMessage());
        }

        $uniqueVisitors = 2000 + \App\Models\SiteVisitor::distinct('ip_address')->count();
        $totalVisits = 5000 + \App\Models\SiteVisitor::count();

        return view('all-packages', compact('siteData', 'packages', 'uniqueVisitors', 'totalVisits'));
    }

    public function storeConnectionRequest(Request $request)
    {
        $data = $request->validate([
            'prospect_name' => ['required', 'string', 'max:160'],
            'mobile1' => ['required', 'string', 'min:5', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'connection_type' => ['required', 'in:Home (PPPoE),Office (PPPoE),Corporate,Shared / Wi-Fi,Other'],
            'package_id' => ['nullable', 'integer', 'exists:package_lists,id'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:today'],
            'district' => ['nullable', 'string', 'max:100'],
            'thana' => ['nullable', 'string', 'max:100'],
            'area_id' => ['nullable', 'string', 'max:80'],
            'area_text' => ['nullable', 'string', 'max:160'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        SalesQuery::create([
            ...$data,
            'lead_source' => 'Company Website',
            'priority' => 'medium',
            'status' => 'new',
        ]);

        return redirect()->to(url('/').'#connection-request')
            ->with('connection_request_sent', true);
    }
}
