<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('collaborator_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // Tên cấp (VD: Đồng, Bạc, Vàng, Kim cương)
            $table->string('code')->unique(); // Mã cấp (VD: BRONZE, SILVER, GOLD, DIAMOND)
            $table->text('description')->nullable(); // Mô tả cấp
            $table->decimal('min_commission_rate', 5, 2)->default(0); // Tỷ lệ hoa hồng tối thiểu %
            $table->decimal('max_commission_rate', 5, 2)->default(0); // Tỷ lệ hoa hồng tối đa %
            $table->decimal('min_discount_rate', 5, 2)->default(0); // Tỷ lệ chiết khấu tối thiểu %
            $table->decimal('max_discount_rate', 5, 2)->default(0); // Tỷ lệ chiết khấu tối đa %
            $table->decimal('min_monthly_revenue', 15, 2)->default(0); // Doanh thu tối thiểu/tháng để đạt cấp
            $table->integer('min_monthly_orders')->default(0); // Số đơn hàng tối thiểu/tháng để đạt cấp
            $table->decimal('credit_limit', 15, 2)->default(0); // Hạn mức tín dụng cho cấp này
            $table->json('benefits')->nullable(); // Quyền lợi của cấp (JSON)
            $table->json('requirements')->nullable(); // Yêu cầu để đạt cấp (JSON)
            $table->integer('priority')->default(0); // Thứ tự ưu tiên (số càng cao càng cao cấp)
            $table->boolean('is_active')->default(true); // Trạng thái hoạt động
            $table->string('color')->nullable(); // Màu sắc đại diện cho cấp
            $table->string('icon')->nullable(); // Icon đại diện cho cấp
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('collaborator_levels');
    }
};