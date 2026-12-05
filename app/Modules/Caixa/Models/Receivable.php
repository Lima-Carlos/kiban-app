<?php

namespace App\Modules\Caixa\Models;

use App\Models\User;
use App\Modules\Field\Models\Customer;
use App\Modules\Field\Models\Quote;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\ReportsFirstSteps;
use App\Support\Payments\PaymentMethod;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A charge for a customer ("A receber"): what for, the total and its installments (down payment + N), the method the
 * customer said they would use and, optionally, the Campo quote or work order it came from.
 * Changes go only through ReceivableService.
 */
class Receivable extends Model
{
    use BelongsToTenant, ReportsFirstSteps;

    protected $table = 'cx_receivables';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'total_cents' => 'integer',
            'payment_method' => PaymentMethod::class,
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<Installment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class)->orderBy('number');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "Charge 000012". */
    public function label(): string
    {
        return __('caixa.receivables.label', ['number' => str_pad((string) $this->number, 6, '0', STR_PAD_LEFT)]);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function paidCents(): int
    {
        return (int) $this->installments->whereNotNull('paid_on')->sum('paid_cents');
    }

    /** What is still open (cancelled charges owe nothing). */
    public function openCents(): int
    {
        return $this->isCancelled() ? 0 : (int) $this->installments->whereNull('paid_on')->sum('amount_cents');
    }

    public function isPaid(): bool
    {
        return ! $this->isCancelled() && $this->installments->isNotEmpty() && $this->installments->every(fn (Installment $installment): bool => $installment->paid_on !== null);
    }

    /** The first installment still open (to charge, with the Pix). */
    public function nextOpen(): ?Installment
    {
        return $this->isCancelled() ? null : $this->installments->whereNull('paid_on')->sortBy([['due_on', 'asc'], ['number', 'asc']])->first();
    }

    /** Number of installments after the down payment ("3" in "Entrada + 3x"). */
    public function installmentCount(): int
    {
        return $this->installments->where('number', '>', 0)->count();
    }
}
