<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Esim;
use Illuminate\Http\Request;

class AdminEsimController extends Controller
{
    // show all esims with is_show_on_ctv = true and pagination

    public function index(Request $request)
    {
        $esims = Esim::where('is_show_on_ctv', true)
            ->paginate($request->input('per_page', 10), ['*'], 'page', $request->input('page', 1));

        return response()->json([
            'success' => true,
            'data' => $esims
        ]);
    }

    /**
     * Toggle trường is_show_on_ctv cho một eSIM
     */
    public function toggleIsShowOnCtv($id)
    {
        $esim = Esim::find($id);

        if (!$esim) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy eSIM'
            ], 404);
        }

        $esim->is_show_on_ctv = !$esim->is_show_on_ctv;
        $esim->save();

        return response()->json([
            'success' => true,
            'message' => 'Đã cập nhật trạng thái hiển thị cho CTV',
            'data' => [
                'id' => $esim->id,
                'is_show_on_ctv' => $esim->is_show_on_ctv,
            ]
        ]);
    }
    public function updateCtvPrice(Request $request, $id)
    {
        // validate ctv_price
        $request->validate([
            'ctv_name_vi' => 'required|string|max:255',
            'ctv_price' => 'required|integer|min:0',
        ]);

        $esim = Esim::find($id);

        if (!$esim) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy eSIM'
            ], 404);
        }
        $esim->ctv_name_vi = $request->input('ctv_name_vi');
        $esim->ctv_price = $request->input('ctv_price');
        $esim->save();

        return response()->json([
            'success' => true,
            'message' => 'Đã cập nhật giá eSIM',
            'data' => [
                'ctv_price' => $esim->ctv_price,
                'ctv_name_vi' => $esim->ctv_name_vi,
            ]
        ]);
    }

    /**
     * GET /api/admin/esims/manage
     * Phase 3: Danh sách tất cả eSIM cho admin quản lý (kèm filter supplier)
     */
    public function manageList(Request $request)
    {
        $query = Esim::query()->orderBy('id', 'desc');

        // Filter by supplier
        if ($request->has('supplier') && $request->supplier) {
            $query->where('supplier', $request->supplier);
        }



        // Search by name or code
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('product_name_vi', 'like', "%{$search}%")
                  ->orWhere('wmproduct_id', 'like', "%{$search}%")
                  ->orWhere('product_name', 'like', "%{$search}%");
            });
        }

        $esims = $query->paginate($request->get('per_page', 20));

        // Summary stats
        $stats = Esim::selectRaw("
            supplier,
            COUNT(*) as total
        ")->groupBy('supplier')->get();

        return response()->json([
            'success' => true,
            'data' => $esims,
            'stats' => $stats,
            'suppliers' => ['worldmove', 'billionconnect', 'simplifytrip', 'joytel', 'joytel_esim', 'fixed'],
        ]);
    }

    /**
     * PUT /api/admin/esims/{id}/supplier
     * Phase 3: Cập nhật supplier và cấu hình API cho gói eSIM
     */
    public function updateSupplier(Request $request, $id)
    {
        $request->validate([
            'supplier' => 'required|string|in:worldmove,billionconnect,simplifytrip,joytel,joytel_esim,fixed',
            'wmproduct_id' => 'nullable|string|max:100',
            'days' => 'nullable|integer|min:1|max:365',
            'is_fixed' => 'nullable|boolean',
        ]);

        $esim = Esim::find($id);
        if (!$esim) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy eSIM'], 404);
        }

        $esim->supplier = $request->input('supplier');
        
        if ($request->has('wmproduct_id')) {
            $esim->wmproduct_id = $request->input('wmproduct_id');
        }
        if ($request->has('days')) {
            $esim->days = $request->input('days');
        }
        if ($request->has('is_fixed')) {
            $esim->is_fixed = $request->boolean('is_fixed');
        }

        $esim->save();

        return response()->json([
            'success' => true,
            'message' => "Đã cập nhật supplier thành '{$esim->supplier}'",
            'data' => $esim,
        ]);
    }
}