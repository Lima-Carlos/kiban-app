<?php

namespace App\Modules\Caixa\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What the company spent money on (a short fixed list: easy to choose on the phone, easy to read in the report).
 */
enum ExpenseCategory: string implements HasLabel
{
    case Material = 'material';

    case Employee = 'employee';

    case Purchases = 'purchases';

    case Fuel = 'fuel';

    case Tools = 'tools';

    case Other = 'other';

    public function getLabel(): string
    {
        return __('caixa.enums.category.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $category): array => [$category->value => $category->getLabel()])->all();
    }
}
