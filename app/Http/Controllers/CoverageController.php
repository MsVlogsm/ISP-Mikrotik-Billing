<?php

namespace App\Http\Controllers;

use App\Models\ServiceDistrict;
use Illuminate\Http\Request;

class CoverageController extends Controller
{
    public function index(Request $request)
    {
        $divisions = ServiceDistrict::publicCoverage()
            ->select('division_name')->distinct()->orderBy('division_name')->pluck('division_name');

        $selectedDivision = trim((string) $request->query('division', ''));
        $selectedCityId = $request->integer('city_id');
        $cities = collect();
        $selectedCity = null;

        if ($selectedDivision !== '' && $divisions->contains($selectedDivision)) {
            $cities = ServiceDistrict::publicCoverage()
                ->where('division_name', $selectedDivision)->orderBy('name')
                ->get(['id', 'name', 'coverage_status']);

            if ($selectedCityId > 0) {
                abort_unless($cities->contains('id', $selectedCityId), 404);
                $selectedCity = ServiceDistrict::findOrFail($selectedCityId);
            }
        } elseif ($selectedDivision !== '') {
            abort(404);
        }

        return view('coverage.index', compact('divisions', 'cities', 'selectedDivision', 'selectedCity'));
    }
}
