<?php

namespace App\Modules\Caixa\Filament;

use App\Modules\Caixa\CaixaModule;
use App\Modules\Caixa\Filament\Concerns\HandlesInstallments;
use App\Modules\Caixa\Models\Installment;
use App\Modules\Caixa\Services\CaixaAccess;
use App\Modules\Caixa\Services\CaixaReports;
use App\Modules\Concerns\InModuleMenu;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * The Caixa's home, made for the phone: "Novo recebimento" and "Lançar gasto" one tap away, the month in three numbers
 * (received, spent, result), what is still to receive and, below, the installments to charge: overdue (the most late
 * first), due today and in the next 3 days, each with "Recebi", WhatsApp and Pix.
 */
class CaixaHomePage extends Page
{
    use HandlesInstallments, InModuleMenu;

    protected static string $moduleKey = CaixaModule::KEY;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'caixa';

    protected string $view = 'caixa.home';

    public static function canAccess(): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && $tenant->license()->hasModule(CaixaModule::KEY) && app(CaixaAccess::class)->sees();
    }

    public static function getNavigationLabel(): string
    {
        return __('caixa.home.title');
    }

    public function getTitle(): string
    {
        return __('caixa.home.title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $reports = app(CaixaReports::class);
        $access = app(CaixaAccess::class);

        return [
            'month' => $reports->month(Installment::today()),
            'monthName' => Installment::today()->translatedFormat('F'),
            'overdue' => $reports->overdue(),
            'today' => $reports->dueToday(),
            'soon' => $reports->dueSoon(),
            'canWrite' => $access->writes(),
            'seesReport' => $access->seesReport(),
        ];
    }
}
