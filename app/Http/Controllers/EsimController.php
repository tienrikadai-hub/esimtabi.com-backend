<?php

namespace App\Http\Controllers;

use App\Models\Esim;
use App\Services\EsimImportService;
use Illuminate\Http\Request;

class EsimController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //

    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }

    public function getRegion()
    {
        $regions = Esim::all();
        $regions = $regions->pluck('product_region')->unique();
        // find product format "China, Hong Kong, Macao, Taiwan" multi product region
        $multiRegionProducts = $regions->filter(function ($region) {
            return strpos($region, ',') !== false;
        });
        //convert to array
        $multiRegionProducts = $multiRegionProducts->toArray();
        return response()->json($multiRegionProducts);
    }

    /**
     * API 1: Get eSIMs with product_region = "Worldwide" with pagination
     * Lấy danh sách gói sim có product_region là "Worldwide"
     */
    public function getWorldwideEsims(Request $request)
    {
        $perPage = $request->input('per_page', 15);

        $query = Esim::where('product_region', 'Worldwide')
            ->where(function ($q) {
                $q->where('product_name', 'like', '%Global%')
                    ->orWhere('product_name', 'like', '%Toàn cầu%')
                    ->orWhere('product_name_vi', 'like', '%Toàn cầu%');
            })
            ->where('is_buy', false) // Chỉ lấy sim chưa bán
            ->where('csight', 1); // Chỉ hiện gói khách hàng được phép thấy

        // Apply additional filters if provided
        if ($request->has('product_name')) {
            $query->where('product_name', 'like', '%' . $request->input('product_name') . '%');
        }

        if ($request->has('supplier')) {
            $query->where('supplier', $request->input('supplier'));
        }

        if ($request->has('min_price')) {
            $query->where('product_price', '>=', $request->input('min_price'));
        }

        if ($request->has('max_price')) {
            $query->where('product_price', '<=', $request->input('max_price'));
        }

        $esims = $query->orderBy('product_price', 'asc')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $esims
        ]);
    }

    /**
     * API 3: Get eSIMs by specific region (multi-country region)
     * Lấy danh sách gói sim theo vùng đã chọn
     */
    public function getEsimsByMultiCountryRegion(Request $request)
    {
        $region = $request->input('region');
        $perPage = $request->input('per_page', 15);

        if (empty($region)) {
            return response()->json([
                'success' => false,
                'message' => 'region parameter is required'
            ], 400);
        }

        $query = Esim::where('product_region', $region)
            ->where('is_buy', false) // Chỉ lấy sim chưa bán
            ->where('csight', 1); // Chỉ hiện gói khách hàng được phép thấy

        // Apply additional filters if provided
        if ($request->has('product_name')) {
            $query->where('product_name', 'like', '%' . $request->input('product_name') . '%');
        }

        if ($request->has('supplier')) {
            $query->where('supplier', $request->input('supplier'));
        }

        if ($request->has('min_price')) {
            $query->where('product_price', '>=', $request->input('min_price'));
        }

        if ($request->has('max_price')) {
            $query->where('product_price', '<=', $request->input('max_price'));
        }

        $esims = $query->orderBy('product_price', 'asc')->paginate($perPage);

        // Parse countries from region name
        $countries = array_map('trim', explode(',', $region));

        return response()->json([
            'success' => true,
            'data' => [
                'region' => $region,
                'countries' => $countries,
                'total_countries' => count($countries),
                'esims' => $esims
            ]
        ]);
    }


    public function updateCtvPriceByExelFile(Request $request)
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
            $result = $importService->importSingleForUpdateCtvPriceFile($file, $customChunkSize);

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
                'errors' => array_slice($result['error_details'], 0, 50),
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
     * Get bestseller eSIMs
     */
    public function getBestsellers(Request $request)
    {
        $limit = $request->input('limit', 6);

        $query = Esim::where('is_bestseller', true)
            ->where('product_price', '>', 0)
            ->orderBy('bestseller_order', 'asc')
            ->orderBy('count_buy', 'desc');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $bestsellers = $query->get();

        return response()->json($bestsellers);
    }

    /**
     * Toggle bestseller status
     */
    public function toggleBestseller(Request $request, $id)
    {
        $esim = Esim::findOrFail($id);
        $esim->is_bestseller = !$esim->is_bestseller;
        
        // If setting as bestseller, set order to max + 1
        if ($esim->is_bestseller && $esim->bestseller_order == 0) {
            $maxOrder = Esim::where('is_bestseller', true)->max('bestseller_order');
            $esim->bestseller_order = ($maxOrder ?? 0) + 1;
        }
        
        $esim->save();

        return response()->json([
            'success' => true,
            'message' => $esim->is_bestseller ? 'Đã thêm vào bestseller' : 'Đã xóa khỏi bestseller',
            'data' => $esim
        ]);
    }

    /**
     * Update bestseller order
     */
    public function updateBestsellerOrder(Request $request, $id)
    {
        $request->validate([
            'order' => 'required|integer|min:0'
        ]);

        $esim = Esim::findOrFail($id);
        $esim->bestseller_order = $request->input('order');
        $esim->save();

        return response()->json([
            'success' => true,
            'message' => 'Đã cập nhật thứ tự',
            'data' => $esim
        ]);
    }
}
