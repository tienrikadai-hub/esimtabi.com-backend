<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Esim;
use App\Models\Country;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CollaboratorProductController extends Controller
{
    /**
     * Get all eSIM products with CTV pricing
     */
    public function index(Request $request)
    {
        $collaborator = $request->collaborator;
        $collaborator->load('level'); // Eager load level relationship


        {
            $country = $request->query('country');


            $region = Country::where('name', $country)->first();

            // Build query with multiple conditions
            $query = Esim::where('is_show_on_ctv', true);

            // Add physical sim filter if requested
            if ($request->has('is_physical_sim')) {
                $query->where('is_physical_sim', $request->query('is_physical_sim'));
            }

            // Get results ordered by price
            $esims = $query->orderBy('ctv_price', 'asc')->get();
            $grouped = [];

            $dayGroups = [];
            foreach ($esims as $esim) {
                // Calculate effective pricing based on collaborator level
                $basePrice = $esim->ctv_price;

                // Get discount rate from collaborator level
                $discountRate = 0;
                if ($collaborator->level) {
                    $minDiscount = $collaborator->level->min_discount_rate;
                    $maxDiscount = $collaborator->level->max_discount_rate;
                    $discountRate = ($minDiscount + $maxDiscount) / 2;
                }

                $effectivePrice = $basePrice * (1 - $discountRate / 100);
                $commissionRate = $esim->ctv_commission_rate ?? $collaborator->commission_rate ?? 0;

                $esim->base_price = $basePrice;
                $esim->discount_rate = $discountRate;
                $esim->effective_price = $effectivePrice;
                $esim->commission_rate = $commissionRate;
                $esim->commission_amount = $effectivePrice * ($commissionRate / 100);
                $esim->profit_margin = $effectivePrice - ($esim->product_c_price ?? 0);
                $esim->total_savings = $basePrice - $effectivePrice;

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

    /**
     * Get eSIM products by country
     */
    public function byCountry(Request $request, $countryId)
    {
        $collaborator = $request->collaborator;
        $collaborator->load('level'); // Eager load level relationship

        $country = Country::findOrFail($countryId);

        $esims = Esim::query()
            ->select([
                'id',
                'product_id',
                'product_name',
                'product_name_vi',
                'product_region',
                'product_type',
                'product_price',
                'product_c_price',
                'ctv_price',
                'ctv_commission_rate',
                'supplier',
                'count_buy'
            ])
            ->where('is_buy', true)
            ->where('product_region', 'like', '%' . $country->name . '%')
            ->orderBy('product_price')
            ->get();

        // Calculate effective pricing for each eSIM
        $esims->transform(function ($esim) use ($collaborator) {
            $basePrice = $esim->ctv_price;

            // Get discount rate from collaborator level
            $discountRate = 0;
            if ($collaborator->level) {
                $minDiscount = $collaborator->level->min_discount_rate;
                $maxDiscount = $collaborator->level->max_discount_rate;
                $discountRate = ($minDiscount + $maxDiscount) / 2;
            }

            $effectivePrice = $basePrice * (1 - $discountRate / 100);
            $commissionRate = $esim->ctv_commission_rate ?? $collaborator->commission_rate ?? 0;

            $esim->base_price = $basePrice;
            $esim->discount_rate = $discountRate;
            $esim->effective_price = $effectivePrice;
            $esim->commission_rate = $commissionRate;
            $esim->commission_amount = $effectivePrice * ($commissionRate / 100);
            $esim->profit_margin = $effectivePrice - ($esim->product_c_price ?? 0);
            $esim->total_savings = $basePrice - $effectivePrice;

            return $esim;
        });

        return response()->json([
            'success' => true,
            'data' => [
                'country' => $country,
                'esims' => $esims
            ]
        ]);
    }

    /**
     * Get detailed information about a specific eSIM product
     */
    public function show(Request $request, $id)
    {
        $collaborator = $request->collaborator;
        $collaborator->load('level'); // Eager load level relationship

        $esim = Esim::findOrFail($id);

        // Calculate effective pricing
        $basePrice = $esim->ctv_price;

        // Get discount rate from collaborator level
        $discountRate = 0;
        if ($collaborator->level) {
            $minDiscount = $collaborator->level->min_discount_rate;
            $maxDiscount = $collaborator->level->max_discount_rate;
            $discountRate = ($minDiscount + $maxDiscount) / 2;
        }

        $effectivePrice = $basePrice * (1 - $discountRate / 100);
        $commissionRate = $esim->ctv_commission_rate ?? $collaborator->commission_rate ?? 0;

        $esim->base_price = $basePrice;
        $esim->discount_rate = $discountRate;
        $esim->effective_price = $effectivePrice;
        $esim->commission_rate = $commissionRate;
        $esim->commission_amount = $effectivePrice * ($commissionRate / 100);
        $esim->profit_margin = $effectivePrice - ($esim->product_c_price ?? 0);
        $esim->total_savings = $basePrice - $effectivePrice;

        // Get sales statistics for this eSIM
        $salesStats = DB::table('orders')
            ->join('order_items', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.esim_id', $id)
            ->where('orders.collaborator_id', $collaborator->id)
            ->selectRaw('COUNT(*) as total_orders, SUM(order_items.quantity) as total_quantity, SUM(orders.commission_amount) as total_commission')
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'esim' => $esim,
                'sales_stats' => $salesStats
            ]
        ]);
    }

    /**
     * Get available regions/countries
     */
    public function regions(Request $request)
    {
        $regions = Esim::query()
            ->select('product_region')
            ->where('is_buy', true)
            ->whereNotNull('product_region')
            ->distinct()
            ->orderBy('product_region')
            ->pluck('product_region');

        return response()->json([
            'success' => true,
            'data' => $regions
        ]);
    }

    /**
     * Get available suppliers
     */
    public function suppliers()
    {
        $suppliers = Esim::query()
            ->select('supplier')
            ->where('is_buy', true)
            ->whereNotNull('supplier')
            ->distinct()
            ->orderBy('supplier')
            ->pluck('supplier');

        return response()->json([
            'success' => true,
            'data' => $suppliers
        ]);
    }

    /**
     * Get pricing comparison between regular and CTV prices
     */
    public function pricingComparison(Request $request)
    {
        $collaborator = $request->collaborator;
        $collaborator->load('level'); // Eager load level relationship

        $esims = Esim::query()
            ->select([
                'id',
                'product_name',
                'product_name_vi',
                'product_price',
                'ctv_price',
                'ctv_commission_rate'
            ])
            ->where('is_buy', true)
            ->whereNotNull('ctv_price')
            ->orderBy('product_name')
            ->get();

        $comparison = $esims->map(function ($esim) use ($collaborator) {
            $regularPrice = $esim->product_price;
            $basePrice = $esim->ctv_price;

            // Get discount rate from collaborator level
            $discountRate = 0;
            if ($collaborator->level) {
                $minDiscount = $collaborator->level->min_discount_rate;
                $maxDiscount = $collaborator->level->max_discount_rate;
                $discountRate = ($minDiscount + $maxDiscount) / 2;
            }

            $effectivePrice = $basePrice * (1 - $discountRate / 100);
            $totalSavings = $regularPrice - $effectivePrice;
            $savingsPercentage = $regularPrice > 0 ? ($totalSavings / $regularPrice) * 100 : 0;

            $commissionRate = $esim->ctv_commission_rate ?? $collaborator->commission_rate ?? 0;
            $commissionAmount = $effectivePrice * ($commissionRate / 100);

            return [
                'id' => $esim->id,
                'product_name' => $esim->product_name,
                'product_name_vi' => $esim->product_name_vi,
                'regular_price' => $regularPrice,
                'base_price' => $basePrice,
                'discount_rate' => $discountRate,
                'effective_price' => $effectivePrice,
                'total_savings' => $totalSavings,
                'savings_percentage' => round($savingsPercentage, 2),
                'commission_rate' => $commissionRate,
                'commission_amount' => $commissionAmount
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $comparison
        ]);
    }
}
