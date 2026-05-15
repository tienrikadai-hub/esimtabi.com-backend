<?php

namespace App\Http\Controllers;

use App\Models\Esim;
use App\Models\Country;
use Illuminate\Http\Request;

class DebugEsimController extends Controller
{
    public function debugMultiCountrySearch(Request $request)
    {
        $countries = $request->query('countries'); // e.g., "thai-lan,singapore"
        
        if (!$countries) {
            return response()->json(['error' => 'Missing countries parameter'], 400);
        }

        $countrySlugs = explode(',', $countries);
        $resolvedCountries = [];
        
        foreach ($countrySlugs as $slug) {
            $country = Country::where('slug', strtolower(trim($slug)))
                ->orWhere('slug', 'esim-' . strtolower(trim($slug)))
                ->first();
            
            if ($country) {
                $resolvedCountries[] = $country;
            }
        }

        if (count($resolvedCountries) === 0) {
            return response()->json(['error' => 'No countries found'], 404);
        }

        // Get all eSIMs
        $allEsims = Esim::where('le_sim', true)
            ->where('is_fixed', false)
            ->where('product_price', '>', 0)
            ->get();

        $debug = [
            'input_slugs' => $countrySlugs,
            'resolved_countries' => $resolvedCountries->map(function($c) {
                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'main_name' => $c->main_name,
                    'slug' => $c->slug
                ];
            }),
            'total_esims' => $allEsims->count(),
            'sample_esims' => []
        ];

        // Check first 10 eSIMs
        foreach ($allEsims->take(10) as $esim) {
            $matches = [];
            
            foreach ($resolvedCountries as $country) {
                $found = false;
                $searchTerms = [$country->name, $country->main_name];
                
                foreach ($searchTerms as $term) {
                    if (stripos($esim->product_region, $term) !== false) {
                        $found = true;
                        $matches[$country->main_name] = "Found in product_region: $term";
                        break;
                    }
                    
                    if ($esim->supported_countries) {
                        $supported = is_string($esim->supported_countries) 
                            ? json_decode($esim->supported_countries, true) 
                            : $esim->supported_countries;
                        
                        if (is_array($supported)) {
                            foreach ($supported as $sc) {
                                if (stripos($sc, $term) !== false) {
                                    $found = true;
                                    $matches[$country->main_name] = "Found in supported_countries: $sc";
                                    break 2;
                                }
                            }
                        }
                    }
                }
                
                if (!$found) {
                    $matches[$country->main_name] = "NOT FOUND";
                }
            }
            
            $allMatch = !in_array("NOT FOUND", $matches);
            
            $debug['sample_esims'][] = [
                'id' => $esim->id,
                'name' => $esim->product_name_vi ?? $esim->product_name,
                'region' => $esim->product_region,
                'supported_countries' => $esim->supported_countries,
                'matches' => $matches,
                'all_countries_match' => $allMatch
            ];
        }

        return response()->json($debug);
    }
}
