<?php

namespace App\Modules\Caixa\Filament\Expenses;

use App\Filament\Support\ModuleResource;
use App\Modules\Caixa\CaixaModule;
use App\Modules\Caixa\Enums\ExpenseCategory;
use App\Modules\Caixa\Filament\CaixaFields;
use App\Modules\Caixa\Models\CaixaSetting;
use App\Modules\Caixa\Models\Expense;
use App\Modules\Caixa\Services\CaixaException;
use App\Modules\Caixa\Services\ExpenseBook;
use App\Modules\Field\FieldModule;
use App\Modules\Field\Filament\FieldFields;
use App\Modules\Field\Models\WorkOrder;
use App\Support\Money;
use App\Support\Payments\PaymentMethod;
use App\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * "Gastos": what the company spent (material, employee, purchases, fuel, tools, other), with the photo of the receipt
 * taken right there on the phone and, if wanted, the customer or the work order it was for. Not the "Despesas" module
 * (reimbursement of employees).
 */
class ExpenseResource extends ModuleResource
{
    protected static string $moduleKey = CaixaModule::KEY;

    protected static ?string $model = Expense::class;

    protected static ?string $langGroup = 'caixa.expenses';

    protected static ?string $slug = 'caixa/gastos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpCircle;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('caixa.expenses.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('caixa.expenses.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('caixa.expenses.page_title');
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return __('caixa.expenses.page_title');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer', 'workOrder']);
    }

    public static function form(Schema $schema): Schema
    {
        $hasField = fn (): bool => (bool) app(TenantContext::class)->current()?->license()->hasModule(FieldModule::KEY);

        return $schema
            ->columns(['default' => 1, 'sm' => 2])
            ->components([
                ToggleButtons::make('category')
                    ->label(__('caixa.fields.category'))
                    ->options(ExpenseCategory::options())
                    ->inline()
                    ->required()
                    ->columnSpanFull(),
                CaixaFields::money('amount_cents')
                    ->label(__('caixa.fields.amount'))
                    ->minValue(0.01)
                    ->required(),
                DatePicker::make('spent_on')
                    ->label(__('caixa.fields.spent_on'))
                    ->default(fn (): string => CarbonImmutable::now(CaixaSetting::timezone())->toDateString())
                    ->maxDate(fn (): string => CarbonImmutable::now(CaixaSetting::timezone())->toDateString())
                    ->required(),
                TextInput::make('description')
                    ->label(__('caixa.fields.description'))
                    ->placeholder(__('caixa.helpers.expense_description'))
                    ->maxLength(255),
                Select::make('paid_with')
                    ->label(__('caixa.fields.paid_with'))
                    ->options(PaymentMethod::options()),
                FileUpload::make('receipt_path')
                    ->label(__('caixa.fields.receipt'))
                    ->helperText(__('caixa.helpers.receipt'))
                    ->disk('local')
                    ->visibility('private')
                    ->directory(fn (): string => ExpenseBook::directory())
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/heic'])
                    ->automaticallyResizeImagesMode('contain')
                    ->automaticallyResizeImagesToWidth('1600')
                    ->automaticallyResizeImagesToHeight('1600')
                    ->maxSize(8192)
                    ->columnSpanFull(),
                Section::make(__('caixa.expenses.link'))
                    ->collapsible()
                    ->collapsed()
                    ->compact()
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->components([
                        FieldFields::customer('customer_id', fn (): bool => false)->live(),
                        Select::make('work_order_id')
                            ->label(__('caixa.fields.work_order'))
                            ->options(fn (Get $get): array => WorkOrder::query()->when(filled($get('customer_id')), fn (Builder $query) => $query->where('customer_id', $get('customer_id')))
                                ->latest('id')->limit(30)->get()->mapWithKeys(fn (WorkOrder $order): array => [$order->getKey() => $order->label()])->all())
                            ->searchable()
                            ->visible($hasField),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $timezone = fn (): string => CaixaSetting::timezone();

        return $table
            ->defaultSort('spent_on', 'desc')
            ->columns([
                TextColumn::make('description')
                    ->label(__('caixa.fields.description'))
                    ->weight('bold')
                    ->description(fn (Expense $record): string => collect([$record->category->getLabel(), $record->customer?->displayName(), $record->workOrder?->label()])->filter()->implode(' · '))
                    ->searchable()
                    ->wrap(),
                TextColumn::make('amount_cents')
                    ->label(__('caixa.fields.amount'))
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->description(fn (Expense $record): ?string => $record->paid_with?->getLabel()),
                TextColumn::make('spent_on')
                    ->label(__('caixa.fields.spent_on'))
                    ->date(__('app.date_format'))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('category')->label(__('caixa.fields.category'))->options(ExpenseCategory::options()),
                Filter::make('month')
                    ->label(__('caixa.expenses.this_month'))
                    ->query(fn (Builder $query): Builder => $query->where('spent_on', '>=', CarbonImmutable::now($timezone())->startOfMonth()->toDateString())),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('receipt')
                        ->label(__('caixa.expenses.see_receipt'))
                        ->icon(Heroicon::OutlinedPaperClip)
                        ->visible(fn (Expense $record): bool => filled($record->receipt_path))
                        ->url(fn (Expense $record): string => Storage::disk('local')->temporaryUrl($record->receipt_path, now()->addMinutes(10)))
                        ->openUrlInNewTab(),
                    EditAction::make()
                        ->using(fn (Expense $record, array $data, EditAction $action): Expense => static::save($record, $data) ?? $action->halt()),
                    DeleteAction::make()
                        ->using(function (Expense $record): bool {
                            app(ExpenseBook::class)->delete($record);

                            return true;
                        }),
                ]),
            ])
            ->emptyStateHeading(__('caixa.expenses.empty'))
            ->emptyStateDescription(__('caixa.expenses.empty_help'));
    }

    /**
     * Every rule lives in ExpenseBook: a refusal keeps the window open with the reason.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(?Expense $expense, array $data): ?Expense
    {
        try {
            return app(ExpenseBook::class)->save($expense, $data, auth()->user());
        } catch (CaixaException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return null;
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageExpenses::route('/')];
    }
}
