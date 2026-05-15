<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CollaboratorLevel extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'code',
        'description',
        'min_commission_rate',
        'max_commission_rate',
        'min_discount_rate',
        'max_discount_rate',
        'min_monthly_revenue',
        'min_monthly_orders',
        'credit_limit',
        'benefits',
        'requirements',
        'priority',
        'is_active',
        'color',
        'icon',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'min_commission_rate' => 'integer',
        'max_commission_rate' => 'integer',
        'min_discount_rate' => 'integer',
        'max_discount_rate' => 'integer',
        'min_monthly_revenue' => 'integer',
        'credit_limit' => 'integer',
        'benefits' => 'array',
        'requirements' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Get the collaborators for this level.
     */
    public function collaborators()
    {
        return $this->hasMany(Collaborator::class, 'level_id');
    }

    /**
     * Scope a query to only include active levels.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to order by priority.
     */
    public function scopeByPriority($query, $direction = 'desc')
    {
        return $query->orderBy('priority', $direction);
    }

    /**
     * Check if a collaborator meets the requirements for this level.
     */
    public function meetsRequirements($monthlyRevenue, $monthlyOrders)
    {
        return $monthlyRevenue >= $this->min_monthly_revenue && 
               $monthlyOrders >= $this->min_monthly_orders;
    }

    /**
     * Get the next higher level.
     */
    public function getNextLevel()
    {
        return static::where('priority', '>', $this->priority)
                    ->where('is_active', true)
                    ->orderBy('priority', 'asc')
                    ->first();
    }

    /**
     * Get the previous lower level.
     */
    public function getPreviousLevel()
    {
        return static::where('priority', '<', $this->priority)
                    ->where('is_active', true)
                    ->orderBy('priority', 'desc')
                    ->first();
    }

    /**
     * Get the default level (lowest priority).
     */
    public static function getDefaultLevel()
    {
        return static::where('is_active', true)
                    ->orderBy('priority', 'asc')
                    ->first();
    }

    /**
     * Get the highest level.
     */
    public static function getHighestLevel()
    {
        return static::where('is_active', true)
                    ->orderBy('priority', 'desc')
                    ->first();
    }

    /**
     * Find the appropriate level based on performance metrics.
     */
    public static function findLevelByPerformance($monthlyRevenue, $monthlyOrders)
    {
        return static::where('is_active', true)
                    ->where('min_monthly_revenue', '<=', $monthlyRevenue)
                    ->where('min_monthly_orders', '<=', $monthlyOrders)
                    ->orderBy('priority', 'desc')
                    ->first() ?? static::getDefaultLevel();
    }
}