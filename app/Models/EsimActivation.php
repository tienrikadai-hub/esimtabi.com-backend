<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EsimActivation extends Model
{
    use HasFactory;

    protected $fillable = [
        'iccid',
        'redemption_code',
        'product_name',
        'partner_order_code',
        'order_id',
        'order_code',
        'collaborator_id',
        'customer_email',
        'customer_phone',
        'status',
        'activated_at',
        'expires_at',
        'raw_data',
    ];

    protected $casts = [
        'raw_data' => 'array',
        'activated_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * Relationship với Order
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Relationship với Collaborator
     */
    public function collaborator(): BelongsTo
    {
        return $this->belongsTo(Collaborator::class);
    }

    /**
     * Scope để lọc theo ICCID
     */
    public function scopeByIccid($query, $iccid)
    {
        return $query->where('iccid', $iccid);
    }

    /**
     * Scope để lọc theo partner order code
     */
    public function scopeByPartnerOrderCode($query, $partnerOrderCode)
    {
        return $query->where('partner_order_code', $partnerOrderCode);
    }

    /**
     * Scope để lọc theo order code
     */
    public function scopeByOrderCode($query, $orderCode)
    {
        return $query->where('order_code', $orderCode);
    }

    /**
     * Scope để lọc theo collaborator
     */
    public function scopeByCollaborator($query, $collaboratorId)
    {
        return $query->where('collaborator_id', $collaboratorId);
    }

    /**
     * Scope để lọc theo status
     */
    public function scopeWithStatus($query, $status)
    {
        return $query->where('status', $status);
    }
}
