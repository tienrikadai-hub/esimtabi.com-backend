<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\Esim;
use App\Models\Country;
use App\Models\Region;
use Google\Client as Google_Client;
use Google\Service\Sheets as Google_Service_Sheets;
use Google\Service\Sheets\ValueRange as Google_Service_Sheets_ValueRange;
use Google\Service\Sheets\ClearValuesRequest as Google_Service_Sheets_ClearValuesRequest;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\FromArray;
use Illuminate\Support\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use App\Services\EsimImportService;

class EsimImportController extends Controller
{
    public function import()
    {
        $apiUrl = env('API_SYNC_ESIM_PACKAGE', 'https://fmshippingsys.fastmove.com.tw/Api/QuoteMg/myQueryAll');

        try {
            $response = Http::timeout(120)
                ->withoutVerifying()
                ->post($apiUrl, [
                    'merchantId' => env('ESIM_API_MERCHANT_ID', ''),
                    'encStr' => env('ESIM_API_ENC_STR', ''),
                ]);

            if (!$response->successful()) {
                return response()->json([
                    'error' => 'Gọi API thất bại',
                    'status' => $response->status(),
                ], 500);
            }

            $items = $response->json();

            if (!isset($items['prodList']) || !is_array($items['prodList'])) {
                return response()->json(['error' => 'Invalid JSON structure'], 422);
            }

            $rate = env('CNY_TO_VND', 3500);
            $chunks = array_chunk($items['prodList'], 100);

            foreach ($chunks as $chunk) {
                foreach ($chunk as $item) {
                    if (($item['productId'] ?? null) === 'N/A') {
                        continue;
                    }

                    $productName = $item['productName'] ?? null;

                    $priceCNY = isset($item['productPrice']) ? (float) $item['productPrice'] : 0;
                    $priceVND = (int) round($priceCNY * $rate);

                    Esim::updateOrCreate(
                        ['wmproduct_id' => $item['wmproductId']],
                        [
                            'product_id' => $item['productId'] ?? null,
                            'product_name' => $productName,
                            'product_name_vi' => '',
                            'product_name_lang' => $item['productNamelang'] ?? null,
                            'product_region' => $item['productRegion'] ?? null,
                            'product_type' => $item['productType'] ?? null,
                            'product_price' => $priceVND,
                            'product_c_price' => $item['productPrice'] ?? null,
                            'csight' => $item['csight'] ?? null,
                            'le_sim' => $item['leSIM'] ?? null,
                            'supplier' => 'fastmove',
                        ]
                    );
                }

                usleep(300000); // nghỉ 0.3 giây mỗi chunk để tránh overload (300ms)
            }

            return response()->json(['message' => 'Đã import và xử lý xong dữ liệu eSIM']);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Lỗi: ' . $e->getMessage()], 500);
        }
    }

    public function search(Request $request)
    {
        $idsString = $request->query('ids');
        $regionString = urldecode($request->query('region'));

        $query = Esim::query();
        $country = null;

        // CASE 1: Search by IDs (Bulk Search)
        if ($idsString) {
            $ids = explode(',', $idsString);
            $query->whereIn('id', $ids);

            // Create a dummy representative region for bulk search
            $country = (object) [
                'id' => 0,
                'main_name' => 'Danh sách đã chọn',
                'name' => 'Selected Packages',
                'cca2' => 'MULTI',
                'flag_url' => 'https://flagcdn.com/w160/un.png'
            ];

            // Override resolvedRegions to be empty so loop below doesn't run or is skipped
            $resolvedRegions = [];

        } elseif ($regionString) {
            // CASE 2: Search by Region (Existing Logic)
            $regionSlugs = explode(',', $regionString);
            $resolvedRegions = [];

            foreach ($regionSlugs as $slug) {
                $slug = trim($slug);
                if (empty($slug))
                    continue;

                // 1. Tìm trong bảng Country
                $country = Country::where('slug', strtoupper($slug))
                    ->orWhere('slug', 'esim-' . strtolower($slug))
                    ->orWhere('slug', strtolower($slug))
                    ->first();

                // 2. Nếu không tìm thấy Country, tìm trong bảng Region (hoặc map thủ công)
                if (!$country) {
                    $cleanSlug = str_replace('esim-', '', strtolower($slug));

                    // Map slug -> English Name (DB Value)
                    $dbMap = [
                        'chau-au' => 'Europe',
                        'chau-a' => 'Asia',
                        'dong-nam-a' => 'Southeast Asia',
                        'bac-my' => 'North America',
                        'uc' => 'Australia',
                        'toan-cau' => 'Worldwide',
                    ];

                    // Map slug -> Vietnamese Name (Display Value)
                    $displayMap = [
                        'chau-au' => 'Châu Âu',
                        'chau-a' => 'Châu Á',
                        'dong-nam-a' => 'Đông Nam Á',
                        'bac-my' => 'Bắc Mỹ',
                        'uc' => 'Úc & New Zealand',
                        'toan-cau' => 'Toàn Cầu',
                    ];

                    $dbName = $dbMap[$cleanSlug] ?? $dbMap[$slug] ?? null;
                    $displayName = $displayMap[$cleanSlug] ?? $displayMap[$slug] ?? $dbName;

                    if ($dbName) {
                        $regionModel = Region::where('name', 'like', "%$dbName%")
                            ->orWhere('plan_name', 'like', "%$dbName%")
                            ->first();

                        if ($regionModel) {
                            $country = new \stdClass();
                            $country->id = $regionModel->id;
                            $country->main_name = $displayName;
                            $country->name = $regionModel->name;
                            $country->db_name = $dbName;
                            $country->cca2 = strtoupper(substr($cleanSlug, 0, 2));
                            $country->flag_url = '/images/regions/' . $cleanSlug . '.png';
                            $country->count_search = 0;
                        } else {
                            $country = new \stdClass();
                            $country->id = 9999;
                            $country->main_name = $displayName;
                            $country->name = $dbName;
                            $country->db_name = $dbName;
                            $country->cca2 = strtoupper(substr($cleanSlug, 0, 2));
                            $country->flag_url = '/images/regions/' . $cleanSlug . '.png';
                            $country->count_search = 0;
                        }
                    }
                }

                if ($country) {
                    if ($country instanceof Country) {
                        $country->increment('count_search');
                    }
                    $resolvedRegions[] = $country;
                }
            }
        } else {
            return response()->json(['error' => 'Thiếu tham số region hoặc ids'], 400);
        }

        if (empty($resolvedRegions) && !$idsString) {
            return response()->json(['error' => 'Không tìm thấy quốc gia hoặc khu vực'], 404);
        }

        // Lấy danh sách eSIM

        // Mapping Vietnamese names to English for better coverage search
        $viToEn = [
            'Pháp' => 'France',
            'Đức' => 'Germany',
            'Ý' => 'Italy',
            'Tây Ban Nha' => 'Spain',
            'Vương quốc Anh' => 'United Kingdom',
            'Anh' => 'United Kingdom',
            'Mỹ' => 'United States',
            'Hoa Kỳ' => 'United States',
            'Nhật Bản' => 'Japan',
            'Hàn Quốc' => 'South Korea',
            'Đài Loan' => 'Taiwan',
            'Trung Quốc' => 'China',
            'Thái Lan' => 'Thailand',
            'Singapore' => 'Singapore',
            'Malaysia' => 'Malaysia',
            'Úc' => 'Australia',
            'Canada' => 'Canada',
            'Ấn Độ' => 'India',
            'Indonesia' => 'Indonesia',
            'Campuchia' => 'Cambodia',
            'Lào' => 'Laos',
            'Myanmar' => 'Myanmar',
            'Philippines' => 'Philippines',
            'Hồng Kông' => 'Hong Kong',
            'Hong Kong' => 'Hong Kong',
            'Ma Cao' => 'Macau',
            'Macau' => 'Macau',
            'Nga' => 'Russia',
            'Thụy Sĩ' => 'Switzerland',
            'Thổ Nhĩ Kỳ' => 'Turkey',
            'Thụy Điển' => 'Sweden',
            'Bồ Đào Nha' => 'Portugal',
            'Hà Lan' => 'Netherlands',
            'Bỉ' => 'Belgium',
            'Áo' => 'Austria',
            'New Zealand' => 'New Zealand',
            'Hy Lạp' => 'Greece',
            'Hungary' => 'Hungary',
            'Iceland' => 'Iceland',
            'Ireland' => 'Ireland',
            'Luxembourg' => 'Luxembourg',
            'Ba Lan' => 'Poland',
            'Cộng hòa Séc' => 'Czech Republic',
            'Séc' => 'Czech Republic',
            'Romania' => 'Romania',
            'Slovakia' => 'Slovakia',
            'Slovenia' => 'Slovenia',
            'Đan Mạch' => 'Denmark',
            'Phần Lan' => 'Finland',
            'Na Uy' => 'Norway',
            'Mông Cổ' => 'Mongolia',
            'Nepal' => 'Nepal',
            'Sri Lanka' => 'Sri Lanka',
            'Bangladesh' => 'Bangladesh',
            'Pakistan' => 'Pakistan',
            'Israel' => 'Israel',
            'UAE' => 'UAE',
            'Qatar' => 'Qatar',
            'Saudi Arabia' => 'Saudi Arabia',
            'Nam Phi' => 'South Africa',
            'Ai Cập' => 'Egypt',
            'Brazil' => 'Brazil',
            'Argentina' => 'Argentina',
            'Miến Điện' => 'Myanmar',
            'Mạch' => 'Denmark',
            'TBN' => 'Spain',
            'UK' => 'United Kingdom',
            'US' => 'United States',
            'USA' => 'United States',
            'Dubai' => 'UAE',
            // Add more common variations
            'Việt Nam' => 'Vietnam',
            'Vietnam' => 'Vietnam',
            'Thai Lan' => 'Thailand',
            'Sing' => 'Singapore',
        ];

        // Build search terms for each country
        $searchTerms = [];
        foreach ($resolvedRegions as $country) {
            $searchName = ($country instanceof Country) ? $country->name : ($country->db_name ?? $country->name);
            $searchMainName = ($country instanceof Country) ? $country->main_name : null;

            $terms = [];

            // Add main search name
            if ($searchName) {
                $terms[] = $searchName;
            }

            // Add main name (Vietnamese)
            if ($searchMainName && $searchMainName !== $searchName) {
                $terms[] = $searchMainName;
            }

            // Add English mapping
            if (isset($viToEn[$searchName])) {
                $terms[] = $viToEn[$searchName];
            }
            if ($searchMainName && isset($viToEn[$searchMainName])) {
                $terms[] = $viToEn[$searchMainName];
            }

            // Remove duplicates
            $terms = array_unique($terms);

            $searchTerms[] = $terms;
        }

        // Get all potential eSIMs first
        $allEsims = $query->where('le_sim', true)
            ->where('is_fixed', false)
            ->where('product_price', '>', 0)
            ->where('csight', 1) // Chỉ hiện gói khách hàng được phép thấy
            ->orderBy('product_price', 'asc')
            ->get();

        \Log::info('Multi-country search', [
            'total_esims' => $allEsims->count(),
            'search_terms' => $searchTerms,
            'resolved_regions' => array_map(function ($r) {
                return $r instanceof Country ? $r->name : ($r->name ?? 'unknown');
            }, $resolvedRegions)
        ]);

        // 1. Identify direct search terms for "Local" check
        $directTerms = collect($searchTerms)->flatten()->filter(function ($t) {
            return !empty(trim($t));
        })->map(fn($t) => trim($t))->all();

        // 2. Initial filtering with categorization
        $localMatching = collect();
        $regionalMatching = collect();
        $globalMatching = collect();

        $globalIndicators = ['worldwide', 'global', 'multi-region h', 'multi-region g', 'multi-region f', 'multi-region e', 'multi-region d'];

        foreach ($allEsims as $esim) {
            $supported = true;
            foreach ($searchTerms as $countryTerms) {
                $countryMatch = false;
                foreach ($countryTerms as $term) {
                    $term = trim($term);
                    if (empty($term))
                        continue;

                    $isStrict = (mb_strlen($term) <= 4) || (preg_match('/[^\x00-\x7F]/', $term));

                    // Match in text fields
                    if ($isStrict) {
                        $pattern = '/\b' . preg_quote($term, '/') . '\b/iu';
                        $matchInFields = preg_match($pattern, $esim->product_region ?? '') ||
                            preg_match($pattern, $esim->product_name ?? '') ||
                            preg_match($pattern, $esim->product_name_vi ?? '');
                    } else {
                        $matchInFields = stripos($esim->product_region ?? '', $term) !== false ||
                            stripos($esim->product_name ?? '', $term) !== false ||
                            stripos($esim->product_name_vi ?? '', $term) !== false;
                    }

                    if ($matchInFields) {
                        $countryMatch = true;
                        break;
                    }

                    // Match in supported_countries array
                    if ($esim->supported_countries) {
                        $supportedCountries = is_string($esim->supported_countries)
                            ? json_decode($esim->supported_countries, true)
                            : $esim->supported_countries;

                        if (is_array($supportedCountries)) {
                            foreach ($supportedCountries as $sc) {
                                $sc = trim($sc, ". ");
                                // ALWAYS use exact match for country names in supported_countries
                                // to avoid false positives like "Nga" matching "Hungary"
                                if (strcasecmp($sc, $term) === 0) {
                                    $countryMatch = true;
                                    break 2;
                                }
                            }
                        }
                    }
                }
                if (!$countryMatch) {
                    $supported = false;
                    break;
                }
            }

            if ($supported) {
                // Categorize this matching eSIM
                $region = strtolower($esim->product_region ?? '');
                $name = strtolower($esim->product_name ?? '');

                // Is Global?
                $isGlobal = false;
                foreach ($globalIndicators as $gi) {
                    if (stripos($region, $gi) !== false || stripos($name, $gi) !== false) {
                        $isGlobal = true;
                        break;
                    }
                }

                if ($isGlobal) {
                    $globalMatching->push($esim);
                } else {
                    // Is Local? (Region name matches a direct search term like "Russia" or "Nga")
                    $isLocal = false;
                    foreach ($directTerms as $dt) {
                        if (
                            strcasecmp($esim->product_region ?? '', $dt) === 0 ||
                            preg_match('/\b' . preg_quote($dt, '/') . '\b/iu', $esim->product_region ?? '')
                        ) {
                            $isLocal = true;
                            break;
                        }
                    }

                    if ($isLocal) {
                        $localMatching->push($esim);
                    } else {
                        $regionalMatching->push($esim);
                    }
                }
            }
        }

        // 3. Apply Priority: (Local + Regional) > Global
        // Nhưng vẫn trả về cả 3 tầng để Frontend có thể hiển thị tabs
        if ($localMatching->isNotEmpty() || $regionalMatching->isNotEmpty()) {
            $esims = $localMatching->concat($regionalMatching);
        } else {
            $esims = $globalMatching;
        }

        \Log::info('Categorized search results', [
            'local' => $localMatching->count(),
            'regional' => $regionalMatching->count(),
            'global' => $globalMatching->count(),
            'final' => $esims->count()
        ]);

        // Helper function để gom nhóm theo số ngày
        $groupByDays = function ($collection) {
            $grouped = [];
            $dayGroups = [];

            foreach ($collection as $esim) {
                $days = null;
                if (preg_match('/(\d+)\s*(?:Days?|Ngày|D)\b/iu', $esim->product_name, $matches)) {
                    $days = (int) $matches[1];
                } elseif (preg_match('/(\d+)\s*(?:Days?|Ngày|D)\b/iu', $esim->product_name_vi, $matches)) {
                    $days = (int) $matches[1];
                }

                if ($days) {
                    $key = $days . ' Ngày';
                    if (!isset($dayGroups[$days])) {
                        $dayGroups[$days] = $key;
                    }
                    if (!isset($grouped[$key])) {
                        $grouped[$key] = [];
                    }
                    $grouped[$key][] = $esim;
                } else {
                    $grouped['Khác'][] = $esim;
                }
            }

            ksort($dayGroups);
            $sortedGrouped = [];
            foreach ($dayGroups as $key) {
                $sortedGrouped[$key] = $grouped[$key];
            }
            if (isset($grouped['Khác'])) {
                $sortedGrouped['Khác'] = $grouped['Khác'];
            }

            return $sortedGrouped;
        };

        // Gom nhóm cho từng tầng
        $localGrouped = $groupByDays($localMatching);
        $regionalGrouped = $groupByDays($regionalMatching);
        $globalGrouped = $groupByDays($globalMatching);

        // Gom nhóm tổng hợp (backward compatible)
        $grouped = $groupByDays($esims);

        // Return first region as representative, or summary for multi-country
        $representativeRegion = count($resolvedRegions) === 1
            ? $resolvedRegions[0]
            : (object) [
                'id' => 0,
                'main_name' => 'Tìm kiếm nhiều quốc gia',
                'name' => implode(', ', array_map(fn($r) => $r->main_name ?? $r->name, $resolvedRegions)),
                'cca2' => 'MULTI',
                'flag_url' => 'https://flagcdn.com/w160/un.png'
            ];

        return response()->json([
            'region' => $representativeRegion,
            'esims' => $grouped, // Backward compatible: trả về tổng hợp
            'esims_by_type' => [ // NEW: Phân tách theo 3 tầng
                'local' => $localGrouped,
                'regional' => $regionalGrouped,
                'global' => $globalGrouped,
            ],
            'stats' => [ // NEW: Thống kê số lượng
                'local_count' => $localMatching->count(),
                'regional_count' => $regionalMatching->count(),
                'global_count' => $globalMatching->count(),
                'total_count' => $esims->count(),
            ],
        ]);
    }

    // api translate name 
    public function translateName()
    {
        $packages = Esim::all();

        foreach ($packages as $package) {
            $package->product_name_vi = translate_name($package->product_name);
            $package->save();
        }

        return response()->json([
            'message' => 'Đã dịch tên gói cước',
        ]);
    }


    // api update product_price
    public function updateProductPrice()
    {
        $esims = Esim::all();

        foreach ($esims as $esim) {
            $esim->product_price = $esim->product_c_price * env('NT_TO_VND_RATE', 800);
            $esim->save();
        }

        return response()->json([
            'message' => 'Đã cập nhật giá gói cước',
        ]);
    }




    public function pushToSheet()
    {
        $spreadsheetId = '1e5QdX4QpxePQfUvZK2XRCHfCJAMybKVp5OKqU3nX-vA'; // Thay bằng ID của Google Sheet
        $range = 'data!A1'; // Tên sheet và ô bắt đầu

        // Load file JSON key đã tải từ Google
        $client = new Google_Client();
        $client->setAuthConfig(storage_path('app/google/diginext-order-6a6b8bfccd74.json')); // Bạn nên đặt file JSON ở đây
        $client->addScope(Google_Service_Sheets::SPREADSHEETS);
        $service = new Google_Service_Sheets($client);

        // Lấy dữ liệu từ DB
        $esims = Esim::select(
            'product_id',
            'wmproduct_id',
            'product_name',
            'product_name_vi',
            'product_price',
            'product_region',
            'supplier'
        )->get();

        // Tạo dữ liệu sheet (bao gồm heading + data)
        $values = [];
        $values[] = ['Mã eSIM', 'WM Product ID', 'Tên eSIM (VI)', 'Giá', 'Quốc gia', 'Nhà cung cấp'];



        foreach ($esims as $esim) {
            $values[] = [
                $esim->product_id,
                $esim->wmproduct_id,
                $esim->product_name_vi,
                number_format($esim->product_price, 0, '.', '.'),
                $esim->product_region,
                $esim->supplier,
            ];
        }

        $body = new Google_Service_Sheets_ValueRange([
            'values' => $values,
        ]);

        // Clear sheet trước khi ghi lại
        $service->spreadsheets_values->clear($spreadsheetId, $range, new Google_Service_Sheets_ClearValuesRequest());

        // Ghi dữ liệu
        $params = ['valueInputOption' => 'USER_ENTERED'];
        $result = $service->spreadsheets_values->update($spreadsheetId, $range, $body, $params);

        return response()->json([
            'message' => 'Đã đẩy dữ liệu lên Google Sheet thành công',
            'updatedRows' => $result->getUpdatedRows(),
        ]);
    }

    // api lấy dữ liệu từ google đẩy vào bảng esims
    public function pullFromSheet()
    {
        $spreadsheetId = '1e5QdX4QpxePQfUvZK2XRCHfCJAMybKVp5OKqU3nX-vA'; // Thay bằng ID của Google Sheet
        $range = 'data!A1:G'; // Tên sheet và ô bắt đầu

        // Load file JSON key đã tải từ Google
        $client = new Google_Client();
        $client->setAuthConfig(storage_path('app/google/diginext-order-6a6b8bfccd74.json')); // Bạn nên đặt file JSON ở đây
        $client->addScope(Google_Service_Sheets::SPREADSHEETS);
        $service = new Google_Service_Sheets($client);

        // Lấy dữ liệu từ sheet
        $result = $service->spreadsheets_values->get($spreadsheetId, $range);
        $values = $result->getValues();

        // Xử lý dữ liệu
        if (count($values) > 0) {
            foreach ($values as $row) {
                // Bỏ qua heading
                if ($row[0] == 'Mã eSIM') {
                    continue;
                }

                // Tạo hoặc cập nhật record
                Esim::updateOrCreate(
                    ['product_id' => $row[0]],
                    [
                        'wmproduct_id' => $row[1],
                        'product_name_vi' => $row[2],
                        'product_price' => str_replace('.', '', $row[3]),
                        'product_region' => $row[4],
                        'supplier' => $row[5]
                    ]
                );
            }
        }
        return response()->json([
            'message' => 'Đã lấy dữ liệu từ Google Sheet thành công',
        ]);
    }

    /**
     * Lấy danh sách tất cả eSIM với phân trang
     */
    public function index(Request $request)
    {
        $limit = $request->input('limit', 10);
        $page = $request->input('page', 1);
        $search = $request->input('search', '');
        $region = $request->input('region', '');
        $supplier = $request->input('supplier', '');

        $query = Esim::query();

        // Tìm kiếm theo tên sản phẩm hoặc khu vực
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('product_name', 'like', "%{$search}%")
                    ->orWhere('product_name_vi', 'like', "%{$search}%")
                    ->orWhere('wmproduct_id', 'like', "%{$search}%")
                    ->orWhere('product_id', 'like', "%{$search}%");
            });
        }

        // Lọc theo khu vực
        if ($region) {
            // Tìm quốc gia
            $country = Country::where('cca2', strtoupper($region))->first();

            if (!$country) {
                return response()->json(['error' => 'Không tìm thấy quốc gia'], 404);
            }

            $query->where('product_region', 'like', "%{$country->name}%");
        }

        // Lọc theo nhà cung cấp
        if ($supplier) {
            $query->where('supplier', $supplier);
        }

        $esims = $query->orderBy('created_at', 'desc')
            ->paginate($limit, ['*'], 'page', $page);

        return response()->json($esims);
    }

    /**
     * Hiển thị thông tin chi tiết của một eSIM
     */
    public function show($id)
    {
        $esim = Esim::findOrFail($id);
        return response()->json($esim);
    }

    /**
     * Tạo mới một eSIM
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'wmproduct_id' => 'required|string|unique:esims',
            'product_id' => 'required|string|unique:esims',
            'product_name' => 'required|string',
            'product_region' => 'required|string',
            'days' => 'nullable|integer|min:1',
            'day' => 'nullable|integer|min:1',
            'product_type' => 'required|integer',
            'product_price' => 'required|integer',
            'supplier' => 'required|string',
            'product_name_vi' => 'nullable|string',
            'ctv_name_vi' => 'nullable|string',
            'product_c_price' => 'nullable|integer',
            'ctv_price' => 'nullable|integer',
            'le_sim' => 'nullable|boolean',
            'is_physical_sim' => 'nullable|boolean',
            'is_show_on_ctv' => 'nullable|boolean',
            'is_fixed' => 'nullable|boolean',
            'apn_config_manual' => 'nullable|string',
            'is_voice_sms_supported' => 'nullable|boolean',
            'voice_sms_details' => 'nullable|string',
            'supported_countries' => 'nullable|array',
            'important_notes' => 'nullable|string',
            'carrier_name' => 'nullable|string',
            'data_reset_policy' => 'nullable|string',
            'data_reset_policy' => 'nullable|string',
            'csight' => 'nullable|integer',
            'bc_day_tiers' => 'nullable|array',
            'bc_day_tiers.*.days' => 'required|numeric|min:1',
            'bc_day_tiers.*.product_price' => 'required|numeric|min:0',
            'bc_day_tiers.*.product_c_price' => 'nullable|numeric|min:0',
            'bc_day_tiers.*.ctv_price' => 'nullable|numeric|min:0',
        ]);

        if (!isset($validated['days']) && isset($validated['day'])) {
            $validated['days'] = $validated['day'];
        }
        unset($validated['day']);

        if (!isset($validated['csight'])) {
            $validated['csight'] = 0;
        }

        // Cast bc_day_tiers values to int (Model already handles JSON encoding via $casts)
        if (isset($validated['bc_day_tiers'])) {
            $validated['bc_day_tiers'] = array_map(function ($tier) {
                return [
                    'days' => (int) $tier['days'],
                    'product_price' => (int) $tier['product_price'],
                    'product_c_price' => (int) ($tier['product_c_price'] ?? 0),
                    'ctv_price' => (int) ($tier['ctv_price'] ?? 0),
                ];
            }, $validated['bc_day_tiers']);
        }

        try {
            $esim = Esim::create($validated);
            return response()->json([
                'message' => 'eSIM đã được tạo thành công',
                'esim' => $esim
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Lỗi khi tạo eSIM',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Cập nhật thông tin của một eSIM
     */
    public function update(Request $request, $id)
    {
        $esim = Esim::findOrFail($id);

        $validated = $request->validate([
            'wmproduct_id' => 'string|unique:esims,wmproduct_id,' . $id,
            'product_id' => 'string|unique:esims,product_id,' . $id,
            'product_name' => 'string',
            'product_region' => 'string',
            'days' => 'nullable|integer|min:1',
            'day' => 'nullable|integer|min:1',
            'product_type' => 'integer',
            'product_price' => 'integer',
            'product_c_price' => 'integer',
            'supplier' => 'string',
            'product_name_vi' => 'nullable|string',
            'ctv_name_vi' => 'nullable|string',
            'ctv_price' => 'nullable|integer',
            'le_sim' => 'nullable|boolean',
            'is_physical_sim' => 'nullable|boolean',
            'is_show_on_ctv' => 'nullable|boolean',
            'is_fixed' => 'nullable|boolean',
            'apn_config_manual' => 'nullable|string',
            'is_voice_sms_supported' => 'nullable|boolean',
            'voice_sms_details' => 'nullable|string',
            'supported_countries' => 'nullable|array',
            'important_notes' => 'nullable|string',
            'carrier_name' => 'nullable|string',
            'data_reset_policy' => 'nullable|string',
            'data_reset_policy' => 'nullable|string',
            'csight' => 'nullable|integer',
            'bc_day_tiers' => 'nullable|array',
            'bc_day_tiers.*.days' => 'required|numeric|min:1',
            'bc_day_tiers.*.product_price' => 'required|numeric|min:0',
            'bc_day_tiers.*.product_c_price' => 'nullable|numeric|min:0',
            'bc_day_tiers.*.ctv_price' => 'nullable|numeric|min:0',
        ]);

        if (!isset($validated['days']) && isset($validated['day'])) {
            $validated['days'] = $validated['day'];
        }
        unset($validated['day']);

        // Cast bc_day_tiers values to int (Model already handles JSON encoding via $casts)
        if (isset($validated['bc_day_tiers'])) {
            $validated['bc_day_tiers'] = array_map(function ($tier) {
                return [
                    'days' => (int) $tier['days'],
                    'product_price' => (int) $tier['product_price'],
                    'product_c_price' => (int) ($tier['product_c_price'] ?? 0),
                    'ctv_price' => (int) ($tier['ctv_price'] ?? 0),
                ];
            }, $validated['bc_day_tiers']);
        }

        try {
            $esim->update($validated);
            return response()->json([
                'message' => 'eSIM đã được cập nhật thành công',
                'esim' => $esim
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Lỗi khi cập nhật eSIM',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Xóa một eSIM
     */
    public function destroy($id)
    {
        $esim = Esim::findOrFail($id);

        try {

            $esim->delete();
            return response()->json([
                'message' => 'eSIM đã được xóa thành công'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Lỗi khi xóa eSIM',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Đánh dấu eSIM đã được mua
     */
    public function markAsBought($id)
    {
        $esim = Esim::findOrFail($id);

        try {
            $esim->is_buy = true;
            $esim->count_buy += 1;
            $esim->save();

            return response()->json([
                'message' => 'eSIM đã được đánh dấu là đã mua',
                'esim' => $esim
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Lỗi khi cập nhật trạng thái eSIM',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // cập nhật giá eSIM
    public function updatePrice(Request $request, $id)
    {
        $esim = Esim::findOrFail($id);

        $validated = $request->validate([
            'product_price' => 'required|integer',
        ]);

        try {
            $esim->update($validated);
            return response()->json([
                'message' => 'eSIM đã được cập nhật thành công',
                'esim' => $esim
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Lỗi khi cập nhật giá eSIM',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    // đồng bộ sim từ đối tác microsim

    /**
     * Import dữ liệu eSIM từ file Excel
     * Chỉ nhập những eSIM có wmproduct_id chưa tồn tại trong database
     * Sử dụng EsimImportService để xử lý logic import
     */
    public function importFromExcel(Request $request)
    {

        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:102400', // Max 100MB
        ]);


        if (!$request->hasFile('excel_file')) {
            return response()->json([
                'error' => 'File Excel là bắt buộc'
            ], 400);
        }


        try {
            $file = $request->file('excel_file');
            $customChunkSize = $request->input('chunk_size', null);

            $importService = new EsimImportService();
            $result = $importService->importSingleFile($file, $customChunkSize);

            $fileSize = $file->getSize();
            $autoChunkSize = $importService->calculateOptimalChunkSize($fileSize);
            $chunkSize = $customChunkSize ?? $autoChunkSize;

            return response()->json([
                'message' => 'Import hoàn tất',
                'summary' => [
                    'total_rows' => $result['total_rows'],
                    'imported' => $result['imported'],
                    'skipped' => $result['skipped'],
                    'errors' => $result['errors'],
                    'chunk_size_used' => $chunkSize,
                    'file_size_mb' => round($fileSize / 1024 / 1024, 2),
                ],
                'errors' => array_slice($result['error_details'], 0, 50), // Giới hạn 50 lỗi đầu tiên
                'performance_tips' => [
                    'optimal_chunk_size' => $autoChunkSize,
                    'recommendation' => $fileSize > 50 * 1024 * 1024 ? 'File lớn, khuyến nghị chia nhỏ thành nhiều file < 50MB' : 'Kích thước file phù hợp'
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Lỗi khi import file Excel: ' . $e->getMessage()
            ], 500);
        }
    }



    /**
     * Chia nhỏ file Excel lớn thành nhiều file nhỏ hơn
     * API này giúp người dùng chia file lớn trước khi import
     */
    public function splitLargeFile(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:204800', // Max 200MB
            'rows_per_file' => 'nullable|integer|min:100|max:10000', // Số dòng mỗi file
            'max_file_size_mb' => 'nullable|integer|min:1|max:50', // Kích thước tối đa mỗi file (MB)
        ]);

        try {
            $file = $request->file('excel_file');
            $rowsPerFile = $request->input('rows_per_file', 5000); // Mặc định 5000 dòng/file
            $maxFileSizeMB = $request->input('max_file_size_mb', 20); // Mặc định 20MB/file

            $originalFileName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $extension = $file->getClientOriginalExtension();

            // Tạo thư mục tạm để lưu các file nhỏ
            $tempDir = storage_path('app/temp/split_files/' . uniqid());
            if (!file_exists($tempDir)) {
                mkdir($tempDir, 0755, true);
            }

            $splitFiles = [];
            $currentFileIndex = 1;
            $currentRowCount = 0;
            $headerRow = null;
            $currentFileData = [];
            $totalRows = 0;

            // Đọc file gốc và chia nhỏ
            $reader = new class ($rowsPerFile, $tempDir, $originalFileName, $extension) implements ToCollection {
                private $rowsPerFile;
                private $tempDir;
                private $originalFileName;
                private $extension;
                private $currentFileIndex = 1;
                private $currentRowCount = 0;
                private $headerRow = null;
                private $currentFileData = [];
                private $splitFiles = [];
                private $totalRows = 0;

                public function __construct($rowsPerFile, $tempDir, $originalFileName, $extension)
                {
                    $this->rowsPerFile = $rowsPerFile;
                    $this->tempDir = $tempDir;
                    $this->originalFileName = $originalFileName;
                    $this->extension = $extension;
                }

                public function collection(Collection $rows)
                {
                    foreach ($rows as $index => $row) {
                        // Lưu header row từ dòng đầu tiên
                        if ($index === 0) {
                            $this->headerRow = $row->toArray();
                            $this->currentFileData[] = $this->headerRow;
                            continue;
                        }

                        $this->totalRows++;
                        $this->currentRowCount++;
                        $this->currentFileData[] = $row->toArray();

                        // Kiểm tra nếu đạt giới hạn dòng thì tạo file mới
                        if ($this->currentRowCount >= $this->rowsPerFile) {
                            $this->createSplitFile();
                        }
                    }

                    // Tạo file cuối cùng nếu còn dữ liệu
                    if ($this->currentRowCount > 0) {
                        $this->createSplitFile();
                    }
                }

                private function createSplitFile()
                {
                    $fileName = $this->originalFileName . '_part_' . $this->currentFileIndex . '.' . $this->extension;
                    $filePath = $this->tempDir . '/' . $fileName;

                    // Tạo file Excel mới
                    $export = new class ($this->currentFileData) implements FromArray {
                        private $data;

                        public function __construct($data)
                        {
                            $this->data = $data;
                        }

                        public function array(): array
                        {
                            return $this->data;
                        }
                    };

                    Excel::store($export, 'temp/split_files/' . basename($this->tempDir) . '/' . $fileName);

                    $this->splitFiles[] = [
                    'file_name' => $fileName,
                    'file_path' => $filePath,
                    'rows_count' => $this->currentRowCount,
                    'file_size' => file_exists($filePath) ? filesize($filePath) : 0,
                    'download_url' => url('api/esim/download-split-file/' . basename($this->tempDir) . '/' . $fileName)
                    ];

                    // Reset cho file tiếp theo
                    $this->currentFileIndex++;
                    $this->currentRowCount = 0;
                    $this->currentFileData = [$this->headerRow]; // Bắt đầu với header
                }

                public function getSplitFiles()
                {
                    return $this->splitFiles;
                }

                public function getTotalRows()
                {
                    return $this->totalRows;
                }
            };

            Excel::import($reader, $file);

            $splitFiles = $reader->getSplitFiles();
            $totalRows = $reader->getTotalRows();

            return response()->json([
                'message' => 'File đã được chia nhỏ thành công',
                'summary' => [
                    'original_file' => $file->getClientOriginalName(),
                    'original_size_mb' => round($file->getSize() / 1024 / 1024, 2),
                    'total_rows' => $totalRows,
                    'split_files_count' => count($splitFiles),
                    'rows_per_file' => $rowsPerFile,
                ],
                'split_files' => $splitFiles,
                'instructions' => [
                    'step_1' => 'Tải xuống từng file nhỏ bằng download_url',
                    'step_2' => 'Import từng file nhỏ bằng API /api/esim/import-excel',
                    'step_3' => 'Các file tạm sẽ tự động xóa sau 24 giờ',
                    'note' => 'Khuyến nghị import theo thứ tự để dễ theo dõi'
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Lỗi khi chia nhỏ file: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Tải xuống file đã chia nhỏ
     */
    public function downloadSplitFile($tempDir, $fileName)
    {
        $filePath = storage_path('app/temp/split_files/' . $tempDir . '/' . $fileName);

        if (!file_exists($filePath)) {
            return response()->json(['error' => 'File không tồn tại hoặc đã hết hạn'], 404);
        }

        return response()->download($filePath, $fileName);
    }

    /**
     * API tự động chia nhỏ và import file Excel lớn trong một lần gọi
     * Tự động phát hiện file lớn, chia nhỏ và import từng phần
     */
    public function autoSplitAndImport(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:204800', // Max 200MB
            'auto_split_threshold_mb' => 'nullable|integer|min:10|max:100', // Ngưỡng tự động chia (MB)
            'rows_per_chunk' => 'nullable|integer|min:100|max:10000', // Số dòng mỗi chunk khi chia
            'chunk_size' => 'nullable|integer|min:100|max:5000', // Chunk size cho import
        ]);

        try {
            $file = $request->file('excel_file');
            $autoSplitThresholdMB = $request->input('auto_split_threshold_mb', 50);
            $rowsPerChunk = $request->input('rows_per_chunk', 5000);
            $chunkSize = $request->input('chunk_size', null);

            $importService = new EsimImportService();
            $result = $importService->autoSplitAndImport($file, $autoSplitThresholdMB, $rowsPerChunk, $chunkSize);

            return response()->json([
                'message' => 'Import hoàn tất (tự động chia nhỏ)',
                ...$result
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Lỗi khi tự động chia và import: ' . $e->getMessage()
            ], 500);
        }
    }



    /**
     * Tải file Excel mẫu để import
     */
    public function downloadTemplate()
    {
        $headers = [
            'wmproduct_id',
            'product_id',
            'product_name',
            'product_region',
            'product_type',
            'product_price',
            'supplier'
        ];

        $sampleData = [
            [
                'WM-e-JP-SB-500MB-30',
                'eSIM-SB500M-30',
                'Japan Softbank, 30 Days, 500MB /day, 128kbps',
                'Japan',
                '1',
                '187000',
                'fastmove'
            ]
        ];

        $data = array_merge([$headers], $sampleData);

        $exporter = new class ($data) implements FromArray {
            private $data;

            public function __construct($data)
            {
                $this->data = $data;
            }

            public function array(): array
            {
                return $this->data;
            }
        };

        return Excel::download($exporter, 'esim_import_template.xlsx');
    }

    /**
     * Thống kê dữ liệu cho các sim có is_fixed = true
     * GET /api/esims/fixed-statistics
     */
    public function getFixedEsimsStatistics(Request $request)
    {
        // Tổng số sim có is_fixed = true
        $totalFixed = Esim::where('is_fixed', true)->count();

        // Số sim available (chưa bán)
        $availableFixed = Esim::where('is_fixed', true)
            ->where('is_buy', false)
            ->count();

        // Số sim đã bán
        $soldFixed = Esim::where('is_fixed', true)
            ->where('is_buy', true)
            ->count();

        // Thống kê theo supplier
        $bySupplier = Esim::where('is_fixed', true)
            ->selectRaw('supplier, COUNT(*) as total, 
                        SUM(CASE WHEN is_buy = false THEN 1 ELSE 0 END) as available,
                        SUM(CASE WHEN is_buy = true THEN 1 ELSE 0 END) as sold')
            ->groupBy('supplier')
            ->orderByDesc('total')
            ->get();

        // Thống kê theo region
        $byRegion = Esim::where('is_fixed', true)
            ->selectRaw('product_region, COUNT(*) as total,
                        SUM(CASE WHEN is_buy = false THEN 1 ELSE 0 END) as available,
                        SUM(CASE WHEN is_buy = true THEN 1 ELSE 0 END) as sold')
            ->groupBy('product_region')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        // Thống kê theo giá (price ranges)
        $priceRanges = [
            ['min' => 0, 'max' => 100000, 'label' => 'Dưới 100k'],
            ['min' => 100000, 'max' => 300000, 'label' => '100k - 300k'],
            ['min' => 300000, 'max' => 500000, 'label' => '300k - 500k'],
            ['min' => 500000, 'max' => 1000000, 'label' => '500k - 1M'],
            ['min' => 1000000, 'max' => PHP_INT_MAX, 'label' => 'Trên 1M'],
        ];

        $byPriceRange = [];
        foreach ($priceRanges as $range) {
            $count = Esim::where('is_fixed', true)
                ->where('product_price', '>=', $range['min'])
                ->where('product_price', '<', $range['max'])
                ->count();

            $available = Esim::where('is_fixed', true)
                ->where('is_buy', false)
                ->where('product_price', '>=', $range['min'])
                ->where('product_price', '<', $range['max'])
                ->count();

            $byPriceRange[] = [
                'range' => $range['label'],
                'min' => $range['min'],
                'max' => $range['max'] === PHP_INT_MAX ? null : $range['max'],
                'total' => $count,
                'available' => $available
            ];
        }

        // Giá trung bình
        $avgPrice = Esim::where('is_fixed', true)
            ->where('is_buy', false)
            ->avg('product_price');

        // Giá thấp nhất và cao nhất
        $minPrice = Esim::where('is_fixed', true)
            ->where('is_buy', false)
            ->min('product_price');

        $maxPrice = Esim::where('is_fixed', true)
            ->where('is_buy', false)
            ->max('product_price');

        // Thống kê doanh thu từ orders
        $totalRevenue = \App\Models\Order::where('is_fixed', true)
            ->where('status', 'success')
            ->sum('total_price');

        $totalOrders = \App\Models\Order::where('is_fixed', true)
            ->where('status', 'success')
            ->count();

        $avgOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;

        // Doanh thu theo tháng (6 tháng gần nhất)
        $revenueByMonth = \App\Models\Order::where('is_fixed', true)
            ->where('status', 'success')
            ->selectRaw('DATE_FORMAT(created_at, "%Y-%m") as month, 
                        COUNT(*) as orders_count,
                        SUM(total_price) as revenue')
            ->where('created_at', '>=', now()->subMonths(6))
            ->groupBy('month')
            ->orderBy('month', 'desc')
            ->get();

        // Doanh thu theo payment_method
        $revenueByPaymentMethod = \App\Models\Order::where('is_fixed', true)
            ->where('status', 'success')
            ->selectRaw('payment_method, 
                        COUNT(*) as orders_count,
                        SUM(total_price) as revenue')
            ->groupBy('payment_method')
            ->orderByDesc('revenue')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => [
                    'total_fixed' => $totalFixed,
                    'available' => $availableFixed,
                    'sold' => $soldFixed,
                    'sold_percentage' => $totalFixed > 0 ? round(($soldFixed / $totalFixed) * 100, 2) : 0,
                ],
                'price_statistics' => [
                    'average' => round($avgPrice ?? 0),
                    'min' => $minPrice ?? 0,
                    'max' => $maxPrice ?? 0,
                ],
                'revenue_statistics' => [
                    'total_revenue' => (int) $totalRevenue,
                    'total_orders' => $totalOrders,
                    'average_order_value' => round($avgOrderValue),
                    'by_month' => $revenueByMonth,
                    'by_payment_method' => $revenueByPaymentMethod,
                ],
                'by_supplier' => $bySupplier,
                'by_region' => $byRegion,
                'by_price_range' => $byPriceRange,
            ]
        ]);
    }

    /**
     * Lấy danh sách orders của sim fixed
     * GET /api/esims/fixed-orders
     */
    public function getFixedOrders(Request $request)
    {
        $perPage = $request->input('per_page', 15);
        $status = $request->input('status');
        $paymentMethod = $request->input('payment_method');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        $query = \App\Models\Order::where('is_fixed', true);

        // Apply filters
        if ($status) {
            $query->where('status', $status);
        }

        if ($paymentMethod) {
            $query->where('payment_method', $paymentMethod);
        }

        if ($fromDate) {
            $query->whereDate('created_at', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('created_at', '<=', $toDate);
        }

        $orders = $query->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $orders
        ]);
    }
}
