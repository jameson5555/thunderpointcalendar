<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_PENDING = 'pending';

    public const PAYMENT_SUBMITTED = 'submitted';

    protected $fillable = [
        'booking_group',
        'living_area_id',
        'created_by',
        'approved_by',
        'cancelled_by',
        'guest_name',
        'start_date',
        'end_date',
        'status',
        'note',
        'amount_cents',
        'payment_status',
        'payment_method',
        'payment_reference',
        'approved_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function livingArea(): BelongsTo
    {
        return $this->belongsTo(LivingArea::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopeBlocking(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_DRAFT, self::STATUS_ACTIVE]);
    }

    public function scopeInGroup(Builder $query, string $group): Builder
    {
        if (! ctype_digit($group)) {
            return $query->where('booking_group', $group);
        }

        return $query->where(fn (Builder $query) => $query
            ->where('booking_group', $group)
            ->orWhere(fn (Builder $query) => $query->whereKey($group)->whereNull('booking_group')));
    }

    public function groupKey(): string
    {
        return $this->booking_group ?: (string) $this->id;
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_DRAFT => 'Pending approval',
            self::STATUS_ACTIVE => 'Confirmed',
            'mixed' => 'See area statuses',
            default => ucfirst($status),
        };
    }

    public function areaStatus(): array
    {
        return [
            'name' => $this->livingArea?->name ?? 'Unknown area',
            'status' => self::statusLabel($this->status),
            'reason' => $this->decline_reason,
        ];
    }

    public function scopeOverlapping(Builder $query, CarbonInterface|string $startDate, CarbonInterface|string $endDate): Builder
    {
        $start = $startDate instanceof CarbonInterface ? $startDate->toDateString() : $startDate;
        $end = $endDate instanceof CarbonInterface ? $endDate->toDateString() : $endDate;

        return $query
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start);
    }

    public function nights(): int
    {
        return $this->start_date->diffInDays($this->end_date) + 1;
    }
}
