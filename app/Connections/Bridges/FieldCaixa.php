<?php

namespace App\Connections\Bridges;

use App\Modules\Caixa\CaixaModule;
use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
use App\Modules\Caixa\Models\CaixaSetting;
use App\Modules\Caixa\Models\Installment;
use App\Modules\Caixa\Models\Receivable;
use App\Modules\Caixa\Services\CaixaMessages;
use App\Modules\Caixa\Services\ReceivableService;
use App\Modules\Field\Enums\QuoteStatus;
use App\Modules\Field\Models\Customer;
use App\Modules\Field\Models\Quote;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Field\Services\FieldFormat;
use App\Support\QrCode;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Campo + Caixa. Without the Caixa in the license, nothing here does anything and the Campo works as always.
 *
 * - A quote approved by the customer on the link becomes a charge with its terms (down payment + installments), and
 *   the charge follows the work order made from the quote (CaixaModule::boot listens to the quote).
 * - The customer's pages of the Campo (quote link, work order report, "your page") show the installments as plain
 *   rows: paid or open when the Caixa has the charge, only the plan before that; and the Pix "copy and paste" of the
 *   first open one when the company wrote its Pix key in the Caixa.
 */
class FieldCaixa
{
    public function __construct(protected TenantContext $context) {}

    public function enabled(): bool
    {
        return (bool) $this->context->current()?->license()->hasModule(CaixaModule::KEY);
    }

    /** The quote was answered: an approval becomes a charge. Never stops the approval (a failure is only reported). */
    public function quoteAnswered(Quote $quote): void
    {
        if (! $this->enabled() || $quote->status !== QuoteStatus::Approved) {
            return;
        }

        try {
            app(ReceivableService::class)->fromQuote($quote);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function quoteGotOrder(Quote $quote): void
    {
        if ($this->enabled()) {
            app(ReceivableService::class)->linkOrder($quote);
        }
    }

    /**
     * The quote's charge in the Caixa ("Cobrança 000012", with its page), for who can see the Caixa.
     *
     * @return array{label: string, url: string}|null
     */
    public function receivableFor(Quote $quote): ?array
    {
        if (! $this->enabled() || ! ReceivableResource::canViewAny()) {
            return null;
        }

        $receivable = Receivable::query()->where('quote_id', $quote->getKey())->first();

        return $receivable === null ? null : ['label' => $receivable->label(), 'url' => ReceivableResource::getUrl('view', ['record' => $receivable])];
    }

    /**
     * The quote's payment for the customer's link.
     *
     * @return array{rows: array<int, array<string, mixed>>, pix: ?array<string, string>}|null
     */
    public function forQuote(Quote $quote): ?array
    {
        $receivable = $this->enabled() ? Receivable::query()->with('installments')->where('quote_id', $quote->getKey())->first() : null;

        if ($receivable !== null) {
            return $this->present($receivable);
        }

        $plan = $quote->paymentPlan();

        if ($plan === []) {
            return null;
        }

        $rows = array_map(fn (array $line): array => [
            'label' => $line['label'],
            'due' => $line['due_on']->translatedFormat(__('app.date_format')),
            'amount' => FieldFormat::money($line['amount_cents']),
            'status' => null,
            'color' => null,
        ], $plan);

        // Before the answer: the Pix of the first payment (down payment or the single one), so it can be paid now.
        $pix = $quote->status === QuoteStatus::Sent ? $this->pix($plan[0]['amount_cents'], 'ORC'.$quote->number, $plan[0]['label']) : null;

        return ['rows' => $rows, 'pix' => $pix];
    }

    /**
     * The charge of a work order (its own, or the one of the quote it came from).
     *
     * @return array{rows: array<int, array<string, mixed>>, pix: ?array<string, string>}|null
     */
    public function forOrder(WorkOrder $order): ?array
    {
        if ($this->enabled()) {
            $receivable = Receivable::query()->with('installments')
                ->where(fn ($query) => $query->where('work_order_id', $order->getKey())->when($order->quote_id, fn ($query) => $query->orWhere('quote_id', $order->quote_id)))
                ->latest('id')->first();

            if ($receivable !== null) {
                return $this->present($receivable);
            }
        }

        $quote = $order->quote_id ? Quote::query()->find($order->quote_id) : null;

        return $quote !== null ? $this->forQuote($quote) : null;
    }

    /**
     * Everything the customer still has to pay ("your page"), the oldest first.
     *
     * @return array{rows: array<int, array<string, mixed>>, pix: ?array<string, string>}|null
     */
    public function forCustomer(Customer $customer): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $open = Installment::query()->open()->with('receivable.installments')
            ->whereHas('receivable', fn ($query) => $query->where('customer_id', $customer->getKey()))
            ->orderBy('due_on')->orderBy('id')->get();

        if ($open->isEmpty()) {
            return null;
        }

        return ['rows' => $this->rows($open, true), 'pix' => $this->pixFor($open->first())];
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, pix: ?array<string, string>}
     */
    protected function present(Receivable $receivable): array
    {
        $receivable->installments->each->setRelation('receivable', $receivable);

        return ['rows' => $this->rows($receivable->installments, false), 'pix' => ($next = $receivable->nextOpen()) ? $this->pixFor($next) : null];
    }

    /**
     * @param  Collection<int, Installment>  $installments
     * @return array<int, array<string, mixed>>
     */
    protected function rows(Collection $installments, bool $withDescription): array
    {
        $today = Installment::today();

        return $installments->map(function (Installment $installment) use ($today, $withDescription): array {
            $status = $installment->status($today);

            return [
                'label' => ($withDescription ? $installment->receivable->description.' · ' : '').$installment->label(),
                'due' => $installment->due_on->translatedFormat(__('app.date_format')),
                'amount' => FieldFormat::money($installment->paid_on !== null ? (int) $installment->paid_cents : $installment->amount_cents),
                'status' => $status->getLabel(),
                'color' => match ($status->getColor()) {
                    'success' => '#15803d', 'danger' => '#b91c1c', 'warning' => '#b45309', default => '#6b7280',
                },
            ];
        })->values()->all();
    }

    /**
     * @return array<string, string>|null
     */
    protected function pixFor(Installment $installment): ?array
    {
        $payload = app(CaixaMessages::class)->pix($installment);

        return $payload === null ? null : $this->pixView($payload, $installment->amount_cents, $installment->label());
    }

    /**
     * @return array<string, string>|null
     */
    protected function pix(int $cents, string $reference, string $label): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $payload = CaixaSetting::current()->pixPayload($cents, $reference);

        return $payload === null ? null : $this->pixView($payload, $cents, $label);
    }

    /**
     * @return array<string, string>
     */
    protected function pixView(string $payload, int $cents, string $label): array
    {
        return [
            'payload' => $payload,
            'qr' => QrCode::svg($payload, 180),
            'title' => __('payments.pix.amount', ['amount' => FieldFormat::money($cents), 'label' => $label]),
        ];
    }
}
