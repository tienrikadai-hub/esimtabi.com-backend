<?php

namespace App\Http\Controllers;

use App\Imports\RegionImport;
use App\Models\Region;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class RegionController extends Controller
{
    public function index(Request $request)
    {
        $name = $request->input('name');
        $perPage = $request->input('per_page', 15);

        $query = Region::query();

        if ($name) {
            $query->where('name', 'like', "%$name%");
        }

        $data = $query->paginate($perPage);

        return response()->json($data);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'total_esim' => 'nullable|string',
            'plan_name' => 'nullable|string',
            'prepaid_card' => 'nullable|string',
            'local_source' => 'nullable|string',
            'telecommunication_providers' => 'nullable|string',
            'network_types' => 'nullable|string',
            'apn' => 'nullable|string',
            'roaming_carrier' => 'nullable|string',
            'coverage_area' => 'nullable|string',
        ]);

        $region = Region::create($data);

        return response()->json($region, 201);
    }

    public function show($id)
    {
        $region = Region::findOrFail($id);
        return response()->json($region);
    }

    public function update(Request $request, $id)
    {
        $region = Region::findOrFail($id);

        $data = $request->validate([
            'name' => 'required|string',
            'total_esim' => 'nullable|string',
            'plan_name' => 'nullable|string',
            'prepaid_card' => 'nullable|string',
            'local_source' => 'nullable|string',
            'telecommunication_providers' => 'nullable|string',
            'network_types' => 'nullable|string',
            'apn' => 'nullable|string',
            'roaming_carrier' => 'nullable|string',
            'coverage_area' => 'nullable|string',
        ]);

        $region->update($data);

        return response()->json($region);
    }

    public function destroy($id)
    {
        $region = Region::findOrFail($id);
        $region->delete();

        return response()->json(null, 204);
    }

    public function importFromExcel(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,csv,xls'
        ]);

        try {
            Excel::import(new RegionImport, $request->file('file'));
            return response()->json(['message' => 'Import thành công!']);
        } catch (Throwable $e) {
            Log::error('Import Excel lỗi: ' . $e->getMessage());
            return response()->json([
                'message' => 'Import thất bại. Vui lòng kiểm tra lại file Excel!',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get eSIMs by region with filters
     */
    public function getEsimsByRegion(Request $request, $id)
    {
        $region = Region::findOrFail($id);
        $perPage = $request->input('per_page', 15);

        $query = $region->esims();

        // Apply filters if provided
        if ($request->has('product_name')) {
            $query->where('product_name', 'like', '%' . $request->input('product_name') . '%');
        }

        if ($request->has('supplier')) {
            $query->where('supplier', $request->input('supplier'));
        }

        if ($request->has('is_buy')) {
            $query->where('is_buy', $request->input('is_buy'));
        }

        // Only show packages visible to customers
        $query->where('csight', 1);

        $esims = $query->paginate($perPage);

        return response()->json([
            'region' => $region,
            'esims' => $esims
        ]);
    }

    /**
     * Get eSIMs by plan name (region name)
     */
    public function getEsimsByPlanName(Request $request)
    {
        $planName = $request->input('plan_name');
        $perPage = $request->input('per_page', 15);

        if (empty($planName)) {
            return response()->json(['message' => 'plan_name is required'], 400);
        }

        // Find region by plan_name
        $region = Region::where('plan_name', $planName)->first();

        if (!$region) {
            return response()->json(['message' => 'Region not found'], 404);
        }

        $query = $region->esims();

        // Apply filters
        if ($request->has('product_name')) {
            $query->where('product_name', 'like', '%' . $request->input('product_name') . '%');
        }

        if ($request->has('supplier')) {
            $query->where('supplier', $request->input('supplier'));
        }

        // Only show packages visible to customers
        $query->where('csight', 1);

        $esims = $query->paginate($perPage);

        return response()->json([
            'region' => $region,
            'esims' => $esims
        ]);
    }

    /**
     * Count packages in a region
     */
    public function countPackages($id)
    {
        $region = Region::findOrFail($id);

        $totalPackages = $region->esims()->count();
        $availablePackages = $region->esims()->where('is_buy', false)->count();
        $soldPackages = $region->esims()->where('is_buy', true)->count();

        // Count by supplier
        $packagesBySupplier = $region->esims()
            ->selectRaw('supplier, COUNT(*) as count')
            ->groupBy('supplier')
            ->get();

        return response()->json([
            'region' => $region,
            'statistics' => [
                'total_packages' => $totalPackages,
                'available_packages' => $availablePackages,
                'sold_packages' => $soldPackages,
                'packages_by_supplier' => $packagesBySupplier
            ]
        ]);
    }

    /**
     * Get all regions with package counts
     */
    public function getRegionsWithCounts(Request $request)
    {
        $perPage = $request->input('per_page', 15);

        $regions = Region::withCount([
            'esims as total_packages',
            'esims as available_packages' => function ($query) {
                $query->where('is_buy', false);
            },
            'esims as sold_packages' => function ($query) {
                $query->where('is_buy', true);
            }
        ])->paginate($perPage);

        return response()->json($regions);
    }

    /**
     * Remove Chinese characters from all text fields in regions
     * Keeps only English characters, numbers, and common punctuation
     */
    public function removeChineseCharacters()
    {
        try {
            $regions = Region::all();
            $updatedCount = 0;

            foreach ($regions as $region) {
                $updated = false;

                // Fields to clean
                $fields = [
                    'name',
                    'plan_name',
                    'prepaid_card',
                    'local_source',
                    'telecommunication_providers',
                    'network_types',
                    'apn',
                    'roaming_carrier',
                    'coverage_area'
                ];

                foreach ($fields as $field) {
                    if (!empty($region->$field)) {
                        $original = $region->$field;
                        $cleaned = $this->cleanChineseText($original);

                        if ($original !== $cleaned) {
                            // Ensure UTF-8 encoding
                            $cleaned = mb_convert_encoding($cleaned, 'UTF-8', 'UTF-8');
                            $region->$field = $cleaned;
                            $updated = true;
                        }
                    }
                }

                if ($updated) {
                    $region->save();
                    $updatedCount++;
                }
            }

            return response()->json([
                'message' => 'Da xoa ky tu tieng Trung thanh cong!',
                'total_regions' => $regions->count(),
                'updated_regions' => $updatedCount
            ], 200, [], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            Log::error('Error removing Chinese characters: ' . $e->getMessage());
            return response()->json([
                'message' => 'Error occurred while removing Chinese characters',
                'error' => $e->getMessage()
            ], 500, [], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * Get region info by product_region (plan_name) from eSIM
     * API 1: Khi click vào gói sim thì xem được thông tin region
     */
    public function getRegionByPlanName(Request $request)
    {
        $planName = $request->input('plan_name');

        if (empty($planName)) {
            return response()->json([
                'success' => false,
                'message' => 'plan_name is required'
            ], 400);
        }

        $region = Region::where('plan_name', $planName)->first();

        if (!$region) {
            return response()->json([
                'success' => false,
                'message' => 'Region not found'
            ], 404);
        }

        // Parse coverage_area to get countries list
        $countries = $this->parseCountriesFromCoverageArea($region->coverage_area);

        // Lấy thông tin flag của các quốc gia
        $countriesWithFlags = $this->getCountriesWithFlags($countries);

        return response()->json([
            'success' => true,
            'data' => [
                'region' => $region,
                'countries' => $countriesWithFlags,
                'total_countries' => count($countriesWithFlags)
            ]
        ]);
    }

    /**
     * Get countries in a region by region ID
     * API 2: Khi click vào region trong bảng region thì hiển thị các quốc gia
     */
    public function getCountriesByRegion($id)
    {
        $region = Region::findOrFail($id);

        // Parse coverage_area to get countries list
        $countries = $this->parseCountriesFromCoverageArea($region->coverage_area);

        // Lấy thông tin flag của các quốc gia
        $countriesWithFlags = $this->getCountriesWithFlags($countries);

        return response()->json([
            'success' => true,
            'data' => [
                'region_id' => $region->id,
                'region_name' => $region->name,
                'plan_name' => $region->plan_name,
                'countries' => $countriesWithFlags,
                'total_countries' => count($countriesWithFlags)
            ]
        ]);
    }

    /**
     * API 2: Get multi-country regions (regions with 2 or more countries)
     * Lấy danh sách các vùng có từ 2 quốc gia trở lên
     */
    /**
     * Get multi-country regions from eSIMs table
     * Lọc từ bảng esims theo product_region để tìm các region có nhiều quốc gia
     */
    public function getMultiCountryRegions(Request $request)
    {
        $perPage = $request->input('per_page', 15);
        $minCountries = 2; // Fixed to avoid noise

        // Defines Major Regions we want to show (Vietnamese Display Name => DB Pattern)
        // Order matters for display
        // Defines Major Regions with Fallback Data
        $majorRegions = [
            'Châu Âu' => [
                'patterns' => ['Europe', 'Euro', '33 Countries'],
                'fallback_count' => 42,
                'fallback_countries' => ['France', 'Germany', 'Italy', 'Spain', 'UK', 'Netherlands', 'Switzerland']
            ],
            'Đông Nam Á' => [
                'patterns' => ['Southeast Asia', 'South East Asia', 'Singapore, Malaysia, Thailand'],
                'fallback_count' => 6,
                'fallback_countries' => ['Singapore', 'Thailand', 'Malaysia', 'Vietnam', 'Indonesia', 'Cambodia']
            ],
            'Châu Á' => [
                'patterns' => ['Asia', 'Asia (High Speed)'],
                'fallback_count' => 32, // Asia usually covers many
                'fallback_countries' => ['Japan', 'Korea', 'China', 'Singapore', 'Thailand', 'Taiwan']
            ],
            'Bắc Mỹ' => [
                'patterns' => ['North America', 'USA, Canada, Mexico'],
                'fallback_count' => 3,
                'fallback_countries' => ['USA', 'Canada', 'Mexico']
            ],
            'Trung Quốc & Hong Kong & Macau' => [
                'patterns' => ['China', 'China, Hong Kong'],
                'fallback_count' => 3,
                'fallback_countries' => ['China', 'Hong Kong', 'Macau']
            ],
            'Úc & New Zealand' => [
                'patterns' => ['Australia', 'Australia, New Zealand'],
                'fallback_count' => 2,
                'fallback_countries' => ['Australia', 'New Zealand']
            ],
        ];

        $results = collect();

        foreach ($majorRegions as $displayName => $config) {
            $patterns = $config['patterns'];
            // Find a representing region in DB
            // We search in Esims first to find a valid product_region
            $matchedProductRegion = null;

            foreach ($patterns as $pattern) {
                $query = \App\Models\Esim::where('product_region', 'like', "%$pattern%")
                    ->where('product_region', 'not like', '%Fixed%'); // Avoid fixed plans if possible

                // Special exclusions to prevent overlapping matches
                if ($pattern === 'Asia') {
                    $query->where('product_region', 'not like', '%Southeast%')
                        ->where('product_region', 'not like', '%Central%');
                }

                $found = $query->value('product_region');

                if ($found) {
                    $matchedProductRegion = $found;
                    break;
                }
            }

            if ($matchedProductRegion) {
                // Get Region info
                $region = Region::where('plan_name', $matchedProductRegion)->first();

                // Fallback if not in Regions table but exists in Esims
                if (!$region) {
                    // create dummy region object from esim data
                    $region = new \stdClass();
                    $region->id = 0; // dummy
                    $region->name = $displayName; // Use our Display Name
                    $region->plan_name = $matchedProductRegion;
                    // Try to get coverage area from an esim
                    $esim = \App\Models\Esim::where('product_region', $matchedProductRegion)->first();
                    $region->coverage_area = $esim ? $esim->product_region : $displayName; // Simplify
                } else {
                    // Override name with our Major Region display name
                    $region->name = $displayName;
                }

                // Calculate Stats
                $esimCount = \App\Models\Esim::where('product_region', $matchedProductRegion)->count();
                $availableCount = \App\Models\Esim::where('product_region', $matchedProductRegion)
                    ->where('is_buy', false)
                    ->count();

                // Get Countries
                $countryList = [];
                $totalCountriesCount = 0;

                if (!empty($region->coverage_area)) {
                    $parsed = $this->parseCountriesFromCoverageArea($region->coverage_area);
                    $countryList = $this->getCountriesWithFlags($parsed);
                    $totalCountriesCount = count($parsed);
                }

                // Fallback logic if coverage_area is empty or count is suspicious (e.g. just the region name itself)
                if ($totalCountriesCount < 2) {
                    $config = $majorRegions[$displayName];
                    $totalCountriesCount = $config['fallback_count'];
                    $countryList = $this->getCountriesWithFlags($config['fallback_countries']);
                }

                $results->push([
                    'id' => $region->id ?? rand(1000, 9999),
                    'name' => $displayName,
                    'slug' => \Illuminate\Support\Str::slug($displayName),
                    'plan_name' => $matchedProductRegion,
                    'product_region' => $matchedProductRegion,
                    'countries' => $countryList, // List for subtitle (first few)
                    'total_countries' => $totalCountriesCount, // Accurate count for badge
                    'coverage_area' => $region->coverage_area,
                    'total_esims' => $esimCount,
                    'available_esims' => $availableCount
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $results,
            'pagination' => [
                'total' => $results->count(),
                'per_page' => $perPage,
                'current_page' => 1,
                'last_page' => 1,
                'from' => 1,
                'to' => $results->count()
            ]
        ]);
    }

    /**
     * Get countries with flag information
     * Lấy thông tin flag của các quốc gia từ bảng countries
     */
    private function getCountriesWithFlags($countryNames)
    {
        $countriesWithFlags = [];

        foreach ($countryNames as $countryName) {
            // Clean country name (remove "and" prefix, trim spaces)
            $cleanName = trim(str_replace('and ', '', $countryName));

            // Tìm country trong database với nhiều điều kiện
            $country = \App\Models\Country::where(function ($query) use ($cleanName, $countryName) {
                // Tìm exact match hoặc partial match
                $query->where('main_name', $cleanName)
                    ->orWhere('name', $cleanName)
                    ->orWhere('main_name', 'LIKE', $cleanName . '%')
                    ->orWhere('name', 'LIKE', $cleanName . '%')
                    ->orWhere('name', 'LIKE', '%' . $cleanName . '%')
                    ->orWhere('main_name', 'LIKE', '%' . $cleanName . '%');
            })->first();

            // Nếu không tìm thấy, thử tìm với tên gốc (có "and")
            if (!$country && $cleanName !== $countryName) {
                $country = \App\Models\Country::where(function ($query) use ($countryName) {
                    $query->where('main_name', 'LIKE', '%' . $countryName . '%')
                        ->orWhere('name', 'LIKE', '%' . $countryName . '%');
                })->first();
            }

            if ($country) {
                $countriesWithFlags[] = [
                    'name' => $countryName,
                    'emoji' => $country->emoji,
                    'flag_url' => $country->flag_url,
                    'cca2' => $country->cca2,
                    'slug' => $country->slug
                ];
            } else {
                // Nếu không tìm thấy trong database, trả về tên quốc gia không có flag
                $countriesWithFlags[] = [
                    'name' => $countryName,
                    'emoji' => null,
                    'flag_url' => null,
                    'cca2' => null,
                    'slug' => null
                ];
            }
        }

        return $countriesWithFlags;
    }

    /**
     * Parse countries from coverage_area text
     * Coverage area format: "Country1, Country2, Country3" or "Country1,Country2,Country3"
     */
    private function parseCountriesFromCoverageArea($coverageArea)
    {
        if (empty($coverageArea)) {
            return [];
        }

        // Remove special characters (Chinese comma, etc.)
        $coverageArea = str_replace(['、', '，'], ',', $coverageArea);

        // Split by comma and clean up
        $countries = explode(',', $coverageArea);

        // Clean and filter countries
        $countries = array_map(function ($country) {
            // Remove "and" prefix and trim
            $country = trim($country);
            $country = preg_replace('/^and\s+/i', '', $country);
            return trim($country);
        }, $countries);

        // Remove empty values and special characters only entries
        $countries = array_filter($countries, function ($country) {
            // Remove if empty or only contains special characters
            return !empty($country) && preg_match('/[a-zA-Z]/', $country);
        });

        // Re-index array
        return array_values($countries);
    }

    /**
     * Clean Chinese characters from text
     * Removes Chinese/Japanese/Korean characters, special characters and extra spaces
     */
    private function cleanChineseText($text)
    {
        if (empty($text)) {
            return $text;
        }

        // Ensure proper UTF-8 encoding first
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'auto');
        }

        // Remove Chinese characters (CJK Unified Ideographs)
        // Unicode ranges: \x{4E00}-\x{9FFF} (Chinese), \x{3040}-\x{309F} (Hiragana), \x{30A0}-\x{30FF} (Katakana)
        $text = preg_replace('/[\x{4E00}-\x{9FFF}\x{3040}-\x{309F}\x{30A0}-\x{30FF}\x{3400}-\x{4DBF}\x{20000}-\x{2A6DF}\x{2A700}-\x{2B73F}\x{2B740}-\x{2B81F}\x{2B820}-\x{2CEAF}\x{F900}-\x{FAFF}\x{2F800}-\x{2FA1F}]/u', '', $text);

        // Remove backticks, question marks and other special characters
        $text = str_replace(['`', '?', '？', '｀'], '', $text);

        // Remove patterns like "?China)" or "?Singapore)" - question mark followed by text in parentheses
        $text = preg_replace('/\?\w+\)/u', '', $text);

        // Remove parentheses that might be empty or have only spaces after removing Chinese
        $text = preg_replace('/\(\s*\)|\[\s*\]|\{\s*\}/u', '', $text);

        // Remove any remaining parentheses with only special characters inside
        $text = preg_replace('/\([^\w\s]*\)/u', '', $text);

        // Remove any standalone special characters that might remain
        $text = preg_replace('/[`?？｀]+/u', '', $text);

        // Clean up multiple commas
        $text = preg_replace('/[,，]+/', ',', $text);

        // Clean up multiple spaces
        $text = preg_replace('/\s+/', ' ', $text);

        // Remove leading/trailing spaces and commas
        $text = trim($text, " \t\n\r\0\x0B,，");

        // Remove trailing commas and spaces
        $text = preg_replace('/[,，]\s*$/', '', $text);
        $text = preg_replace('/^[,，]\s*/', '', $text);

        // Remove commas at the beginning of words after spaces
        $text = preg_replace('/\s+[,，]+\s*/', ' ', $text);

        // Clean up any remaining backticks or question marks between words
        $text = preg_replace('/\s+[`?]+\s+/', ' ', $text);

        // Final cleanup and ensure valid UTF-8
        $text = trim($text);

        // Remove any remaining invalid UTF-8 sequences
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');

        return $text;
    }
}
