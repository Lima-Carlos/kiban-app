<?php

namespace App\Modules\Caixa\Models;

use App\Models\User;
use App\Modules\Caixa\Enums\ExpenseCategory;
use App\Modules\Field\Models\Customer;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\ReportsFirstSteps;
use App\Support\Payments\PaymentMethod;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An expense of the company ("Gastos"): the day, what for (category), the amount, how it was paid and, optionally,
 * the customer or the work order it was for and the photo of the receipt. Not the "Despesas" module (that one is the
 * reimbursement of what employees spend).
 */
class Expense extends Model
{
    use BelongsToTenant, ReportsFirstSteps;

    protected $table = 'cx_expenses';

    protected $fillable = ['spent_on', 'category', 'description', 'amount_cents', 'paid_with', 'customer_id', 'work_order_id', 'receipt_path', 'created_by'];

    protected function casts(): array
    {
        return [
            'spent_on' => 'immutable_date',
            'category' => ExpenseCategory::class,
            'amount_cents' => 'integer',
            'paid_with' => PaymentMethod::class,
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
