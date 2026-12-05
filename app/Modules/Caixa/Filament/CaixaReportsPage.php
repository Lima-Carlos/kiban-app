<?php

namespace App\Modules\Caixa\Filament;

use App\Modules\Caixa\CaixaModule;
use App\Modules\Caixa\Models\Installment;
use App\Modules\Caixa\Services\CaixaAccess;
use App\Modules\Caixa\Services\CaixaReports;
use App\Modules\Concerns\InModuleMenu;
use App\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The month in numbers (manager and viewer): money in (received), money out (expenses), result, what is still open
 * and overdue, by customer and by category, with the previous/next month and "Baixar planilha" (Excel).
 */
class CaixaReportsPage extends Page
{
    use InModuleMenu;

    protected static string $moduleKey = CaixaModule::KEY;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'caixa/relatorio';

    protected string $view = 'caixa.report';

    /** The month shown, "2026-12". */
    #[Url(as: 'mes')]
    public string $month = '';

    public static function canAccess(): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && $tenant->license()->hasModule(CaixaModule::KEY) && app(CaixaAccess::class)->seesReport();
    }

    public static function getNavigationLabel(): string
    {
        return __('caixa.report.title');
    }

    public function getTitle(): string
    {
        return __('caixa.report.title');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        if (! preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->month = Installment::today()->format('Y-m');
        }
    }

    public function shift(int $months): void
    {
        $this->month = $this->monthDate()->addMonthsNoOverflow($months)->format('Y-m');
    }

    public function monthDate(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $this->month)->startOfMonth();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label(__('caixa.report.export'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): BinaryFileResponse => response()->download(app(CaixaReports::class)->export($this->monthDate()))->deleteFileAfterSend()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $reports = app(CaixaReports::class);
        $month = $this->monthDate();

        return [
            'monthName' => $month->translatedFormat('F Y'),
            'totals' => $reports->month($month),
            'customers' => $reports->byCustomer($month),
            'categories' => $reports->byCategory($month),
            'overdue' => $reports->overdue(),
        ];
    }
}
