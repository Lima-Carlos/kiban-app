<?php

namespace App\Modules\Field\Filament;

use App\Modules\Field\Filament\Customers\CustomerResource;
use App\Modules\Field\Filament\Orders\OrderResource;
use App\Modules\Field\Models\Customer;
use App\Modules\Field\Models\FieldSetting;
use App\Modules\Field\Services\CustomerRules;
use App\Support\Money;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/**
 * Form fields shared by the Kiban Campo screens (and by the Caixa, which uses the same customers).
 */
class FieldFields
{
    /** A price typed in the company's currency (e.g. 150,00) and kept in cents. Empty = no price. */
    public static function price(string $field = 'price_cents'): TextInput
    {
        return TextInput::make($field)
            ->numeric()
            ->minValue(0)
            ->maxValue(9_999_999)
            ->step(0.01)
            ->prefix(fn (): string => Money::symbol(FieldSetting::current()->currency))
            ->formatStateUsing(fn ($state): ?string => $state === null || $state === '' ? null : number_format(((int) $state) / 100, 2, '.', ''))
            ->dehydrateStateUsing(fn ($state): ?int => blank($state) ? null : (int) round((float) $state * 100));
    }

    /**
     * The customer, searched by name, document or phone, with "+" to register a new one right there with only the
     * name and the phone (on the phone, at the customer's door). The rest of the record can be filled in later.
     */
    public static function customer(string $field = 'customer_id', ?\Closure $canCreate = null): Select
    {
        $canCreate ??= fn (): bool => auth()->user()?->can('create', Customer::class) ?? false;

        return Select::make($field)
            ->label(__('field.fields.customer'))
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => OrderResource::searchCustomers($search))
            ->getOptionLabelUsing(fn ($value): ?string => Customer::query()->find($value)?->displayName())
            ->createOptionForm([
                TextInput::make('name')->label(__('field.fields.name'))->required()->maxLength(255),
                TextInput::make('phone')->label(__('field.fields.phone'))->tel()->telRegex(CustomerResource::PHONE_PATTERN)->maxLength(30),
            ])
            ->createOptionUsing(fn (array $data): int => static::quickCustomer($data))
            ->createOptionAction(fn ($action) => $action->modalHeading(__('field.customers.quick_new'))
                ->visible($canCreate));
    }

    /**
     * A customer (person) with only the name and the phone, by the shared rules (phone with the country code).
     *
     * @param  array{name: string, phone?: ?string}  $data
     */
    public static function quickCustomer(array $data): int
    {
        $customer = new Customer;
        $customer->forceFill(app(CustomerRules::class)->prepare(['name' => $data['name'], 'phone' => $data['phone'] ?? null, 'kind' => Customer::PERSON]))->save();

        return $customer->getKey();
    }
}
