<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WalletTransaction extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'collaborator_id',
        'type',
        'amount',
        'balance_before',
        'balance_after',
        'payment_method',
        'transaction_reference',
        'description',
        'status',
        'metadata',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'amount' => 'integer',
        'balance_before' => 'integer', 
        'balance_after' => 'integer',
        'metadata' => 'array',
    ];
    /**
     * Get the collaborator that owns the transaction.
     */
    public function collaborator()
    {
        return $this->belongsTo(Collaborator::class);
    }

    /**
     * Scope a query to only include transactions of a given type.
     */
    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope a query to only include completed transactions.
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Check if transaction is completed.
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }
}
