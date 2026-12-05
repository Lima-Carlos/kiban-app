<?php

namespace App\Modules\Field\Models;

use App\Models\User;
use App\Modules\Field\Enums\QuoteStatus;
use App\Modules\Field\Filament\Orders\OrderResource;
use App\Modules\Field\Services\FieldFormat;
use App\Support\Payments\Installments;
use App\Support\Payments\PaymentMethod;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quote for a customer: services and materials with prices, a discount, the validity date and the notes the
 * customer reads. It goes to the customer by a link (WhatsApp); the customer approves or declines on the phone
 * (the answer keeps who, when and where from), and the approved quote becomes a work order.
 * Changes go only through QuoteService.
 */
class Quote extends Model
{
    use BelongsToTenant;

    protected $table = 'fd_quotes';

    protected $guarded = ['*'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => QuoteStatus::class,
            'valid_until' => 'immutable_date',
            'discount_cents' => 'integer',
            'total_cents' => 'integer',
            'sent_at' => 'immutable_datetime',
            'viewed_at' => 'immutable_datetime',
            'answered_at' => 'immutable_datetime',
            'payment_method' => PaymentMethod::class,
            'down_payment_percent' => 'decimal:2',
            'down_payment_cents' => 'integer',
            'installments' => 'integer',
            'first_due_on' => 'immutable_date',
        ];
    }

    /** The quote says how the customer pays (method, down payment, installments or first due day). */
    public function hasPaymentTerms(): bool
    {
        return $this->payment_method !== null || $this->down_payment_cents > 0 || $this->installments > 1 || $this->first_due_on !== null;
    }

    /**
     * The down payment and installments (cents, they add up to the total). They start on the day of the approval
     * (or today, before the customer answers), in the company's time zone. Empty without payment terms.
     *
     * @return array<int, array{number: int, due_on: CarbonImmutable, amount_cents: int, down: bool, label: string}>
     */
    public function paymentPlan(): array
    {
        if (! $this->hasPaymentTerms() || $this->total_cents <= 0) {
            return [];
        }

        $timezone = OrderResource::timezone();
        $start = ($this->answered_at ?? CarbonImmutable::now())->setTimezone($timezone)->startOfDay();
        $first = $this->first_due_on !== null ? CarbonImmutable::parse($this->first_due_on->toDateString(), $timezone) : null;
        $lines = Installments::split($this->total_cents, $this->down_payment_cents, $this->installments, $start, $first !== null && $first->gte($start) ? $first : null, $this->installment_interval ?: 'monthly');
        $count = collect($lines)->where('down', false)->count();

        return array_map(fn (array $line): array => $line + [
            'label' => $line['down'] ? __('payments.down') : ($count <= 1 ? __('payments.single') : __('payments.installment', ['number' => $line['number'], 'count' => $count])),
        ], $lines);
    }

    /** "Entrada de R$ 300,00 + 3× de R$ 233,33 · Pix" (for the quote page and messages). */
    public function paymentSummary(): ?string
    {
        if (! $this->hasPaymentTerms()) {
            return null;
        }

        $plan = collect($this->paymentPlan());
        $count = $plan->where('down', false)->count();
        $parts = [];

        if ($this->down_payment_cents > 0) {
            $parts[] = __('field.quotes.payment.down_summary', ['amount' => FieldFormat::money($this->down_payment_cents)]);
        }

        if ($count > 0) {
            $parts[] = $count === 1 ? __('payments.single') : __('field.quotes.payment.installments_summary', ['count' => $count, 'amount' => FieldFormat::money((int) $plan->where('down', false)->first()['amount_cents'])]);
        }

        return implode(' + ', $parts).($this->payment_method ? ' · '.$this->payment_method->getLabel() : '');
    }

    /**
     * @return HasMany<QuoteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'order_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "Quote 000012". */
    public function label(): string
    {
        return __('field.quotes.label', ['number' => str_pad((string) $this->number, 6, '0', STR_PAD_LEFT)]);
    }

    public function subtotalCents(): int
    {
        return (int) $this->items->sum('total_cents');
    }

    /** Sent and past its date (the customer can no longer approve it). */
    public function isExpired(): bool
    {
        return $this->status === QuoteStatus::Sent && $this->valid_until->endOfDay()->isPast();
    }

    /** Can still be changed: only before the customer answers. */
    public function isEditable(): bool
    {
        return ! $this->status->isAnswered();
    }
}
