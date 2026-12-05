{{-- A charge's page: the summary and its installments as cards (phone first). --}}
@php
    use App\Support\Country;
    use App\Support\Money;
    $box = 'border-radius:12px;padding:10px;background:rgba(127,127,127,.07);text-align:center';
@endphp
<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex;flex-direction:column;gap:6px">
            <div style="font-weight:700">{{ $receivable->description }}</div>
            <div style="font-size:.9rem;opacity:.8">
                {{ $receivable->customer?->displayName() }}@if ($receivable->customer?->phone) · {{ Country::formatPhone($receivable->customer->phone) }}@endif
                @if ($receivable->payment_method) · {{ $receivable->payment_method->getLabel() }}@endif
            </div>
            @if ($quoteUrl || $orderUrl)
                <div style="display:flex;gap:12px;flex-wrap:wrap">
                    @if ($quoteUrl)<x-filament::link :href="$quoteUrl" icon="heroicon-o-document-currency-dollar">{{ $receivable->quote?->label() }}</x-filament::link>@endif
                    @if ($orderUrl)<x-filament::link :href="$orderUrl" icon="heroicon-o-clipboard-document-list">{{ $receivable->workOrder?->label() }}</x-filament::link>@endif
                </div>
            @endif
            @if ($receivable->notes)
                <div style="font-size:.9rem;white-space:pre-line;opacity:.8">{{ $receivable->notes }}</div>
            @endif
            @if ($receivable->isCancelled())
                <x-filament::badge color="gray">{{ __('caixa.receivables.cancelled_on', ['date' => $receivable->cancelled_at->setTimezone(\App\Modules\Caixa\Models\CaixaSetting::timezone())->translatedFormat(__('app.date_format')), 'reason' => $receivable->cancel_reason]) }}</x-filament::badge>
            @endif
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(96px,1fr));gap:8px;margin-top:12px" data-caixa="totals">
            <div style="{{ $box }}"><div style="font-size:.75rem;opacity:.7">{{ __('caixa.fields.total') }}</div><strong>{{ Money::format($receivable->total_cents) }}</strong></div>
            <div style="{{ $box }}"><div style="font-size:.75rem;opacity:.7">{{ __('caixa.receivables.received') }}</div><strong style="color:#15803d">{{ Money::format($receivable->paidCents()) }}</strong></div>
            <div style="{{ $box }}"><div style="font-size:.75rem;opacity:.7">{{ __('caixa.receivables.open') }}</div><strong>{{ Money::format($receivable->openCents()) }}</strong></div>
        </div>
    </x-filament::section>

    <div style="display:flex;flex-direction:column;gap:10px">
        @foreach ($receivable->installments as $installment)
            @include('caixa.installment-row', ['installment' => $installment, 'showCustomer' => false, 'canWrite' => $canWrite && ! $receivable->isCancelled()])
        @endforeach
    </div>
</x-filament-panels::page>
