<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalDelegation extends Model
{
    public const TIMEZONE = 'Asia/Kolkata';

    protected $fillable = [
        'approver_id',
        'delegate_id',
        'from_date',
        'to_date',
        'reason',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'from_date' => 'date',
        'to_date' => 'date',
        'is_active' => 'boolean',
    ];

    public static function todayDate(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActiveOn(Builder $query, ?string $date = null): Builder
    {
        $date ??= self::todayDate();

        return $query
            ->where('is_active', true)
            ->whereDate('from_date', '<=', $date)
            ->whereDate('to_date', '>=', $date);
    }

    public static function hasActiveDelegationForUser(int $delegateId, ?string $date = null): bool
    {
        if ($delegateId <= 0) {
            return false;
        }

        return static::query()
            ->activeOn($date)
            ->where('delegate_id', $delegateId)
            ->exists();
    }

    /**
     * Return approver IDs that have actively delegated to $delegateId on $date.
     *
     * @return list<int>
     */
    public static function activeDelegatorIdsForDelegate(int $delegateId, ?string $date = null): array
    {
        if ($delegateId <= 0) {
            return [];
        }

        return static::query()
            ->activeOn($date)
            ->where('delegate_id', $delegateId)
            ->pluck('approver_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Return active delegate user IDs for a list of approver IDs on $date.
     *
     * @param  list<int>  $approverIds
     * @return list<int>
     */
    public static function activeDelegateIdsForApprovers(array $approverIds, ?string $date = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $approverIds))));
        if ($ids === []) {
            return [];
        }

        return static::query()
            ->activeOn($date)
            ->whereIn('approver_id', $ids)
            ->pluck('delegate_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public static function hasOverlapForApprover(
        int $approverId,
        string $fromDate,
        string $toDate,
        ?int $ignoreId = null
    ): bool {
        return static::query()
            ->where('approver_id', $approverId)
            ->where('is_active', true)
            ->when($ignoreId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
            ->whereDate('from_date', '<=', $toDate)
            ->whereDate('to_date', '>=', $fromDate)
            ->exists();
    }
}
