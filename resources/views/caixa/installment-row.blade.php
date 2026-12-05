{{--
    One installment as a card (works on the phone): who, what, when and how much, the situation and big buttons:
    "Recebi" (one tap), WhatsApp, Pix and "Outro valor ou dia". Paid: when, how much and "Desfazer".
    Expects: $installment (with receivable.customer and receivable.installments), $showCustomer, $canWrite.
--}}
@php
    use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
    use App\Modules\Caixa\Services\CaixaMessages;
    use App\Support\Money;
    $receivable = $installment->receivable;
    $status = $installment->status();
    $late = $installment->daysLate();
    $whatsapp = $canWrite && $status->isOpen() ? app(CaixaMessages::class)->whatsapp($installment) : null;
@endphp
<div style="border:1px solid rgba(127,127,127,.25);border-radius:12px;padding:12px 14px;display:flex;flex-direction:column;gap:10px" data-installment="{{ $installment->getKey() }}">
    <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start">
        <div style="min-width:0">
            @if ($showCustomer)
                <a href="{{ ReceivableResource::getUrl('view', ['record' => $receivable]) }}" style="font-weight:700;display:block">{{ $receivable->customer?->displayName() }}</a>
                <div style="font-size:.85rem;opacity:.75;overflow:hidden;text-overflow:ellipsis">{{ $receivable->description }}</div>
            @endif
            <div style="font-size:.9rem">
                {{ $installment->label() }} ·
                @if ($installment->paid_on)
                    {{ __('caixa.installments.paid_on', ['date' => $installment->paid_on->translatedFormat(__('app.date_format')), 'method' => $installment->paid_method?->getLabel() ?? '—']) }}
                @else
                    {{ __('caixa.installments.due_on', ['date' => $installment->due_on->translatedFormat(__('app.date_format'))]) }}
                @endif
            </div>
            @if ($installment->reminded_at && $status->isOpen())
                <div style="font-size:.8rem;opacity:.65">{{ __('caixa.installments.reminded', ['date' => $installment->reminded_at->setTimezone(\App\Modules\Caixa\Models\CaixaSetting::timezone())->translatedFormat(__('app.date_format'))]) }}</div>
            @endif
        </div>
        <div style="text-align:right;white-space:nowrap">
            <div style="font-size:1.15rem;font-weight:700">{{ Money::format($installment->paid_on ? $installment->paid_cents : $installment->amount_cents) }}</div>
            <x-filament::badge :color="$status->getColor()">{{ $late > 0 ? trans_choice('caixa.installments.late', $late, ['days' => $late]) : $status->getLabel() }}</x-filament::badge>
        </div>
    </div>

    @if ($canWrite && $status->isOpen())
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
            <x-filament::button wire:click="payNow({{ $installment->getKey() }})" color="success" icon="heroicon-o-check" size="lg">{{ __('caixa.installments.pay_now') }}</x-filament::button>
            @if ($whatsapp)
                <x-filament::button tag="a" :href="$whatsapp" target="_blank" rel="noopener" wire:click="reminded({{ $installment->getKey() }})" color="gray" icon="heroicon-o-chat-bubble-left-right" size="lg">{{ __('caixa.installments.whatsapp') }}</x-filament::button>
            @endif
            {{ ($this->pixAction)(['installment' => $installment->getKey()]) }}
            {{ ($this->payOtherAction)(['installment' => $installment->getKey()]) }}
        </div>
    @elseif ($canWrite && $installment->paid_on)
        <div>
            <x-filament::link tag="button" wire:click="undoPayment({{ $installment->getKey() }})" wire:confirm="{{ __('caixa.installments.undo_confirm') }}" color="gray" size="sm">{{ __('caixa.installments.undo') }}</x-filament::link>
        </div>
    @endif
</div>
