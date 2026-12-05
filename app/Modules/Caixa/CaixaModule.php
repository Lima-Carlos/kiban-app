<?php

namespace App\Modules\Caixa;

use App\Connections\Bridges\FieldCaixa;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Caixa\Enums\CaixaRole;
use App\Modules\Caixa\Filament\CaixaHomePage;
use App\Modules\Caixa\Filament\CaixaReportsPage;
use App\Modules\Caixa\Filament\CaixaSettingsPage;
use App\Modules\Caixa\Filament\CaixaWidget;
use App\Modules\Caixa\Filament\Expenses\ExpenseResource;
use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
use App\Modules\Caixa\Models\CaixaSetting;
use App\Modules\Caixa\Models\Expense;
use App\Modules\Caixa\Models\Receivable;
use App\Modules\Caixa\Policies\CaixaPolicy;
use App\Modules\Caixa\Policies\ReceivablePolicy;
use App\Modules\Caixa\Services\CaixaAccess;
use App\Modules\Caixa\Services\CaixaReports;
use App\Modules\Field\Models\Quote;
use App\Modules\Module;
use App\Modules\Step;
use Carbon\CarbonImmutable;

/**
 * Kiban Core Caixa ("Cash" in English, "Caja" in Spanish): the money of a small service company run from the phone.
 * What customers owe (a charge with a down payment and installments, "Recebi" in one tap, the Pix "copy and paste" of
 * the company's own key and the polite reminder by WhatsApp), the company's expenses with the photo of the receipt,
 * and the month in numbers (money in, money out, result, overdue, by customer and by category, Excel file).
 * Customers are the company's customers (the same register as the Campo, the Agenda and the Pedidos). With the Campo,
 * a quote approved by the customer becomes a charge by itself (FieldCaixa). Product code in the Core: "caixa".
 * Ready, not sold yet (no price, not in the Core's catalog).
 */
class CaixaModule extends Module
{
    public const KEY = 'caixa';

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return __('caixa.module');
    }

    public function icon(): string
    {
        return 'heroicon-o-banknotes';
    }

    /** Not offered to other companies yet ("With the Caixa, you would also have..."): no price, not in the catalog. */
    public function forSale(): bool
    {
        return false;
    }

    public function steps(): array
    {
        return [
            new Step(
                key: 'pix',
                labelKey: 'caixa.steps.pix',
                descriptionKey: 'caixa.steps.pix_help',
                done: fn (Tenant $tenant): bool => CaixaSetting::query()->whereNotNull('configured_at')->exists(),
                url: fn (): string => CaixaSettingsPage::getUrl(),
            ),
            new Step(
                key: 'receivable',
                labelKey: 'caixa.steps.receivable',
                descriptionKey: 'caixa.steps.receivable_help',
                done: fn (Tenant $tenant): bool => Receivable::query()->exists(),
                url: fn (): string => ReceivableResource::getUrl('create'),
            ),
            new Step(
                key: 'expense',
                labelKey: 'caixa.steps.expense',
                descriptionKey: 'caixa.steps.expense_help',
                done: fn (Tenant $tenant): bool => Expense::query()->exists(),
                url: fn (): string => ExpenseResource::getUrl('index'),
            ),
        ];
    }

    public function resources(): array
    {
        return [ReceivableResource::class, ExpenseResource::class];
    }

    public function pages(): array
    {
        return [CaixaHomePage::class, CaixaReportsPage::class, CaixaSettingsPage::class];
    }

    public function homeWidgets(User $user): array
    {
        return app(CaixaAccess::class)->sees($user) ? [CaixaWidget::class] : [];
    }

    /** "To receive" (the Caixa) and "Add an expense", for who writes in the Caixa. */
    public function quickActions(User $user): array
    {
        if (! app(CaixaAccess::class)->writes($user)) {
            return [];
        }

        return [
            ['label' => __('caixa.quick.receive'), 'icon' => 'heroicon-o-banknotes', 'url' => \App\Modules\Caixa\Filament\CaixaHomePage::getUrl()],
            ['label' => __('caixa.quick.expense'), 'icon' => 'heroicon-o-minus-circle', 'url' => \App\Modules\Caixa\Filament\Expenses\ExpenseResource::getUrl('index', ['action' => 'create'])],
        ];
    }

    public function attention(User $user): array
    {
        return app(CaixaReports::class)->attention($user);
    }

    public function weeklySummary(Tenant $tenant, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return app(CaixaReports::class)->week($from, $to);
    }

    public function showsSetupTo(User $user): bool
    {
        return app(CaixaAccess::class)->isManager($user);
    }

    public function roles(): array
    {
        return collect(CaixaRole::assignable())->mapWithKeys(fn (CaixaRole $role): array => [$role->value => $role->getLabel()])->all();
    }

    /** Caixa + Campo: a quote approved by the customer becomes a charge by itself (and follows its work order). */
    public function boot(): void
    {
        Quote::updated(function (Quote $quote): void {
            $bridge = app(FieldCaixa::class);

            if ($quote->wasChanged('status')) {
                $bridge->quoteAnswered($quote);
            }

            if ($quote->wasChanged('order_id')) {
                $bridge->quoteGotOrder($quote);
            }
        });
    }

    public function policies(): array
    {
        return [
            Receivable::class => ReceivablePolicy::class,
            Expense::class => CaixaPolicy::class,
        ];
    }
}
