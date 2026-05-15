<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'description',
        'type',
        'value_percent',
        'value_fixed',
        'min_order_amount',
        'max_uses',
        'used_count',
        'start_date',
        'end_date',
        'is_active',
        'applicable_packages'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'start_date' => 'datetime',
        'end_date' => 'datetime',
        'value_percent' => 'integer',
        'max_uses' => 'integer',
        'used_count' => 'integer',
        'type' => 'string',
        'code' => 'string',
        'applicable_packages' => 'array'
    ];

    /**
     * Kiểm tra xem voucher có hợp lệ không
     */
    public function isValid($orderAmount = 0, $packageCode = null)
    {
        // Kiểm tra trạng thái active
        if (!$this->is_active) {
            return false;
        }

        // Kiểm tra số lần sử dụng
        if ($this->max_uses > 0 && $this->used_count >= $this->max_uses) {
            return false;
        }

        // Kiểm tra thời gian hiệu lực
        $now = now();
        if ($this->start_date && $now < $this->start_date) {
            return false;
        }
        if ($this->end_date && $now > $this->end_date) {
            return false;
        }

        // Kiểm tra giá trị đơn hàng tối thiểu
        if ($orderAmount < $this->min_order_amount) {
            return false;
        }

        // Kiểm tra gói cước có trong danh sách áp dụng
        if (!empty($this->applicable_packages) && $packageCode) {
            // Check if any package code in the array matches applicable packages
            $hasValidPackage = false;
            foreach ($packageCode as $code) {
                if (in_array($code, $this->applicable_packages)) {
                    $hasValidPackage = true;
                    break;
                }
            }
            if (!$hasValidPackage) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tính toán giá trị giảm giá
     */
    public function calculateDiscount($orderAmount, $packageCode = null)
    {
        if (!$this->isValid($orderAmount, $packageCode)) {
            return 0;
        }

        if ($this->type === 'percentage') {
            return ($orderAmount * $this->value_percent) / 100;
        }

        return min($this->value_fixed, $orderAmount);
    }

    /**
     * Tăng số lần sử dụng voucher
     */
    public function incrementUsage()
    {
        $this->increment('used_count');
    }
}
