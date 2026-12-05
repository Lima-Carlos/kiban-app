{{-- The Pix of an installment in a window: the QR (the customer reads it at the place) and the code to copy and send. --}}
@php use App\Modules\Caixa\Filament\CaixaSettingsPage; use App\Support\Money; @endphp
<div style="text-align:center" data-pix-modal>
    @if ($payload)
        <p style="margin-bottom:8px">{{ $installment->receivable->customer?->displayName() }} · {{ $installment->label() }} · <strong>{{ Money::format($installment->amount_cents) }}</strong></p>
        <div style="display:inline-block;background:#fff;padding:8px;border-radius:8px">{!! $qr !!}</div>
        <div x-data="{ copied: false }" style="margin-top:10px">
            <textarea readonly rows="3" x-ref="code" style="width:100%;font-family:monospace;font-size:12px;border:1px solid rgba(127,127,127,.4);border-radius:8px;padding:8px;background:transparent">{{ $payload }}</textarea>
            <x-filament::button type="button" icon="heroicon-o-clipboard-document" x-on:click="navigator.clipboard.writeText($refs.code.value).then(() => copied = true)" style="margin-top:8px">{{ __('payments.pix.copy') }}</x-filament::button>
            <p x-show="copied" style="color:#15803d;font-size:.85rem;margin-top:6px">{{ __('caixa.installments.pix_copied') }}</p>
        </div>
    @else
        <p>{{ __('caixa.installments.no_pix') }}</p>
        @if (CaixaSettingsPage::canAccess())
            <x-filament::button tag="a" :href="CaixaSettingsPage::getUrl()" color="gray" style="margin-top:8px">{{ __('caixa.settings.title') }}</x-filament::button>
        @endif
    @endif
</div>
