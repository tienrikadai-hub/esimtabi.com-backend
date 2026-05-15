<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\WalletTransaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CollaboratorDashboardController extends Controller
{
    /**
     * Lấy thống kê tổng quan cho CTV Dashboard
     */
    public function overview(Request $request)
    {
        $collaborator = $request->collaborator;
        $period = $request->get('period', 'month'); // day, week, month, year
        
        // Xác định khoảng thời gian
        $startDate = $this->getStartDate($period);
        $endDate = Carbon::now();

        // Thống kê đơn hàng
        $orderStats = $this->getOrderStats($collaborator->id, $startDate, $endDate);
        
        // Thống kê doanh thu
        $revenueStats = $this->getRevenueStats($collaborator->id, $startDate, $endDate);
        
        // Thống kê hoa hồng
        $commissionStats = $this->getCommissionStats($collaborator->id, $startDate, $endDate);

        return response()->json([
            'success' => true,
            'data' => [
                'period' => $period,
                'date_range' => [
                    'start' => $startDate->format('Y-m-d'),
                    'end' => $endDate->format('Y-m-d')
                ],
                'orders' => $orderStats,
                'revenue' => $revenueStats,
                'commission' => $commissionStats,
                'wallet_balance' => $collaborator->wallet_balance
            ]
        ]);
    }

    /**
     * Lấy biểu đồ theo thời gian
     */
    public function charts(Request $request)
    {
        $collaborator = $request->collaborator;
        $period = $request->get('period', 'month');
        $type = $request->get('type', 'revenue'); // revenue, orders, commission
        
        $startDate = $this->getStartDate($period);
        $endDate = Carbon::now();
        
        $chartData = $this->getChartData($collaborator->id, $startDate, $endDate, $period, $type);

        return response()->json([
            'success' => true,
            'data' => [
                'period' => $period,
                'type' => $type,
                'chart_data' => $chartData
            ]
        ]);
    }

    /**
     * Lấy thống kê đơn hàng
     */
    private function getOrderStats($collaboratorId, $startDate, $endDate)
    {
        $totalOrders = Order::where('collaborator_id', $collaboratorId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();
            
        $completedOrders = Order::where('collaborator_id', $collaboratorId)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();
            
        $pendingOrders = Order::where('collaborator_id', $collaboratorId)
            ->where('status', 'pending')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();
            
        $cancelledOrders = Order::where('collaborator_id', $collaboratorId)
            ->where('status', 'cancelled')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        return [
            'total' => $totalOrders,
            'completed' => $completedOrders,
            'pending' => $pendingOrders,
            'cancelled' => $cancelledOrders,
            'completion_rate' => $totalOrders > 0 ? round(($completedOrders / $totalOrders) * 100, 2) : 0
        ];
    }

    /**
     * Lấy thống kê doanh thu
     */
    private function getRevenueStats($collaboratorId, $startDate, $endDate)
    {
        $totalRevenue = Order::where('collaborator_id', $collaboratorId)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->sum('ctv_price');
            
        $averageOrderValue = Order::where('collaborator_id', $collaboratorId)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->avg('ctv_price');

        return [
            'total' => $totalRevenue ?: 0,
            'average_order_value' => round($averageOrderValue ?: 0, 2)
        ];
    }

    /**
     * Lấy thống kê hoa hồng
     */
    private function getCommissionStats($collaboratorId, $startDate, $endDate)
    {
        $totalCommission = Order::where('collaborator_id', $collaboratorId)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->sum('commission_amount');
            
        $paidCommission = WalletTransaction::where('collaborator_id', $collaboratorId)
            ->where('type', 'commission')
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->sum('amount');

        return [
            'total' => $totalCommission ?: 0,
            'paid' => $paidCommission ?: 0,
            'pending' => ($totalCommission ?: 0) - ($paidCommission ?: 0)
        ];
    }

    /**
     * Lấy dữ liệu biểu đồ
     */
    private function getChartData($collaboratorId, $startDate, $endDate, $period, $type)
    {
        $dateFormat = $this->getDateFormat($period);
        $groupBy = $this->getGroupBy($period);
        
        $query = Order::where('collaborator_id', $collaboratorId)
            ->whereBetween('created_at', [$startDate, $endDate]);
            
        if ($type === 'revenue') {
            $query->where('status', 'completed');
            $data = $query->select(
                DB::raw("DATE_FORMAT(created_at, '$dateFormat') as date"),
                DB::raw('SUM(ctv_price) as value')
            )->groupBy('date')->orderBy('date')->get();
        } elseif ($type === 'orders') {
            $data = $query->select(
                DB::raw("DATE_FORMAT(created_at, '$dateFormat') as date"),
                DB::raw('COUNT(*) as value')
            )->groupBy('date')->orderBy('date')->get();
        } elseif ($type === 'commission') {
            $query->where('status', 'completed');
            $data = $query->select(
                DB::raw("DATE_FORMAT(created_at, '$dateFormat') as date"),
                DB::raw('SUM(commission_amount) as value')
            )->groupBy('date')->orderBy('date')->get();
        }

        return $data->map(function ($item) {
            return [
                'date' => $item->date,
                'value' => floatval($item->value)
            ];
        });
    }

    /**
     * Lấy ngày bắt đầu theo period
     */
    private function getStartDate($period)
    {
        switch ($period) {
            case 'day':
                return Carbon::today();
            case 'week':
                return Carbon::now()->startOfWeek();
            case 'month':
                return Carbon::now()->startOfMonth();
            case 'year':
                return Carbon::now()->startOfYear();
            default:
                return Carbon::now()->startOfMonth();
        }
    }

    /**
     * Lấy format ngày cho biểu đồ
     */
    private function getDateFormat($period)
    {
        switch ($period) {
            case 'day':
                return '%Y-%m-%d %H:00';
            case 'week':
            case 'month':
                return '%Y-%m-%d';
            case 'year':
                return '%Y-%m';
            default:
                return '%Y-%m-%d';
        }
    }

    /**
     * Lấy group by cho biểu đồ
     */
    private function getGroupBy($period)
    {
        switch ($period) {
            case 'day':
                return 'HOUR(created_at)';
            case 'week':
            case 'month':
                return 'DATE(created_at)';
            case 'year':
                return 'YEAR(created_at), MONTH(created_at)';
            default:
                return 'DATE(created_at)';
        }
    }
}
