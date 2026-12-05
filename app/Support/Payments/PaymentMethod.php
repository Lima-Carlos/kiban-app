<?php

namespace App\Support\Payments;

use Filament\Support\Contracts\HasLabel;

/**
 * How a customer pays (or how the company paid a bill): shared by the Campo quotes and the Caixa.
 */
enum PaymentMethod: string implements HasLabel
{
    case Pix = 'pix';

    case Cash = 'cash';

    case Card = 'card';

    case Transfer = 'transfer';

    case Boleto = 'boleto';

    public function getLabel(): string
    {
        return __('payments.methods.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $method): array => [$method->value => $method->getLabel()])->all();
    }
}
