<?php

namespace App\Modules\Caixa\Services;

use App\Models\User;
use App\Modules\Caixa\Enums\ExpenseCategory;
use App\Modules\Caixa\Models\CaixaSetting;
use App\Modules\Caixa\Models\Expense;
use App\Modules\Field\Models\Customer;
use App\Modules\Field\Models\WorkOrder;
use App\Support\Payments\PaymentMethod;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * The company's expenses ("Lançar gasto"): every rule lives here (the screen and, later, other entry points use it).
 * The day cannot be in the future, the amount must be above zero, the category is one of the list and the links to a
 * customer or a work order are kept only when they exist in the company. Deleting removes the receipt too.
 */
class ExpenseBook
{
    /**
     * @param  array<string, mixed>  $data  spent_on, category, description, amount_cents, paid_with, customer_id,
     *                                      work_order_id, receipt_path
     */
    public function save(?Expense $expense, array $data, ?User $by): Expense
    {
        $amount = (int) ($data['amount_cents'] ?? 0);
        $category = ($data['category'] ?? null) instanceof ExpenseCategory ? $data['category'] : ExpenseCategory::tryFrom((string) ($data['category'] ?? ''));

        if ($amount <= 0) {
            throw new CaixaException(__('caixa.errors.amount_required'));
        }

        if ($category === null) {
            throw new CaixaException(__('caixa.errors.category_required'));
        }

        $today = CarbonImmutable::now(CaixaSetting::timezone())->toDateString();
        $day = filled($data['spent_on'] ?? null) ? CarbonImmutable::parse((string) $data['spent_on'])->toDateString() : $today;

        if ($day > $today) {
            throw new CaixaException(__('caixa.errors.spent_in_future'));
        }

        $expense ??= new Expense(['created_by' => $by?->getKey()]);
        $oldReceipt = $expense->receipt_path;

        $expense->fill([
            'spent_on' => $day,
            'category' => $category,
            'description' => filled($data['description'] ?? null) ? mb_substr(trim((string) $data['description']), 0, 255) : $category->getLabel(),
            'amount_cents' => $amount,
            'paid_with' => ($data['paid_with'] ?? null) instanceof PaymentMethod ? $data['paid_with'] : PaymentMethod::tryFrom((string) ($data['paid_with'] ?? '')),
            'customer_id' => filled($data['customer_id'] ?? null) && Customer::query()->whereKey($data['customer_id'])->exists() ? (int) $data['customer_id'] : null,
            'work_order_id' => filled($data['work_order_id'] ?? null) && WorkOrder::query()->whereKey($data['work_order_id'])->exists() ? (int) $data['work_order_id'] : null,
            'receipt_path' => array_key_exists('receipt_path', $data) ? ($data['receipt_path'] ?: null) : $oldReceipt,
        ])->save();

        if ($oldReceipt !== null && $oldReceipt !== $expense->receipt_path) {
            Storage::disk('local')->delete($oldReceipt);
        }

        return $expense;
    }

    public function delete(Expense $expense): void
    {
        if ($expense->receipt_path !== null) {
            Storage::disk('local')->delete($expense->receipt_path);
        }

        $expense->delete();
    }

    /** The company's private folder for the receipts. */
    public static function directory(): string
    {
        return 'tenants/'.app(TenantContext::class)->get()->getKey().'/caixa/receipts';
    }
}
