<?php

namespace App\Modules\Caixa\Filament\Receivables;

use App\Filament\Support\ModuleResource;
use App\Modules\Caixa\CaixaModule;
use App\Modules\Caixa\Enums\InstallmentStatus;
use App\Modules\Caixa\Filament\CaixaFields;
use App\Modules\Caixa\Models\Installment;
use App\Modules\Caixa\Models\Receivable;
use App\Modules\Caixa\Services\CaixaAccess;
use App\Modules\Caixa\Services\CaixaException;
use App\Modules\Caixa\Services\ReceivableService;
use App\Modules\Field\FieldModule;
use App\Modules\Field\Filament\FieldFields;
use App\Modules\Field\Models\WorkOrder;
use App\Support\Money;
use App\Support\Payments\Installments;
use App\Support\Payments\PaymentMethod;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "A receber": the charges of the customers. A new charge in a few taps on the phone (customer, what for, total and,
 * if wanted, a down payment and installments, shown as typed). The list says what is open, overdue or paid; the
 * charge's page has the installments with "Recebi", WhatsApp and Pix. Charges are never deleted (cancelled instead).
 */
class ReceivableResource extends ModuleResource
{
    protected static string $moduleKey = CaixaModule::KEY;

    protected static ?string $model = Receivable::class;

    protected static ?string $langGroup = 'caixa.receivables';

    protected static ?string $slug = 'caixa/a-receber';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownCircle;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('caixa.receivables.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('caixa.receivables.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('caixa.receivables.page_title');
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return __('caixa.receivables.page_title');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer', 'installments']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 2, 'sm' => 4])
                    ->components([
                        FieldFields::customer('customer_id', fn (): bool => app(CaixaAccess::class)->writes())
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('description')
                            ->label(__('caixa.fields.description'))
                            ->placeholder(__('caixa.helpers.description'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        CaixaFields::money('total_cents')
                            ->label(__('caixa.fields.total'))
                            ->minValue(0.01)
                            ->required()
                            ->live(onBlur: true)
                            ->columnSpan(2),
                        Select::make('payment_method')
                            ->label(__('caixa.fields.method'))
                            ->options(PaymentMethod::options())
                            ->default(PaymentMethod::Pix->value)
                            ->columnSpan(2),
                    ]),
                Section::make(__('caixa.receivables.installments'))
                    ->description(__('caixa.receivables.installments_help'))
                    ->columns(['default' => 2, 'sm' => 4])
                    ->components([
                        Select::make('installments')
                            ->label(__('caixa.fields.installments'))
                            ->options(collect(range(1, 24))->mapWithKeys(fn (int $count): array => [$count => $count === 1 ? __('caixa.receivables.one') : __('payments.times', ['count' => $count])])->all())
                            ->default(1)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->columnSpan(2),
                        DatePicker::make('first_due_on')
                            ->label(__('caixa.fields.first_due_on'))
                            ->helperText(__('caixa.helpers.first_due_on'))
                            ->live()
                            ->columnSpan(2),
                        TextInput::make('down_payment')
                            ->label(__('caixa.fields.down_payment'))
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->live(onBlur: true),
                        Select::make('down_payment_kind')
                            ->label(__('caixa.fields.down_payment_kind'))
                            ->options(fn (): array => ['money' => Money::symbol(), 'percent' => '%'])
                            ->default('money')
                            ->selectablePlaceholder(false)
                            ->live(),
                        Select::make('installment_interval')
                            ->label(__('caixa.fields.interval'))
                            ->options(collect(Installments::INTERVALS)->mapWithKeys(fn (string $interval): array => [$interval => __('payments.intervals.'.$interval)])->all())
                            ->default('monthly')
                            ->selectablePlaceholder(false)
                            ->visible(fn (Get $get): bool => (int) $get('installments') > 1)
                            ->live()
                            ->columnSpan(2),
                        Text::make(fn (Get $get): \Illuminate\Support\HtmlString => new \Illuminate\Support\HtmlString(static::preview($get)))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('caixa.receivables.more'))
                    ->collapsible()
                    ->collapsed()
                    ->components([
                        Select::make('work_order_id')
                            ->label(__('caixa.fields.work_order'))
                            ->options(fn (Get $get): array => filled($get('customer_id')) ? WorkOrder::query()->where('customer_id', $get('customer_id'))->latest('id')->limit(30)->get()
                                ->mapWithKeys(fn (WorkOrder $order): array => [$order->getKey() => $order->label()])->all() : [])
                            ->visible(fn (): bool => (bool) app(TenantContext::class)->current()?->license()->hasModule(FieldModule::KEY)),
                        Textarea::make('notes')->label(__('caixa.fields.notes'))->rows(2),
                    ]),
            ]);
    }

    /**
     * The form's values as ReceivableService takes them (down payment in cents or as a percent).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function serviceData(array $data): array
    {
        $down = (float) ($data['down_payment'] ?? 0);
        $percent = ($data['down_payment_kind'] ?? 'money') === 'percent';
        unset($data['down_payment'], $data['down_payment_kind']);

        return $data + [
            'down_payment_percent' => $percent && $down > 0 ? $down : null,
            'down_payment_cents' => $percent ? 0 : (int) round($down * 100),
        ];
    }

    /** The installments as typed, one per line. */
    public static function preview(Get $get): string
    {
        try {
            $lines = app(ReceivableService::class)->plan(static::serviceData([
                'description' => 'preview',
                'total_cents' => (int) round((float) $get('total_cents') * 100),
                'down_payment' => $get('down_payment'),
                'down_payment_kind' => $get('down_payment_kind'),
                'installments' => (int) ($get('installments') ?: 1),
                'first_due_on' => $get('first_due_on'),
                'installment_interval' => $get('installment_interval'),
            ]));
        } catch (CaixaException $exception) {
            return (float) $get('total_cents') > 0 ? e($exception->getMessage()) : '';
        }

        $count = collect($lines)->where('down', false)->count();

        // One installment per line on the phone (05/12/2026: in one run-on line it was hard to read).
        return collect($lines)->map(fn (array $line): string => e(__('payments.line', [
            'label' => $line['down'] ? __('payments.down') : ($count <= 1 ? __('payments.single') : __('payments.installment_short', ['number' => $line['number'], 'count' => $count])),
            'amount' => Money::format($line['amount_cents']),
            'date' => $line['due_on']->translatedFormat(__('app.date_format')),
        ])))->implode('<br>');
    }

    /** Where the charge stands: paid, cancelled, or its next open installment (overdue, today, open). */
    public static function situation(Receivable $record): InstallmentStatus
    {
        if ($record->isCancelled()) {
            return InstallmentStatus::Cancelled;
        }

        return $record->nextOpen()?->status() ?? InstallmentStatus::Paid;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('number', 'desc')
            ->columns([
                TextColumn::make('customer.name')
                    ->label(__('caixa.fields.customer'))
                    ->formatStateUsing(fn (Receivable $record): string => $record->customer?->displayName() ?? '—')
                    ->description(fn (Receivable $record): string => $record->description)
                    ->weight('bold')
                    ->searchable(['name', 'trade_name'])
                    ->wrap(),
                TextColumn::make('total_cents')
                    ->label(__('caixa.fields.total'))
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->description(fn (Receivable $record): ?string => $record->openCents() > 0 && ! $record->isCancelled() ? __('caixa.receivables.open_left', ['amount' => Money::format($record->openCents())]) : null),
                TextColumn::make('situation')
                    ->label(__('caixa.fields.status'))
                    ->state(fn (Receivable $record): string => static::situation($record)->getLabel())
                    ->color(fn (Receivable $record): string => static::situation($record)->getColor())
                    ->description(fn (Receivable $record): ?string => ($next = $record->nextOpen()) ? __('caixa.installments.next', ['label' => $next->label(), 'date' => $next->due_on->translatedFormat(__('app.date_format'))]) : null)
                    ->badge(),
                TextColumn::make('number')
                    ->label(__('caixa.fields.number'))
                    ->formatStateUsing(fn (Receivable $record): string => $record->label())
                    ->sortable()
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('situation')
                    ->label(__('caixa.fields.status'))
                    ->options([
                        'open' => __('caixa.filters.open'),
                        'overdue' => __('caixa.filters.overdue'),
                        'paid' => __('caixa.filters.paid'),
                        'cancelled' => __('caixa.filters.cancelled'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'open' => $query->whereNull('cancelled_at')->whereHas('installments', fn (Builder $q) => $q->whereNull('paid_on')),
                        'overdue' => $query->whereNull('cancelled_at')->whereHas('installments', fn (Builder $q) => $q->whereNull('paid_on')->where('due_on', '<', Installment::today()->toDateString())),
                        'paid' => $query->whereNull('cancelled_at')->whereDoesntHave('installments', fn (Builder $q) => $q->whereNull('paid_on')),
                        'cancelled' => $query->whereNotNull('cancelled_at'),
                        default => $query,
                    }),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading(__('caixa.receivables.empty'))
            ->emptyStateDescription(__('caixa.receivables.empty_help'));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReceivables::route('/'),
            'create' => Pages\CreateReceivable::route('/novo'),
            'view' => Pages\ViewReceivable::route('/{record}'),
        ];
    }
}
