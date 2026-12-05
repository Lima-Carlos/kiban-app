<?php

namespace App\Modules\Caixa\Models;

use App\Models\User;
use App\Modules\Caixa\Enums\InstallmentStatus;
use App\Support\Payments\PaymentMethod;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One installment of a charge (number 0 = the down payment): due day and amount; when paid, the day, the amount that
 * really came in and how. "Overdue" is not stored: it is open and past the due day in the company's time zone.
 */
class Installment extends Model
{
    use BelongsToTenant;

    protected $table = 'cx_installments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'due_on' => 'immutable_date',
            'amount_cents' => 'integer',
            'paid_on' => 'immutable_date',
            'paid_cents' => 'integer',
            'paid_method' => PaymentMethod::class,
            'paid_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Receivable, $this>
     */
    public function receivable(): BelongsTo
    {
        return $this->belongsTo(Receivable::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * Open installments of charges that were not cancelled.
     *
     * @param  Builder<Installment>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('paid_on')->whereHas('receivable', fn (Builder $receivable) => $receivable->whereNull('cancelled_at'));
    }

    /** The company's today (the due days are dates in its time zone). */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(CaixaSetting::timezone())->startOfDay();
    }

    public function status(?CarbonImmutable $today = null): InstallmentStatus
    {
        if ($this->paid_on !== null) {
            return InstallmentStatus::Paid;
        }

        if ($this->receivable?->isCancelled()) {
            return InstallmentStatus::Cancelled;
        }

        $today ??= static::today();
        $due = $this->due_on->toDateString();

        return match (true) {
            $due < $today->toDateString() => InstallmentStatus::Overdue,
            $due === $today->toDateString() => InstallmentStatus::DueToday,
            default => InstallmentStatus::Open,
        };
    }

    /** Days past the due day (0 when not late). */
    public function daysLate(?CarbonImmutable $today = null): int
    {
        $today ??= static::today();

        return $this->paid_on === null && $this->due_on->lt($today) ? (int) $this->due_on->diffInDays($today) : 0;
    }

    /** "Entrada", "Parcela 2 de 3" or "À vista". */
    public function label(?int $count = null): string
    {
        if ($this->number === 0) {
            return __('payments.down');
        }

        $count ??= $this->receivable?->installmentCount() ?? 1;

        return $count <= 1 ? __('payments.single') : __('payments.installment', ['number' => $this->number, 'count' => $count]);
    }
}
