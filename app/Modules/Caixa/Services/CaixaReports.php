<?php

namespace App\Modules\Caixa\Services;

use App\Models\User;
use App\Modules\Caixa\Enums\ExpenseCategory;
use App\Modules\Caixa\Filament\CaixaHomePage;
use App\Modules\Caixa\Models\Expense;
use App\Modules\Caixa\Models\Installment;
use App\Modules\Field\Models\Customer;
use App\Support\Money;
use App\Support\Spreadsheet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The Caixa's numbers, all calculated from the charges and expenses (nothing stored): the month (money in = what
 * was received, money out = expenses, result), what is still to receive, the overdue installments (most late
 * first), what is due today and in the next days, by customer and by category, and the Excel file of the month.
 */
class CaixaReports
{
    public const SOON_DAYS = 3;

    /**
     * @return array{received: int, spent: int, result: int, open: int, overdue: int, overdue_count: int}
     */
    public function month(CarbonImmutable $month): array
    {
        [$from, $to] = $this->range($month);
        $received = (int) Installment::query()->whereBetween('paid_on', [$from, $to])->sum('paid_cents');
        $spent = (int) Expense::query()->whereBetween('spent_on', [$from, $to])->sum('amount_cents');
        $overdue = $this->overdue();

        return [
            'received' => $received,
            'spent' => $spent,
            'result' => $received - $spent,
            'open' => (int) Installment::query()->open()->sum('amount_cents'),
            'overdue' => (int) $overdue->sum('amount_cents'),
            'overdue_count' => $overdue->count(),
        ];
    }

    /**
     * Open installments past their due day, the most late first.
     *
     * @return Collection<int, Installment>
     */
    public function overdue(): Collection
    {
        return Installment::query()->open()->with('receivable.customer', 'receivable.installments')
            ->where('due_on', '<', Installment::today()->toDateString())
            ->orderBy('due_on')->orderBy('id')->get();
    }

    /**
     * Open installments due today.
     *
     * @return Collection<int, Installment>
     */
    public function dueToday(): Collection
    {
        return Installment::query()->open()->with('receivable.customer', 'receivable.installments')
            ->where('due_on', Installment::today()->toDateString())->orderBy('id')->get();
    }

    /**
     * Open installments due in the next days (tomorrow up to SOON_DAYS).
     *
     * @return Collection<int, Installment>
     */
    public function dueSoon(int $days = self::SOON_DAYS): Collection
    {
        $today = Installment::today();

        return Installment::query()->open()->with('receivable.customer', 'receivable.installments')
            ->whereBetween('due_on', [$today->addDay()->toDateString(), $today->addDays($days)->toDateString()])
            ->orderBy('due_on')->orderBy('id')->get();
    }

    /**
     * Received in the month and still open, per customer (the most received first).
     *
     * @return Collection<int, array{customer: string, received: int, open: int}>
     */
    public function byCustomer(CarbonImmutable $month): Collection
    {
        [$from, $to] = $this->range($month);
        $received = Installment::query()->whereBetween('paid_on', [$from, $to])->with('receivable')->get()
            ->groupBy(fn (Installment $installment): int => $installment->receivable->customer_id)->map->sum('paid_cents');
        $open = Installment::query()->open()->with('receivable')->get()
            ->groupBy(fn (Installment $installment): int => $installment->receivable->customer_id)->map->sum('amount_cents');
        $ids = $received->keys()->merge($open->keys())->unique()->values();
        $names = Customer::query()->whereKey($ids)->get()->mapWithKeys(fn (Customer $customer): array => [$customer->getKey() => $customer->displayName()]);

        return $ids->map(fn (int $id): array => [
            'customer' => (string) ($names[$id] ?? '—'),
            'received' => (int) ($received[$id] ?? 0),
            'open' => (int) ($open[$id] ?? 0),
        ])->sortByDesc(fn (array $row): array => [$row['received'], $row['open']])->values();
    }

    /**
     * Expenses of the month per category (the biggest first).
     *
     * @return Collection<int, array{category: ExpenseCategory, spent: int}>
     */
    public function byCategory(CarbonImmutable $month): Collection
    {
        [$from, $to] = $this->range($month);

        return Expense::query()->whereBetween('spent_on', [$from, $to])->get()
            ->groupBy(fn (Expense $expense): string => $expense->category->value)
            ->map(fn (Collection $expenses, string $category): array => ['category' => ExpenseCategory::from($category), 'spent' => (int) $expenses->sum('amount_cents')])
            ->sortByDesc('spent')->values();
    }

    /**
     * The "Atenção" box: overdue, due today and in the next days (only for who writes down payments or manages).
     *
     * @return array<int, array{text: string, url: ?string, color: string}>
     */
    public function attention(User $user): array
    {
        $access = app(CaixaAccess::class);

        if (! $access->writes($user) && ! $access->isManager($user)) {
            return [];
        }

        $items = [];
        $overdue = $this->overdue();
        $today = $this->dueToday();
        $soon = $this->dueSoon();

        if ($overdue->isNotEmpty()) {
            $items[] = ['text' => trans_choice('caixa.attention.overdue', $overdue->count(), ['count' => $overdue->count(), 'amount' => Money::format((int) $overdue->sum('amount_cents'))]), 'url' => CaixaHomePage::getUrl(), 'color' => 'danger'];
        }

        if ($today->isNotEmpty()) {
            $items[] = ['text' => trans_choice('caixa.attention.today', $today->count(), ['count' => $today->count(), 'amount' => Money::format((int) $today->sum('amount_cents'))]), 'url' => CaixaHomePage::getUrl(), 'color' => 'warning'];
        }

        if ($soon->isNotEmpty()) {
            $items[] = ['text' => trans_choice('caixa.attention.soon', $soon->count(), ['count' => $soon->count(), 'days' => self::SOON_DAYS, 'amount' => Money::format((int) $soon->sum('amount_cents'))]), 'url' => CaixaHomePage::getUrl(), 'color' => 'info'];
        }

        return $items;
    }

    /**
     * The week for the owner's weekly summary.
     *
     * @return array<int, string>
     */
    public function week(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $received = (int) Installment::query()->whereBetween('paid_on', [$from->toDateString(), $to->toDateString()])->sum('paid_cents');
        $spent = (int) Expense::query()->whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])->sum('amount_cents');
        $overdue = $this->overdue();

        if ($received === 0 && $spent === 0 && $overdue->isEmpty()) {
            return [];
        }

        return array_values(array_filter([
            __('caixa.week.received', ['amount' => Money::format($received)]),
            __('caixa.week.spent', ['amount' => Money::format($spent)]),
            $overdue->isNotEmpty() ? __('caixa.week.overdue', ['amount' => Money::format((int) $overdue->sum('amount_cents'))]) : null,
        ]));
    }

    /** The month in an Excel file (summary, received, expenses, to receive). Returns the file's path. */
    public function export(CarbonImmutable $month): string
    {
        [$from, $to] = $this->range($month);
        $totals = $this->month($month);
        $money = fn (int $cents): float => round($cents / 100, 2);
        $date = fn (?CarbonImmutable $day): string => $day?->translatedFormat(__('app.date_format')) ?? '';

        $summary = [
            [__('caixa.report.title'), $month->translatedFormat('F Y')],
            [__('caixa.report.received'), $money($totals['received'])],
            [__('caixa.report.spent'), $money($totals['spent'])],
            ['__bold__', __('caixa.report.result'), $money($totals['result'])],
            [__('caixa.report.open'), $money($totals['open'])],
            [__('caixa.report.overdue'), $money($totals['overdue'])],
        ];

        $received = [[__('caixa.fields.paid_on'), __('caixa.fields.customer'), __('caixa.fields.description'), __('caixa.fields.installment'), __('caixa.fields.method'), __('caixa.fields.amount')]];

        foreach (Installment::query()->with('receivable.customer', 'receivable.installments')->whereBetween('paid_on', [$from, $to])->orderBy('paid_on')->get() as $installment) {
            $received[] = [$date($installment->paid_on), $installment->receivable->customer?->displayName() ?? '', $installment->receivable->description, $installment->label(), $installment->paid_method?->getLabel() ?? '', $money((int) $installment->paid_cents)];
        }

        $spent = [[__('caixa.fields.spent_on'), __('caixa.fields.category'), __('caixa.fields.description'), __('caixa.fields.paid_with'), __('caixa.fields.customer'), __('caixa.fields.amount')]];

        foreach (Expense::query()->with('customer')->whereBetween('spent_on', [$from, $to])->orderBy('spent_on')->get() as $expense) {
            $spent[] = [$date($expense->spent_on), $expense->category->getLabel(), $expense->description, $expense->paid_with?->getLabel() ?? '', $expense->customer?->displayName() ?? '', $money($expense->amount_cents)];
        }

        $open = [[__('caixa.fields.due_on'), __('caixa.fields.customer'), __('caixa.fields.description'), __('caixa.fields.installment'), __('caixa.fields.status'), __('caixa.fields.amount')]];

        foreach (Installment::query()->open()->with('receivable.customer', 'receivable.installments')->orderBy('due_on')->get() as $installment) {
            $open[] = [$date($installment->due_on), $installment->receivable->customer?->displayName() ?? '', $installment->receivable->description, $installment->label(), $installment->status()->getLabel(), $money($installment->amount_cents)];
        }

        return Spreadsheet::write(__('caixa.report.file', ['month' => $month->format('Y-m')]), [
            __('caixa.report.sheets.summary') => $summary,
            __('caixa.report.sheets.received') => $received,
            __('caixa.report.sheets.spent') => $spent,
            __('caixa.report.sheets.open') => $open,
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function range(CarbonImmutable $month): array
    {
        return [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()];
    }
}
