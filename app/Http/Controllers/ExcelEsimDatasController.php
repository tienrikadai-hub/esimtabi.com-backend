<?php

namespace App\Http\Controllers;

use App\Imports\ExcelsEsimDataImport;
use App\Models\ExcelsEsimData;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class ExcelEsimDatasController extends Controller
{
    //
    public function index(Request $request)
    {
        $qr = $request->input('qr');
        $code = $request->input('code');
        $package_code = $request->input('package_code');
        $date_of_issue = $request->input('date_of_issue');
        $is_buy = $request->input('is_buy');
        $perPage = $request->input('per_page', 15); // default 15 items per page

        $query = ExcelsEsimData::query();

        if ($qr) {
            $query->where('qr', 'like', "%$qr%");
        }

        if ($code) {
            $query->where('code', 'like', "%$code%");
        }

        if ($package_code) {
            $query->where('package_code', 'like', "%$package_code%");
        }

        if ($date_of_issue) {
            $query->where('date_of_issue', 'like', "%$date_of_issue%");
        }

        if ($is_buy) {
            $query->where('is_buy', 'like', "%$is_buy%");
        }

        $data = $query->paginate($perPage);

        return response()->json($data);
    }


    public function store(Request $request)
    {
        $data = $request->validate([
            'qr' => 'required|string',
            'code' => 'required|string',
            'package_code' => 'required|string',
            'date_of_issue' => 'nullable|string',
            'is_buy' => 'required|boolean',
        ]);

        $excelEsimData = ExcelsEsimData::create($data);

        return response()->json($excelEsimData, 201);
    }


    public function show(Request $request, $id)
    {
        $excelEsimData = ExcelsEsimData::findOrFail($id);

        return response()->json($excelEsimData);
    }


    public function update(Request $request, $id)
    {
        $excelEsimData = ExcelsEsimData::findOrFail($id);

        $data = $request->validate([
            'qr' => 'required|string',
            'code' => 'required|string',
            'package_code' => 'required|string',
            'date_of_issue' => 'nullable|string',
            'is_buy' => 'required|boolean',
        ]);

        $excelEsimData->update($data);

        return response()->json($excelEsimData);
    }


    public function destroy(Request $request, $id)
    {
        $excelEsimData = ExcelsEsimData::findOrFail($id);

        $excelEsimData->delete();

        return response()->json(null, 204);
    }

    public function importFromExcel(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,csv,xls'
        ]);

        try {
            Excel::import(new ExcelsEsimDataImport, $request->file('file'));
            return response()->json(['message' => 'Import thành công!']);
        } catch (Throwable $e) {
            Log::error('Import Excel lỗi: ' . $e->getMessage());
            return response()->json([
                'message' => 'Import thất bại. Vui lòng kiểm tra lại file Excel!',
                'error' => $e->getMessage()
            ], 500);
        }
    }



    public function deleteEsimBuyed()
    {
        // tìm đến những esim có is_buy = true
        $esims = ExcelsEsimData::where('is_buy', true)->get();

        // xóa những esim đó
        $esims->each(function ($esim) {
            $esim->delete();
        });

        return response()->json(['message' => 'Delete thành công!']);
    }

    public function statistics(Request $request)
    {
        // Totals
        $total = ExcelsEsimData::count();
        $sold = ExcelsEsimData::where('is_buy', true)->count();
        $available = ExcelsEsimData::where('is_buy', false)->count();

        // Breakdown by package_code
        $byPackage = ExcelsEsimData::select('package_code')
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when is_buy = 1 then 1 else 0 end) as sold')
            ->selectRaw('sum(case when is_buy = 0 then 1 else 0 end) as available')
            ->groupBy('package_code')
            ->orderByDesc('total')
            ->get();

        // Revenue from Orders where is_fixed = true
        $revenue = Order::where('is_fixed', true)
            ->where('status', 'activated')
            ->sum('total_price');

        $totalOrders = Order::where('is_fixed', true)
            ->where('status', 'activated')
            ->count();

        return response()->json([
            'summary' => [
                'total_fixed' => $total,
                'available' => $available,
                'sold' => $sold,
                'sold_percentage' => $total > 0 ? round(($sold / $total) * 100, 2) : 0,
                'revenue' => (int) $revenue,
                'total_orders' => $totalOrders
            ],
            'by_package' => $byPackage
        ]);
    }
}
