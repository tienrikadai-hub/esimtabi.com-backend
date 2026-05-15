<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_code',
        'customer_name',
        'customer_email',
        'customer_phone',
        'total_price',
        'status',
        'payment_info',
        'product_list',
        'partner_order_code',
        'esim_info',
        'partner_payload',
        'created_by',
        'voucher_code',
        'discount_amount',
        'collaborator_id',
        'ctv_price',
        'commission_amount',
        'product_type',
        'sim_num_card',
        'address',
        'payment_method',
        'logs',
        'is_fixed',
        'fixed_data',
    ];

    protected $hidden = [
        'created_by',
        'partner_payload'
    ];

    protected $casts = [
        'product_list' => 'array',
        'esim_info' => 'array',
        'partner_payload' => 'array',
        'payment_info' => 'array',
        'total_price' => 'integer',
        'ctv_price' => 'integer',
        'commission_amount' => 'integer',
        'discount_amount' => 'integer',
        'is_fixed' => 'boolean',
    ];

    /**
     * Get the collaborator that owns the order.
     */
    public function collaborator()
    {
        return $this->belongsTo(Collaborator::class);
    }

    /**
     * Scope a query to only include orders for a specific collaborator.
     */
    public function scopeForCollaborator($query, $collaboratorId)
    {
        return $query->where('collaborator_id', $collaboratorId);
    }

    /**
     * Scope a query to only include orders with a specific status.
     */
    public function scopeWithStatus($query, $status)
    {
        return $query->where('status', $status);
    }
}
