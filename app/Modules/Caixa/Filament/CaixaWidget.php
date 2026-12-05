<?php

namespace App\Modules\Caixa\Filament;

use App\Modules\Caixa\Services\CaixaAccess;
use App\Modules\Caixa\Services\CaixaReports;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/**
 * The Caixa on the start page: overdue, due today and in the next days (count and amount) and the buttons
 * "Novo recebimento" and "Lançar gasto".
 */
class CaixaWidget extends Widget
{
    protected string $view = 'caixa.widget';

    protected int|string|array $columnSpan = 'full';

    /**
     * @return array<string, Collection>
     */
    public function lists(): array
    {
        $reports = app(CaixaReports::class);

        return ['overdue' => $reports->overdue(), 'today' => $reports->dueToday(), 'soon' => $reports->dueSoon()];
    }

    public function canWrite(): bool
    {
        return app(CaixaAccess::class)->writes();
    }
}
