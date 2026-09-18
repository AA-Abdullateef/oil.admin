<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stake extends Transaction
{
    protected $table = 'transactions';

    protected static function booted(): void
    {
        static::addGlobalScope('stake', fn (Builder $builder) => $builder->where('type', self::TYPE_STAKE));

        static::creating(function (Stake $stake) {
            $stake->type ??= self::TYPE_STAKE;
            $stake->direction ??= self::DIRECTION_NEUTRAL;
        });
    }

    /**
     * Stakes that are still locked and must be deducted from what the
     * user can sell, buy with, or withdraw (BalanceService::runningStakes).
     * Completed stakes are excluded — once completed, the units are free
     * and the stake is a history record only.
     */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_PROCESSING]);
    }

    /**
     * Stakes that currently earn — only ones an admin has activated.
     * A pending stake locks funds but does not yet earn.
     */
    public function scopeEarning(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PROCESSING);
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(Earning::class, 'stake_id');
    }

    public function getTotalEarnedAttribute(): string
    {
        return (string) $this->earnings()->where('status', Earning::STATUS_PROCESSED)->sum('amount');
    }
}
