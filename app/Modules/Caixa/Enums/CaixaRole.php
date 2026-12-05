<?php

namespace App\Modules\Caixa\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Role of a person in the Caixa. Owners and administrators of the company are always managers.
 */
enum CaixaRole: string implements HasLabel
{
    /** Everything: charges, payments, expenses, the month's report and the Pix key. */
    case Manager = 'manager';

    /** Writes down charges, payments received and expenses (no report, no settings). */
    case Staff = 'staff';

    /** Only looks (charges, expenses and the report). */
    case Viewer = 'viewer';

    /** No access (default). */
    case None = 'none';

    public function getLabel(): string
    {
        return __('caixa.enums.role.'.$this->value);
    }

    /**
     * @return array<int, self>
     */
    public static function assignable(): array
    {
        return [self::Staff, self::Manager, self::Viewer];
    }

    /** Writes down charges, payments and expenses. */
    public function writes(): bool
    {
        return in_array($this, [self::Manager, self::Staff], true);
    }

    /** Sees the report (the company's result). */
    public function seesReport(): bool
    {
        return in_array($this, [self::Manager, self::Viewer], true);
    }
}
