<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Collaborator extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'code',
        'company_name',
        'address',
        'commission_rate',
        'wallet_balance',
        'discount_rate',
        'status',
        'payment_method',
        'credit_limit',
        'bank_account',
        'bank_name',
         'bank_info',
         'tax_code',
         'notes',
         'level_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'commission_rate' => 'integer',
        'wallet_balance' => 'integer',
        'discount_rate' => 'integer',
        'credit_limit' => 'integer',
    ];

    /**
     * Get the orders for the collaborator.
     */
    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Get the wallet transactions for the collaborator.
     */
    public function walletTransactions()
    {
        return $this->hasMany(WalletTransaction::class);
    }

    /**
     * Get the level for the collaborator.
     */
    public function level()
    {
        return $this->belongsTo(CollaboratorLevel::class);
    }

    /**
     * Check if collaborator is active.
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Check if collaborator has sufficient balance.
     */
    public function hasSufficientBalance(float $amount): bool
    {
        return $this->wallet_balance >= $amount;
    }

    /**
     * Deduct amount from wallet balance.
     */
    public function deductBalance(float $amount): bool
    {
        if ($this->hasSufficientBalance($amount)) {
            $this->wallet_balance -= $amount;
            return $this->save();
        }
        return false;
    }

    /**
     * Add amount to wallet balance.
     */
    public function addBalance(float $amount): bool
    {
        $this->wallet_balance += $amount;
        return $this->save();
    }

    /**
     * Get the current level name.
     */
    public function getLevelName(): string
    {
        return $this->level ? $this->level->name : 'Chưa có cấp';
    }

    /**
     * Get the current level commission rate range.
     */
    public function getLevelCommissionRange(): array
    {
        if (!$this->level) {
            return ['min' => 0, 'max' => 0];
        }
        return [
            'min' => $this->level->min_commission_rate,
            'max' => $this->level->max_commission_rate
        ];
    }

    /**
     * Get the current level discount rate range.
     */
    public function getLevelDiscountRange(): array
    {
        if (!$this->level) {
            return ['min' => 0, 'max' => 0];
        }
        return [
            'min' => $this->level->min_discount_rate,
            'max' => $this->level->max_discount_rate
        ];
    }

    /**
     * Check if collaborator can be upgraded to next level.
     */
    public function canUpgradeLevel($monthlyRevenue, $monthlyOrders): bool
    {
        if (!$this->level) {
            return false;
        }
        
        $nextLevel = $this->level->getNextLevel();
        if (!$nextLevel) {
            return false;
        }
        
        return $nextLevel->meetsRequirements($monthlyRevenue, $monthlyOrders);
    }

    /**
     * Upgrade collaborator to appropriate level based on performance.
     */
    public function upgradeLevel($monthlyRevenue, $monthlyOrders): bool
    {
        $appropriateLevel = CollaboratorLevel::findLevelByPerformance($monthlyRevenue, $monthlyOrders);
        
        if ($appropriateLevel && (!$this->level || $appropriateLevel->priority > $this->level->priority)) {
            $this->level_id = $appropriateLevel->id;
            return $this->save();
        }
        
        return false;
    }
}
