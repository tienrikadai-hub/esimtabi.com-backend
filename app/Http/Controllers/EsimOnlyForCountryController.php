<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\Esim;
use Illuminate\Http\Request;

class EsimOnlyForCountryController extends Controller
{
    //
    public function search(Request $request)
    {
        $country = $request->query('country');
        $isPhysicalSim = $request->query('is_physical_sim');


        $region = Country::where('name', $country)->first();

        // tìm esim theo on_for_website_type = 1
        $esims = Esim::where('on_for_website_type', $country)->where('is_physical_sim', $isPhysicalSim)
            ->orderBy('product_price', 'asc')
            ->get();
        // Gom nhóm theo số ngày và dung lượng từ product_name
        $grouped = [];

        $dayGroups = [];
        foreach ($esims as $esim) {
            // Tách thông tin số ngày và dung lượng từ product_name
            if (preg_match('/(\d+)\s*Days?.*?(\d+\s*(?:GB|MB))/i', $esim->product_name, $matches)) {
                $days = (int)$matches[1]; // Convert to integer for proper sorting
                $key = translate_name($days . ' Days');

                if (!isset($dayGroups[$days])) {
                    $dayGroups[$days] = $key;
                }

                if (!isset($grouped[$key])) {
                    $grouped[$key] = [];
                }

                $grouped[$key][] = $esim;
            } else {
                // Nếu không khớp pattern thì cho vào nhóm "Khác"
                $grouped['Khác'][] = $esim;
            }
        }

        // Sort by number of days
        ksort($dayGroups);

        // Create new sorted grouped array
        $sortedGrouped = [];
        foreach ($dayGroups as $key) {
            $sortedGrouped[$key] = $grouped[$key];
        }
        if (isset($grouped['Khác'])) {
            $sortedGrouped['Khác'] = $grouped['Khác'];
        }
        $grouped = $sortedGrouped;

        return response()->json([
            'region' => $region,
            'esims' => $grouped,
        ]);
    }


}
