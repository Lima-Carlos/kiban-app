<?php

namespace App\Modules\Caixa\Filament\Receivables\Pages;

use App\Filament\Support\NewRecordTitle;
use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
use App\Modules\Caixa\Services\CaixaException;
use App\Modules\Caixa\Services\ReceivableService;
use App\Modules\Field\Models\Customer;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** A new charge; every rule (total, down payment, installments) lives in ReceivableService. */
class CreateReceivable extends CreateRecord
{
    use NewRecordTitle;

    protected static string $resource = ReceivableResource::class;

    protected static bool $canCreateAnother = false;

    /** "Nova cobrança" from a customer comes with the customer chosen (?cliente=). */
    protected function afterFill(): void
    {
        $customer = Customer::query()->active()->find(request()->integer('cliente'));

        if ($customer !== null) {
            $this->form->fill(['customer_id' => $customer->getKey(), 'installments' => 1, 'down_payment_kind' => 'money', 'installment_interval' => 'monthly', 'payment_method' => 'pix']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(ReceivableService::class)->create(ReceivableResource::serviceData($data), auth()->user());
        } catch (CaixaException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return ReceivableResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
