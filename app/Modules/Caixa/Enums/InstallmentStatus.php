<?php

namespace App\Modules\Caixa\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Where an installment stands. Only "paid" is stored (paid_on); "overdue" is open and past the due day in the
 * company's time zone, "cancelled" is open in a cancelled charge.
 */
enum InstallmentStatus: string implements HasColor, HasLabel
{
    case Open = 'open';

    case DueToday = 'today';

    case Overdue = 'overdue';

    case Paid = 'paid';

    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return __('caixa.enums.status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'info',
            self::DueToday => 'warning',
            self::Overdue => 'danger',
            self::Paid => 'success',
            self::Cancelled => 'gray',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Open, self::DueToday, self::Overdue], true);
    }
}
