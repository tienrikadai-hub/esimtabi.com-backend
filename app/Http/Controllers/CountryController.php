<?php

namespace App\Http\Controllers;

use App\Models\Country;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CountryController extends Controller
{

    public function index(Request $request)
    {
        $search = strtolower($request->query('q', ''));
        $region = $request->query('region', '');
        $cca2 = $request->query('cca2', '');
        $slug = $request->query('slug', '');

        $query = Country::query();

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('main_name', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%");
            });
        }

        if (!empty($region)) {
            $query->where('region', $region);
        }

        if (!empty($cca2)) {
            $query->where('cca2', $cca2);
        }

        // Special handling for region slugs in metadata fetching
        if (!empty($slug)) {
            // Check if it matches a Country
            $country = Country::where('slug', $slug)->first();

            if ($country) {
                return response()->json([$country]);
            }

            // If not found, check if it matches a Region
            $regionMap = [
                'chau-au' => 'Châu Âu',
                'esim-chau-au' => 'Châu Âu',
                'chau-a' => 'Châu Á',
                'esim-chau-a' => 'Châu Á',
                'dong-nam-a' => 'Đông Nam Á',
                'esim-dong-nam-a' => 'Đông Nam Á',
                'bac-my' => 'Bắc Mỹ',
                'esim-bac-my' => 'Bắc Mỹ',
                'uc' => 'Úc',
                'toan-cau' => 'Toàn Cầu',
            ];

            $cleanSlug = str_replace('esim-', '', strtolower($slug));
            $regionName = $regionMap[$cleanSlug] ?? $regionMap[$slug] ?? null;

            if ($regionName) {
                // Fake a Country object for Metadata/Frontend compatibility
                // Frontend expects: [{ main_name: "..." }]
                $fakeCountry = new \stdClass();
                $fakeCountry->id = 9999;
                $fakeCountry->main_name = $regionName;
                $fakeCountry->name = $regionName;
                $fakeCountry->slug = $slug;
                $fakeCountry->cca2 = strtoupper(substr($cleanSlug, 0, 2));
                $fakeCountry->flag_url = '/images/regions/' . $cleanSlug . '.png';
                return response()->json([$fakeCountry]);
            }

            // Still fallback to query just in case
            $query->where('slug', $slug);
        }

        $countries = $query->get();
        return response()->json($countries);
    }


    public function getTopCountries(): JsonResponse
    {
        $countries = Country::orderByDesc('count_search')
            ->take(10)
            ->get(['id', 'main_name', 'name', 'emoji', 'flag_url', 'count_search', 'cca2', 'slug']);

        return response()->json($countries);
    }

    // update slug
    public function updateSlugCountriesAll(): JsonResponse
    {
        $countries = Country::all();
        foreach ($countries as $country) {
            if (empty($country->slug)) {
                $country->slug = 'esim-' . \Illuminate\Support\Str::slug($country->main_name);
                $country->save(); // Save the updated slug to database
            }
        }

        return response()->json([
            'message' => 'Country đã được cập nhật slug thành công',
            'country' => $countries
        ]);
    }
}
