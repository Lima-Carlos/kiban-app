<?php

namespace App\Modules\Field\Filament\Quotes;

use App\Connections\Bridges\FieldCaixa;
use App\Filament\Support\ModuleResource;
use App\Modules\Field\Enums\QuoteStatus;
use App\Modules\Field\FieldModule;
use App\Modules\Field\Filament\Customers\CustomerResource;
use App\Modules\Field\Filament\FieldFields;
use App\Modules\Field\Filament\Orders\OrderResource;
use App\Modules\Field\Models\Customer;
use App\Modules\Field\Models\FieldSetting;
use App\Modules\Field\Models\Material;
use App\Modules\Field\Models\Quote;
use App\Modules\Field\Models\QuoteItem;
use App\Modules\Field\Models\ServiceType;
use App\Modules\Field\Models\Site;
use App\Modules\Field\Services\FieldFormat;
use App\Support\Money;
use App\Support\Payments\Installments;
use App\Support\Payments\PaymentMethod;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quotes (manager and service desk): services and materials of the catalog (or free lines), quantity and price,
 * discount, validity and the notes the customer reads. Sent by a link (WhatsApp); the customer approves or
 * declines on the phone, and the approved quote becomes a work order by itself.
 */
class QuoteResource extends ModuleResource
{
    protected static string $moduleKey = FieldModule::KEY;

    protected static ?string $model = Quote::class;

    protected static ?string $langGroup = 'field.quotes';

    protected static ?string $slug = 'campo/orcamentos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('field.quotes.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('field.quotes.plural');
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return __('field.quotes.plural_title');
    }

    public static function getTitleCaseModelLabel(): string
    {
        return __('field.quotes.singular_title');
    }

    public static function form(Schema $schema): Schema
    {
        // Made for the phone: the customer (or a new one with name and phone), the items typed directly (name, quantity,
        // price; the catalog is optional), the total always in sight and how the customer pays. What is rarely changed
        // (validity, notes) stays closed under "More options".
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('field.quotes.sections.customer'))
                    ->columns(['default' => 1, 'sm' => 3])
                    ->components([
                        // What the job is, on top of the customer's page ("Instalação de ar-condicionado", 05/12/2026).
                        TextInput::make('title')
                            ->label(__('field.fields.quote_title'))
                            ->placeholder(__('field.helpers.quote_title'))
                            ->maxLength(120)
                            ->columnSpanFull(),
                        FieldFields::customer()
                            ->helperText(__('field.helpers.order_customer'))
                            ->live()
                            ->afterStateUpdated(fn (Set $set, $state) => $set('site_id', Customer::query()->find($state)?->mainSite?->getKey()))
                            ->required()
                            ->disabledOn('edit')
                            ->columnSpanFull(),
                        // Only when the customer has more than one address (the main one is used otherwise).
                        Select::make('site_id')
                            ->label(__('field.fields.site'))
                            ->options(fn (Get $get): array => static::siteOptions($get('customer_id')))
                            ->visible(fn (Get $get): bool => count(static::siteOptions($get('customer_id'))) > 1)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('field.quotes.sections.items'))
                    ->components([
                        // One fixed place for the registered services and materials (08/12/2026, owner): picking one
                        // adds it as a new line (or fills the empty line), instead of a catalog field inside every line.
                        Select::make('add_from_catalog')
                            ->label(__('field.quotes.add_from_catalog'))
                            ->placeholder(__('field.helpers.add_from_catalog'))
                            ->options(fn (): array => static::catalogOptions())
                            ->visible(fn (): bool => ServiceType::query()->active()->exists() || Material::query()->active()->exists())
                            ->searchable()
                            ->dehydrated(false)
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                                $line = static::catalogLine($state);

                                if ($line === null) {
                                    return;
                                }

                                $items = (array) $get('items');
                                $empty = collect($items)->search(fn ($item): bool => is_array($item) && blank($item['description'] ?? null));
                                $items[$empty !== false ? $empty : (string) \Illuminate\Support\Str::uuid()] = $line;

                                $set('items', $items);
                                $set('add_from_catalog', null);
                            }),
                        // Compact on the phone (05/12/2026, owner): the item on one line, then quantity, unit and price
                        // side by side; a clear "+ Add item" button.
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->addActionLabel(__('field.quotes.add_item'))
                            ->addAction(fn (\Filament\Actions\Action $action) => $action->button()->icon(\Filament\Support\Icons\Heroicon::Plus)->color('primary'))
                            ->reorderable(false)
                            ->defaultItems(1)
                            ->minItems(1)
                            ->live()
                            ->components([
                                Hidden::make('service_type_id'),
                                Hidden::make('material_id'),
                                Grid::make(['default' => 2, 'sm' => 12])->components([
                                    TextInput::make('description')
                                        ->label(__('field.fields.item_name'))
                                        ->placeholder(__('field.helpers.item_name'))
                                        ->required()
                                        ->maxLength(255)
                                        ->columnSpan(['default' => 2, 'sm' => 5]),
                                    TextInput::make('quantity')
                                        ->label(__('field.fields.quantity_short'))
                                        ->numeric()
                                        ->minValue(0.01)
                                        ->default(1)
                                        ->required()
                                        ->live(onBlur: true)
                                        ->columnSpan(['default' => 1, 'sm' => 2]),
                                    Select::make('unit')
                                        ->label(__('field.fields.unit'))
                                        // The short code (un, h, m...): the full word did not fit beside the quantity on the phone.
                                        ->options(array_combine(Material::UNITS, Material::UNITS))
                                        ->default('un')
                                        ->selectablePlaceholder(false)
                                        ->native()
                                        ->required()
                                        ->columnSpan(['default' => 1, 'sm' => 2]),
                                    FieldFields::price('unit_price_cents')
                                        ->label(__('field.fields.price_short'))
                                        ->required()
                                        ->live(onBlur: true)
                                        ->columnSpan(['default' => 2, 'sm' => 3]),
                                ]),
                            ]),
                        FieldFields::price('discount_cents')
                            ->label(__('field.fields.discount'))
                            ->live(onBlur: true),
                        Text::make(fn (Get $get): string => static::totalsLine((array) $get('items'), $get('discount_cents')))
                            ->weight(FontWeight::Bold)
                            ->size(TextSize::Large),
                    ]),
                Section::make(__('field.quotes.payment.title'))
                    ->description(__('field.quotes.payment.help'))
                    ->columns(['default' => 2, 'sm' => 4])
                    ->components(static::paymentFields()),
                Section::make(__('field.quotes.sections.more'))
                    ->collapsible()
                    ->collapsed()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->components([
                        DatePicker::make('valid_until')
                            ->label(__('field.fields.valid_until'))
                            ->minDate(fn (): string => CarbonImmutable::now(OrderResource::timezone())->toDateString()),
                        Textarea::make('notes')
                            ->label(__('field.fields.quote_notes'))
                            ->placeholder(__('field.helpers.quote_notes'))
                            ->rows(3)
                            ->columnSpanFull(),
                        Textarea::make('internal_notes')
                            ->label(__('field.fields.internal_notes'))
                            ->helperText(__('field.helpers.internal_notes'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * How the customer pays: method, down payment (money or percent), installments after it, first due day and the
     * interval, with the installments shown as they are typed.
     *
     * @return array<int, mixed>
     */
    public static function paymentFields(): array
    {
        return [
            Select::make('payment_method')
                ->label(__('field.quotes.payment.method'))
                ->options(PaymentMethod::options())
                ->placeholder(__('field.quotes.payment.method_any'))
                ->columnSpan(['default' => 2, 'sm' => 2]),
            Select::make('installments')
                ->label(__('field.quotes.payment.installments'))
                ->options(collect(range(1, 24))->mapWithKeys(fn (int $count): array => [$count => $count === 1 ? __('field.quotes.payment.one') : __('payments.times', ['count' => $count])])->all())
                ->default(1)
                ->selectablePlaceholder(false)
                ->live()
                ->columnSpan(['default' => 2, 'sm' => 2]),
            TextInput::make('down_payment')
                ->label(__('field.quotes.payment.down'))
                ->numeric()
                ->minValue(0)
                ->step(0.01)
                ->live(onBlur: true),
            Select::make('down_payment_kind')
                ->label(__('field.quotes.payment.down_kind'))
                ->options(fn (): array => ['money' => Money::symbol(FieldSetting::current()->currency), 'percent' => '%'])
                ->default('money')
                ->selectablePlaceholder(false)
                ->live(),
            DatePicker::make('first_due_on')
                ->label(__('field.quotes.payment.first_due'))
                ->helperText(__('field.quotes.payment.first_due_help'))
                ->live(),
            Select::make('installment_interval')
                ->label(__('field.quotes.payment.interval'))
                ->options(collect(Installments::INTERVALS)->mapWithKeys(fn (string $interval): array => [$interval => __('payments.intervals.'.$interval)])->all())
                ->default('monthly')
                ->selectablePlaceholder(false)
                ->visible(fn (Get $get): bool => (int) $get('installments') > 1)
                ->live(),
            Text::make(fn (Get $get): string => static::planPreview($get))
                ->columnSpanFull(),
        ];
    }

    /**
     * The form's payment fields as QuoteService takes them (down payment in cents or as a percent).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function paymentData(array $data): array
    {
        $down = (float) ($data['down_payment'] ?? 0);
        $percent = ($data['down_payment_kind'] ?? 'money') === 'percent';

        unset($data['down_payment'], $data['down_payment_kind']);

        return $data + [
            'down_payment_percent' => $percent && $down > 0 ? $down : null,
            'down_payment_cents' => $percent ? 0 : (int) round($down * 100),
        ];
    }

    /**
     * The quote's payment as the form shows it (to change it).
     *
     * @return array<string, mixed>
     */
    public static function paymentFormData(Quote $quote): array
    {
        $percent = $quote->down_payment_percent !== null;

        return [
            'payment_method' => $quote->payment_method?->value,
            'installments' => $quote->installments,
            'down_payment' => $percent ? (float) $quote->down_payment_percent : ($quote->down_payment_cents > 0 ? number_format($quote->down_payment_cents / 100, 2, '.', '') : null),
            'down_payment_kind' => $percent ? 'percent' : 'money',
            'first_due_on' => $quote->first_due_on?->toDateString(),
            'installment_interval' => $quote->installment_interval,
        ];
    }

    /**
     * "Total: R$ 1.250,00" (subtotal and discount when there is one), as typed.
     *
     * @param  array<int|string, mixed>  $items
     */
    public static function totalsLine(array $items, mixed $discount): string
    {
        $subtotal = static::subtotal($items);
        $discount = min($subtotal, (int) round((float) $discount * 100));

        return $discount > 0
            ? __('field.quotes.totals_live', ['subtotal' => FieldFormat::money($subtotal), 'discount' => FieldFormat::money($discount), 'total' => FieldFormat::money($subtotal - $discount)])
            : __('field.quotes.total_live', ['total' => FieldFormat::money($subtotal)]);
    }

    /** The installments as typed, one per line: "Entrada · R$ 300,00 · vence em 05/12/2026". */
    public static function planPreview(Get $get): string
    {
        $subtotal = static::subtotal((array) $get('items'));
        $total = $subtotal - min($subtotal, (int) round((float) $get('discount_cents') * 100));

        if ($total <= 0) {
            return '';
        }

        $data = static::paymentData(['down_payment' => $get('down_payment'), 'down_payment_kind' => $get('down_payment_kind')]);
        $down = $data['down_payment_percent'] !== null ? Installments::percentOf($total, (float) $data['down_payment_percent']) : min($total, $data['down_payment_cents']);
        $timezone = OrderResource::timezone();
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $first = filled($get('first_due_on')) ? CarbonImmutable::parse((string) $get('first_due_on'), $timezone) : null;
        $lines = Installments::split($total, $down, (int) ($get('installments') ?: 1), $today, $first?->gte($today) ? $first : null, (string) ($get('installment_interval') ?: 'monthly'));
        $count = collect($lines)->where('down', false)->count();

        return collect($lines)->map(fn (array $line): string => __('payments.line', [
            'label' => $line['down'] ? __('payments.down') : ($count <= 1 ? __('payments.single') : __('payments.installment_short', ['number' => $line['number'], 'count' => $count])),
            'amount' => FieldFormat::money($line['amount_cents']),
            'date' => $line['due_on']->translatedFormat(__('app.date_format')),
        ]))->implode(' | ');
    }

    /**
     * The customer's addresses, the main one first.
     *
     * @return array<int, string>
     */
    public static function siteOptions(mixed $customerId): array
    {
        if (blank($customerId)) {
            return [];
        }

        return Site::query()->where('customer_id', $customerId)->orderByDesc('is_main')->get()
            ->mapWithKeys(fn (Site $site): array => [$site->getKey() => collect([$site->label, $site->address()])->filter()->implode(' · ') ?: __('field.sites.default_label')])->all();
    }

    /**
     * Services and materials of the catalog, grouped ("s:3", "m:7").
     *
     * @return array<string, array<string, string>>
     */
    public static function catalogOptions(): array
    {
        $price = fn (?int $cents): string => $cents === null ? '' : ' · '.FieldFormat::money($cents);

        return [
            __('field.service_types.plural_title') => ServiceType::query()->active()->orderBy('sort')->get()
                ->mapWithKeys(fn (ServiceType $type): array => ['s:'.$type->getKey() => $type->name.$price($type->price_cents)])->all(),
            __('field.materials.plural_title') => Material::query()->active()->orderBy('name')->get()
                ->mapWithKeys(fn (Material $material): array => ['m:'.$material->getKey() => $material->name.$price($material->price_cents)])->all(),
        ];
    }

    /** Choosing from the catalog fills the line (the person may still change it). */
    /**
     * A quote line from a registered service ("s:1") or material ("m:2"), or null.
     *
     * @return array<string, mixed>|null
     */
    public static function catalogLine(?string $choice): ?array
    {
        [$kind, $id] = array_pad(explode(':', (string) $choice, 2), 2, null);
        $record = match ($kind) {
            's' => ServiceType::query()->find($id),
            'm' => Material::query()->find($id),
            default => null,
        };

        if ($record === null) {
            return null;
        }

        return [
            'service_type_id' => $record instanceof ServiceType ? $record->getKey() : null,
            'material_id' => $record instanceof Material ? $record->getKey() : null,
            'description' => $record->name,
            'quantity' => 1,
            'unit' => $record instanceof Material ? $record->unit : 'un',
            'unit_price_cents' => $record->price_cents === null ? null : number_format($record->price_cents / 100, 2, '.', ''),
        ];
    }

    /**
     * Subtotal of the lines as typed on the form (prices typed in money, not cents).
     *
     * @param  array<int|string, mixed>  $items
     */
    public static function subtotal(array $items): int
    {
        return (int) collect($items)->sum(fn ($item): int => is_array($item)
            ? (int) round((float) ($item['quantity'] ?? 0) * (float) ($item['unit_price_cents'] ?? 0) * 100)
            : 0);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('number', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'order']))
            ->columns([
                TextColumn::make('number')
                    ->label(__('field.fields.number'))
                    ->formatStateUsing(fn (Quote $record): string => $record->label())
                    ->weight('bold')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('number', (int) preg_replace('/\D/', '', $search) ?: 0))
                    ->sortable(),
                TextColumn::make('customer.name')
                    ->label(__('field.fields.customer'))
                    ->formatStateUsing(fn (Quote $record): string => $record->customer->displayName())
                    ->searchable(['name', 'trade_name'])
                    ->wrap(),
                TextColumn::make('total_cents')
                    ->label(__('field.fields.total'))
                    ->formatStateUsing(fn (int $state): string => FieldFormat::money($state))
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(__('field.fields.status'))
                    ->formatStateUsing(fn (Quote $record): string => $record->isExpired() ? __('field.quotes.expired') : $record->status->getLabel())
                    ->color(fn (Quote $record): string => $record->isExpired() ? 'warning' : $record->status->getColor())
                    ->description(fn (Quote $record): ?string => $record->order?->label())
                    ->badge(),
                TextColumn::make('valid_until')
                    ->label(__('field.fields.valid_until'))
                    ->date(__('app.date_format'))
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('field.fields.status'))
                    ->options(QuoteStatus::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->visible(fn (Quote $record): bool => $record->isEditable()),
            ])
            ->emptyStateHeading(__('field.quotes.empty'))
            ->emptyStateDescription(__('field.quotes.empty_help'));
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                Section::make(__('field.quotes.sections.items'))
                    ->columnSpan(['lg' => 2])
                    ->components([
                        RepeatableEntry::make('items')->label(__('field.quotes.sections.items'))
                            ->hiddenLabel()
                            ->columns(['default' => 2, 'sm' => 4])
                            ->components([
                                TextEntry::make('description')->label(__('field.fields.description'))->hiddenLabel()->weight('bold')->columnSpan(2),
                                TextEntry::make('quantity')->hiddenLabel()
                                    ->state(fn (QuoteItem $record): string => FieldFormat::quantity($record->quantity, $record->unit).' × '.FieldFormat::money($record->unit_price_cents)),
                                TextEntry::make('total_cents')->hiddenLabel()->formatStateUsing(fn (int $state): string => FieldFormat::money($state))->alignEnd(),
                            ]),
                        Grid::make(3)->components([
                            TextEntry::make('subtotal')->label(__('field.fields.subtotal'))->state(fn (Quote $record): string => FieldFormat::money($record->subtotalCents())),
                            TextEntry::make('discount_cents')->label(__('field.fields.discount'))->formatStateUsing(fn (int $state): string => FieldFormat::money($state)),
                            TextEntry::make('total_cents')->label(__('field.fields.total'))->formatStateUsing(fn (int $state): string => FieldFormat::money($state))->weight('bold')->size('lg'),
                        ]),
                        TextEntry::make('notes')->label(__('field.fields.quote_notes'))->placeholder('—'),
                        TextEntry::make('internal_notes')->label(__('field.fields.internal_notes'))->placeholder('—'),
                    ]),
                Section::make(__('field.quotes.sections.customer'))
                    ->columnSpan(1)
                    ->components([
                        TextEntry::make('customer.name')
                            ->label(__('field.fields.customer'))
                            ->formatStateUsing(fn (Quote $record): string => $record->customer->displayName())
                            ->url(fn (Quote $record): string => CustomerResource::getUrl('view', ['record' => $record->customer_id]))
                            ->color('primary'),
                        TextEntry::make('site')->label(__('field.fields.site'))->state(fn (Quote $record): ?string => $record->site?->address())->placeholder('—'),
                        TextEntry::make('status')
                            ->label(__('field.fields.status'))
                            ->formatStateUsing(fn (Quote $record): string => $record->isExpired() ? __('field.quotes.expired') : $record->status->getLabel())
                            ->color(fn (Quote $record): string => $record->isExpired() ? 'warning' : $record->status->getColor())
                            ->badge(),
                        TextEntry::make('valid_until')->label(__('field.fields.valid_until'))->date(__('app.date_format')),
                        TextEntry::make('viewed_at')->label(__('field.quotes.viewed'))->dateTime(__('app.datetime_format'), OrderResource::timezone())->placeholder(__('field.quotes.not_viewed'))->visible(fn (Quote $record): bool => $record->status !== QuoteStatus::Draft),
                        TextEntry::make('answered')
                            ->label(__('field.quotes.answer'))
                            ->state(fn (Quote $record): ?string => $record->answered_at ? __('field.quotes.answered_by', [
                                'name' => $record->answered_by ?? '—',
                                'at' => $record->answered_at->setTimezone(OrderResource::timezone())->translatedFormat(__('app.datetime_format')),
                                'ip' => $record->answered_ip ?? '—',
                            ]) : null)
                            ->helperText(fn (Quote $record): ?string => $record->decline_reason)
                            ->visible(fn (Quote $record): bool => $record->answered_at !== null),
                        TextEntry::make('order')
                            ->label(ucfirst(__('field.orders.singular')))
                            ->state(fn (Quote $record): ?string => $record->order?->label())
                            ->url(fn (Quote $record): ?string => $record->order_id ? OrderResource::getUrl('view', ['record' => $record->order_id]) : null)
                            ->color('primary')
                            ->visible(fn (Quote $record): bool => $record->order_id !== null),
                        ImageEntry::make('signature_path')
                            ->label(__('field.quote_page.signature'))
                            ->disk('local')
                            ->visibility('private')
                            ->imageHeight(80)
                            ->visible(fn (Quote $record): bool => $record->signature_path !== null),
                    ]),
                Section::make(__('field.quotes.payment.title'))
                    ->columnSpan(['lg' => 2])
                    ->visible(fn (Quote $record): bool => $record->hasPaymentTerms())
                    ->components([
                        TextEntry::make('payment_summary')
                            ->hiddenLabel()
                            ->weight(FontWeight::Bold)
                            ->state(fn (Quote $record): ?string => $record->paymentSummary()),
                        TextEntry::make('payment_plan')
                            ->hiddenLabel()
                            ->listWithLineBreaks()
                            ->state(fn (Quote $record): array => array_map(fn (array $line): string => __('payments.line', [
                                'label' => $line['label'],
                                'amount' => FieldFormat::money($line['amount_cents']),
                                'date' => $line['due_on']->translatedFormat(__('app.date_format')),
                            ]), $record->paymentPlan())),
                        TextEntry::make('charge')
                            ->label(__('field.quotes.payment.charge'))
                            ->state(fn (Quote $record): ?string => app(FieldCaixa::class)->receivableFor($record)['label'] ?? null)
                            ->url(fn (Quote $record): ?string => app(FieldCaixa::class)->receivableFor($record)['url'] ?? null)
                            ->color('primary')
                            ->visible(fn (Quote $record): bool => app(FieldCaixa::class)->receivableFor($record) !== null),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListQuotes::route('/'),
            'create' => Pages\CreateQuote::route('/novo'),
            'view' => Pages\ViewQuote::route('/{record}'),
            'edit' => Pages\EditQuote::route('/{record}/editar'),
        ];
    }
}
