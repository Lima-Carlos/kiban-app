<?php

namespace App\Modules\Caixa\Services;

use App\Models\User;
use App\Modules\Caixa\Models\CaixaSetting;
use App\Modules\Caixa\Models\Installment;
use App\Modules\Caixa\Models\Receivable;
use App\Modules\Field\Models\Customer;
use App\Modules\Field\Models\Quote;
use App\Modules\Field\Models\QuoteItem;
use App\Modules\Field\Models\WorkOrder;
use App\Support\Payments\Installments;
use App\Support\Payments\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every change of a charge goes through here:
 * - create: the next number of the company and the installments (down payment + N, the last one takes the rounding,
 *   so they always add up to the total);
 * - change (only while nothing was paid): the installments are made again;
 * - "Recebi": an installment is paid in one tap (today, the full amount, the method the customer chose), or with
 *   another day/amount/method; a payment by mistake can be undone;
 * - cancel (with the reason): the open installments stop counting, the paid ones stay;
 * - from a Campo quote approved by the customer: one charge per quote, with the quote's terms (Caixa + Campo).
 */
class ReceivableService
{
    /**
     * @param  array<string, mixed>  $data  customer_id, description, total_cents, payment_method, down_payment_cents or
     *                                      down_payment_percent, installments, first_due_on, installment_interval,
     *                                      start_on, notes, quote_id, work_order_id
     */
    public function create(array $data, ?User $by): Receivable
    {
        $customer = Customer::query()->find($data['customer_id'] ?? null) ?? throw new CaixaException(__('caixa.errors.customer_required'));
        $lines = $this->plan($data);

        return DB::transaction(function () use ($data, $by, $customer, $lines): Receivable {
            $settings = CaixaSetting::query()->lockForUpdate()->first() ?? CaixaSetting::current();
            $number = (int) $settings->last_receivable_number + 1;
            $settings->forceFill(['last_receivable_number' => $number])->save();

            $receivable = new Receivable;
            $receivable->forceFill([
                'number' => $number,
                'customer_id' => $customer->getKey(),
                'description' => mb_substr(trim((string) $data['description']), 0, 255),
                'total_cents' => (int) $data['total_cents'],
                'payment_method' => $this->method($data['payment_method'] ?? null),
                'quote_id' => $data['quote_id'] ?? null,
                'work_order_id' => filled($data['work_order_id'] ?? null) && WorkOrder::query()->whereKey($data['work_order_id'])->exists() ? (int) $data['work_order_id'] : null,
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                'created_by' => $by?->getKey(),
            ])->save();

            $this->writeInstallments($receivable, $lines);

            return $receivable->load('installments');
        });
    }

    /**
     * Changes a charge while nothing was paid (the installments are made again).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Receivable $receivable, array $data): Receivable
    {
        if ($receivable->isCancelled() || $receivable->installments()->whereNotNull('paid_on')->exists()) {
            throw new CaixaException(__('caixa.errors.has_payments'));
        }

        $data += ['customer_id' => $receivable->customer_id, 'start_on' => $receivable->installments()->min('due_on')];
        $customer = Customer::query()->find($data['customer_id']) ?? throw new CaixaException(__('caixa.errors.customer_required'));
        $lines = $this->plan($data);

        return DB::transaction(function () use ($receivable, $data, $customer, $lines): Receivable {
            $receivable->forceFill([
                'customer_id' => $customer->getKey(),
                'description' => mb_substr(trim((string) $data['description']), 0, 255),
                'total_cents' => (int) $data['total_cents'],
                'payment_method' => $this->method($data['payment_method'] ?? null),
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            ])->save();

            $receivable->installments()->delete();
            $this->writeInstallments($receivable, $lines);

            return $receivable->load('installments');
        });
    }

    /**
     * The installments a charge would have (also the live preview of the form).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array{number: int, due_on: CarbonImmutable, amount_cents: int, down: bool}>
     */
    public function plan(array $data): array
    {
        $total = (int) ($data['total_cents'] ?? 0);

        if ($total <= 0) {
            throw new CaixaException(__('caixa.errors.total_required'));
        }

        if (blank($data['description'] ?? null)) {
            throw new CaixaException(__('caixa.errors.description_required'));
        }

        $down = filled($data['down_payment_percent'] ?? null)
            ? Installments::percentOf($total, (float) $data['down_payment_percent'])
            : (int) ($data['down_payment_cents'] ?? 0);

        if ($down < 0 || $down > $total) {
            throw new CaixaException(__('caixa.errors.down_too_big'));
        }

        $start = $this->date($data['start_on'] ?? null) ?? Installment::today();
        $first = $this->date($data['first_due_on'] ?? null);

        if ($first !== null && $down > 0 && $first->lt($start)) {
            throw new CaixaException(__('caixa.errors.first_before_down'));
        }

        $interval = in_array($data['installment_interval'] ?? null, Installments::INTERVALS, true) ? $data['installment_interval'] : 'monthly';

        return Installments::split($total, $down, (int) ($data['installments'] ?? 1), $start, $first, $interval);
    }

    /**
     * "Recebi": paid today with the full amount by default.
     */
    public function markPaid(Installment $installment, ?User $by, mixed $paidOn = null, ?int $cents = null, ?string $method = null): Installment
    {
        $installment->loadMissing('receivable');

        if ($installment->paid_on !== null) {
            throw new CaixaException(__('caixa.errors.already_paid'));
        }

        if ($installment->receivable->isCancelled()) {
            throw new CaixaException(__('caixa.errors.cancelled'));
        }

        $today = Installment::today();
        $day = $this->date($paidOn) ?? $today;

        if ($day->gt($today)) {
            throw new CaixaException(__('caixa.errors.paid_in_future'));
        }

        $cents ??= $installment->amount_cents;

        if ($cents <= 0) {
            throw new CaixaException(__('caixa.errors.amount_required'));
        }

        $installment->forceFill([
            'paid_on' => $day->toDateString(),
            'paid_cents' => $cents,
            'paid_method' => $this->method($method) ?? $installment->receivable->payment_method ?? PaymentMethod::Pix,
            'paid_by' => $by?->getKey(),
            'paid_at' => now(),
        ])->save();

        return $installment;
    }

    /** A payment written down by mistake: the installment is open again. */
    public function reopen(Installment $installment): Installment
    {
        $installment->forceFill(['paid_on' => null, 'paid_cents' => null, 'paid_method' => null, 'paid_by' => null, 'paid_at' => null])->save();

        return $installment;
    }

    public function cancel(Receivable $receivable, string $reason): Receivable
    {
        if (blank($reason)) {
            throw new CaixaException(__('caixa.errors.reason_required'));
        }

        if ($receivable->isCancelled()) {
            return $receivable;
        }

        $receivable->forceFill(['cancelled_at' => now(), 'cancel_reason' => mb_substr(trim($reason), 0, 255)])->save();

        return $receivable;
    }

    /** The WhatsApp reminder was opened for this installment (shown as "reminded on..."). */
    public function reminded(Installment $installment): void
    {
        $installment->forceFill(['reminded_at' => now()])->save();
    }

    /**
     * Caixa + Campo: the customer approved a quote on the link, so the charge is made with the quote's terms (the
     * down payment is due the day of the approval). One charge per quote: a second call returns the same one.
     */
    public function fromQuote(Quote $quote): Receivable
    {
        $existing = Receivable::query()->where('quote_id', $quote->getKey())->first();

        if ($existing !== null) {
            return $existing;
        }

        $quote->loadMissing('items');
        $approved = ($quote->answered_at ?? now())->setTimezone(CaixaSetting::timezone())->startOfDay();
        $items = $quote->items->take(3)->map(fn (QuoteItem $item): string => $item->description)->implode(', ');

        return $this->create([
            'customer_id' => $quote->customer_id,
            'description' => Str::limit($quote->label().(filled($quote->title) ? ' · '.$quote->title : ($items !== '' ? ' · '.$items : '')), 250),
            'total_cents' => $quote->total_cents,
            'payment_method' => $quote->payment_method,
            'down_payment_cents' => $quote->down_payment_cents,
            'installments' => $quote->installments,
            'first_due_on' => $quote->first_due_on?->lt($approved) ? null : $quote->first_due_on?->toDateString(),
            'installment_interval' => $quote->installment_interval,
            'start_on' => $approved->toDateString(),
            'quote_id' => $quote->getKey(),
            'work_order_id' => $quote->order_id,
        ], null);
    }

    /** The approved quote became a work order: the charge points to it too (the order's link shows it). */
    public function linkOrder(Quote $quote): void
    {
        if ($quote->order_id !== null) {
            Receivable::query()->where('quote_id', $quote->getKey())->whereNull('work_order_id')->update(['work_order_id' => $quote->order_id]);
        }
    }

    /**
     * @param  array<int, array{number: int, due_on: CarbonImmutable, amount_cents: int, down: bool}>  $lines
     */
    protected function writeInstallments(Receivable $receivable, array $lines): void
    {
        foreach ($lines as $line) {
            $installment = new Installment;
            $installment->forceFill([
                'receivable_id' => $receivable->getKey(),
                'number' => $line['number'],
                'due_on' => $line['due_on']->toDateString(),
                'amount_cents' => $line['amount_cents'],
            ])->save();
        }
    }

    protected function date(mixed $value): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }

        return CarbonImmutable::parse($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value, CaixaSetting::timezone())->startOfDay();
    }

    protected function method(mixed $value): ?PaymentMethod
    {
        return $value instanceof PaymentMethod ? $value : PaymentMethod::tryFrom((string) $value);
    }
}
