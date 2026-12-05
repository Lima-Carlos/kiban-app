<?php

namespace App\Modules\Caixa\Filament\Receivables\Pages;

use App\Modules\Caixa\Filament\Concerns\HandlesInstallments;
use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
use App\Modules\Caixa\Models\Receivable;
use App\Modules\Caixa\Services\CaixaAccess;
use App\Modules\Caixa\Services\CaixaException;
use App\Modules\Caixa\Services\ReceivableService;
use App\Modules\Field\Filament\Orders\OrderResource;
use App\Modules\Field\Filament\Quotes\QuoteResource;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * A charge: who, what for, total, received and open, and each installment as a card with "Recebi", WhatsApp, Pix and
 * "Outro valor ou dia". "Cancelar cobrança" (with the reason) stops the open installments; the paid ones stay.
 */
class ViewReceivable extends ViewRecord
{
    use HandlesInstallments;

    protected static string $resource = ReceivableResource::class;

    protected string $view = 'caixa.receivable';

    public function getTitle(): string|Htmlable
    {
        /** @var Receivable $receivable */
        $receivable = $this->getRecord();

        return $receivable->customer?->displayName().' · '.$receivable->label();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var Receivable $receivable */
        $receivable = $this->getRecord()->load(['customer', 'installments', 'quote', 'workOrder']);
        $receivable->installments->each->setRelation('receivable', $receivable);

        return [
            'receivable' => $receivable,
            'canWrite' => app(CaixaAccess::class)->writes(),
            'quoteUrl' => $receivable->quote_id && QuoteResource::canViewAny() ? QuoteResource::getUrl('view', ['record' => $receivable->quote_id]) : null,
            'orderUrl' => $receivable->work_order_id && OrderResource::canViewAny() ? OrderResource::getUrl('view', ['record' => $receivable->work_order_id]) : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cancel')
                ->label(__('caixa.receivables.cancel'))
                ->icon(Heroicon::OutlinedXCircle)
                // Quiet on the phone: the first thing on the page must not be a big red button (05/12/2026).
                ->color('gray')
                ->outlined()
                ->visible(fn (): bool => ! $this->getRecord()->isCancelled() && app(CaixaAccess::class)->writes())
                ->modalDescription(__('caixa.receivables.cancel_help'))
                ->schema([TextInput::make('reason')->label(__('caixa.fields.cancel_reason'))->required()->maxLength(255)])
                ->action(function (array $data): void {
                    try {
                        app(ReceivableService::class)->cancel($this->getRecord(), (string) $data['reason']);
                    } catch (CaixaException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title(__('caixa.receivables.cancelled'))->send();
                }),
        ];
    }
}
