<?php

namespace App\Modules\Caixa\Filament\Expenses\Pages;

use App\Filament\Support\ModuleRecordsPage;
use App\Modules\Caixa\Filament\Expenses\ExpenseResource;
use App\Modules\Caixa\Models\Expense;
use Filament\Actions\CreateAction;

/** The expenses; "Lançar gasto" on the Caixa's home opens the new expense window right away (?action=create). */
class ManageExpenses extends ModuleRecordsPage
{
    protected static string $resource = ExpenseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('caixa.expenses.new'))
                ->using(fn (array $data, CreateAction $action): Expense => ExpenseResource::save(null, $data) ?? $action->halt()),
        ];
    }
}
