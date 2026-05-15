<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\CollaboratorLevel;

class CollaboratorLevelSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $levels = [
            [
                'name' => 'Đồng',
                'code' => 'BRONZE',
                'description' => 'Cấp cộng tác viên mới, phù hợp cho những người mới bắt đầu',
                'min_commission_rate' => 5.00,
                'max_commission_rate' => 8.00,
                'min_discount_rate' => 2.00,
                'max_discount_rate' => 5.00,
                'min_monthly_revenue' => 0,
                'min_monthly_orders' => 0,
                'credit_limit' => 1000000,
                'benefits' => [
                    'Hoa hồng 5-8%',
                    'Chiết khấu 2-5%',
                    'Hỗ trợ kỹ thuật cơ bản',
                    'Tài liệu hướng dẫn'
                ],
                'requirements' => [
                    'Đăng ký tài khoản',
                    'Xác thực thông tin cơ bản'
                ],
                'priority' => 1,
                'is_active' => true,
                'color' => '#CD7F32',
                'icon' => 'bronze-medal'
            ],
            [
                'name' => 'Bạc',
                'code' => 'SILVER',
                'description' => 'Cấp cộng tác viên có kinh nghiệm, doanh thu ổn định',
                'min_commission_rate' => 8.00,
                'max_commission_rate' => 12.00,
                'min_discount_rate' => 5.00,
                'max_discount_rate' => 8.00,
                'min_monthly_revenue' => 5000000,
                'min_monthly_orders' => 20,
                'credit_limit' => 5000000,
                'benefits' => [
                    'Hoa hồng 8-12%',
                    'Chiết khấu 5-8%',
                    'Hỗ trợ kỹ thuật ưu tiên',
                    'Tài liệu marketing chuyên sâu',
                    'Báo cáo doanh thu chi tiết'
                ],
                'requirements' => [
                    'Doanh thu tối thiểu 5 triệu/tháng',
                    'Tối thiểu 20 đơn hàng/tháng',
                    'Hoạt động liên tục 3 tháng'
                ],
                'priority' => 2,
                'is_active' => true,
                'color' => '#C0C0C0',
                'icon' => 'silver-medal'
            ],
            [
                'name' => 'Vàng',
                'code' => 'GOLD',
                'description' => 'Cấp cộng tác viên xuất sắc, doanh thu cao và ổn định',
                'min_commission_rate' => 12.00,
                'max_commission_rate' => 16.00,
                'min_discount_rate' => 8.00,
                'max_discount_rate' => 12.00,
                'min_monthly_revenue' => 15000000,
                'min_monthly_orders' => 50,
                'credit_limit' => 15000000,
                'benefits' => [
                    'Hoa hồng 12-16%',
                    'Chiết khấu 8-12%',
                    'Hỗ trợ kỹ thuật VIP',
                    'Tài liệu marketing độc quyền',
                    'Báo cáo phân tích chuyên sâu',
                    'Tham gia sự kiện đặc biệt',
                    'Quà tặng định kỳ'
                ],
                'requirements' => [
                    'Doanh thu tối thiểu 15 triệu/tháng',
                    'Tối thiểu 50 đơn hàng/tháng',
                    'Hoạt động liên tục 6 tháng',
                    'Đánh giá khách hàng tốt'
                ],
                'priority' => 3,
                'is_active' => true,
                'color' => '#FFD700',
                'icon' => 'gold-medal'
            ],
            [
                'name' => 'Bạch kim',
                'code' => 'PLATINUM',
                'description' => 'Cấp cộng tác viên chuyên nghiệp, doanh thu rất cao',
                'min_commission_rate' => 16.00,
                'max_commission_rate' => 20.00,
                'min_discount_rate' => 12.00,
                'max_discount_rate' => 15.00,
                'min_monthly_revenue' => 30000000,
                'min_monthly_orders' => 100,
                'credit_limit' => 30000000,
                'benefits' => [
                    'Hoa hồng 16-20%',
                    'Chiết khấu 12-15%',
                    'Hỗ trợ kỹ thuật 24/7',
                    'Account manager riêng',
                    'Tài liệu và công cụ độc quyền',
                    'Ưu tiên trong các chương trình khuyến mãi',
                    'Tham gia hội nghị thường niên',
                    'Quà tặng cao cấp'
                ],
                'requirements' => [
                    'Doanh thu tối thiểu 30 triệu/tháng',
                    'Tối thiểu 100 đơn hàng/tháng',
                    'Hoạt động liên tục 12 tháng',
                    'Đánh giá khách hàng xuất sắc',
                    'Có đội nhóm bán hàng'
                ],
                'priority' => 4,
                'is_active' => true,
                'color' => '#E5E4E2',
                'icon' => 'platinum-medal'
            ],
            [
                'name' => 'Kim cương',
                'code' => 'DIAMOND',
                'description' => 'Cấp cộng tác viên cao nhất, đối tác chiến lược',
                'min_commission_rate' => 20.00,
                'max_commission_rate' => 25.00,
                'min_discount_rate' => 15.00,
                'max_discount_rate' => 20.00,
                'min_monthly_revenue' => 50000000,
                'min_monthly_orders' => 200,
                'credit_limit' => 50000000,
                'benefits' => [
                    'Hoa hồng 20-25%',
                    'Chiết khấu 15-20%',
                    'Hỗ trợ toàn diện 24/7',
                    'Đội ngũ hỗ trợ riêng',
                    'Tham gia định hướng sản phẩm',
                    'Ưu tiên tuyệt đối trong mọi chương trình',
                    'Du lịch nghỉ dưỡng hàng năm',
                    'Thưởng hiệu suất đặc biệt',
                    'Cơ hội hợp tác phát triển sản phẩm'
                ],
                'requirements' => [
                    'Doanh thu tối thiểu 50 triệu/tháng',
                    'Tối thiểu 200 đơn hàng/tháng',
                    'Hoạt động liên tục 24 tháng',
                    'Đánh giá khách hàng hoàn hảo',
                    'Có hệ thống phân phối rộng khắp',
                    'Đóng góp vào sự phát triển của công ty'
                ],
                'priority' => 5,
                'is_active' => true,
                'color' => '#B9F2FF',
                'icon' => 'diamond'
            ]
        ];

        foreach ($levels as $level) {
            CollaboratorLevel::create($level);
        }
    }
}