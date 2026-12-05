<?php

namespace App\Modules\Caixa\Filament\Concerns;

use App\Modules\Caixa\Models\Installment;
use App\Modules\Caixa\Services\CaixaAccess;
use App\Modules\Caixa\Services\CaixaException;
use App\Modules\Caixa\Services\CaixaMessages;
use App\Modules\Caixa\Services\ReceivableService;
use App\Support\Money;
use App\Support\Payments\PaymentMethod;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;

/**
 * The buttons of an installment, the same on the Caixa's home and on a charge's page (resources/views/caixa/
 * installment-row.blade.php): "Recebi" in one tap (today, full amount; with "Desfazer" in the message), "Outro valor
 * ou dia", the Pix (code and QR) and "Cobrar pelo WhatsApp" (a wa.me link; it only writes down that it was opened).
 */
trait HandlesInstallments
{
    /** "Recebi": paid today with the full amount and the method the customer chose. */
    public function payNow(int $installment): void
    {
        $record = $this->writableInstallment($installment);

        if ($record === null) {
            return;
        }

        try {
            app(ReceivableService::class)->markPaid($record, auth()->user());
        } catch (CaixaException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()
            ->title(__('caixa.installments.paid', ['amount' => Money::format($record->paid_cents)]))
            ->actions([Action::make('undo')->label(__('caixa.installments.undo'))->button()->color('gray')->dispatch('caixa-undo', ['installment' => $record->getKey()])])
            ->send();
    }

    /** "Desfazer": a payment written down by mistake is open again. */
    #[On('caixa-undo')]
    public function undoPayment(int $installment): void
    {
        $record = $this->writableInstallment($installment);

        if ($record === null || $record->paid_on === null) {
            return;
        }

        app(ReceivableService::class)->reopen($record);
        Notification::make()->success()->title(__('caixa.installments.reopened'))->send();
    }

    /** The WhatsApp reminder was opened (the link itself opens in a new tab). */
    public function reminded(int $installment): void
    {
        $record = $this->writableInstallment($installment);

        if ($record !== null) {
            app(ReceivableService::class)->reminded($record);
        }
    }

    public function payOtherAction(): Action
    {
        return Action::make('payOther')
            ->label(__('caixa.installments.pay_other'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->link()
            ->modalHeading(__('caixa.installments.pay_other_title'))
            ->fillForm(function (array $arguments): array {
                $record = Installment::query()->with('receivable')->find($arguments['installment'] ?? null);

                return [
                    'paid_on' => Installment::today()->toDateString(),
                    'amount' => $record ? number_format($record->amount_cents / 100, 2, '.', '') : null,
                    'method' => $record?->receivable?->payment_method?->value ?? PaymentMethod::Pix->value,
                ];
            })
            ->schema([
                DatePicker::make('paid_on')->label(__('caixa.fields.paid_on'))->maxDate(fn (): string => Installment::today()->toDateString())->required(),
                TextInput::make('amount')->label(__('caixa.fields.amount_received'))->numeric()->minValue(0.01)->step(0.01)->prefix(fn (): string => Money::symbol())->required(),
                Select::make('method')->label(__('caixa.fields.method'))->options(PaymentMethod::options())->required(),
            ])
            ->action(function (array $data, array $arguments): void {
                $record = $this->writableInstallment((int) ($arguments['installment'] ?? 0));

                if ($record === null) {
                    return;
                }

                try {
                    app(ReceivableService::class)->markPaid($record, auth()->user(), $data['paid_on'], (int) round((float) $data['amount'] * 100), $data['method']);
                } catch (CaixaException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title(__('caixa.installments.paid', ['amount' => Money::format($record->paid_cents)]))->send();
            });
    }

    public function pixAction(): Action
    {
        return Action::make('pix')
            ->label(__('caixa.installments.pix'))
            ->icon(Heroicon::OutlinedQrCode)
            ->color('gray')
            ->link()
            ->modalHeading(__('payments.pix.title'))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('caixa.installments.close'))
            ->modalContent(function (array $arguments) {
                $record = Installment::query()->with('receivable.customer', 'receivable.installments')->find($arguments['installment'] ?? null);
                $messages = app(CaixaMessages::class);

                return view('caixa.pix-modal', [
                    'installment' => $record,
                    'payload' => $record ? $messages->pix($record) : null,
                    'qr' => $record ? $messages->pixQr($record) : null,
                ]);
            });
    }

    /** The installment, only for who writes down payments (and only of this company: BelongsToTenant). */
    protected function writableInstallment(int $id): ?Installment
    {
        if (! app(CaixaAccess::class)->writes()) {
            Notification::make()->danger()->title(__('caixa.denied.writer'))->send();

            return null;
        }

        return Installment::query()->with('receivable')->find($id);
    }
}
