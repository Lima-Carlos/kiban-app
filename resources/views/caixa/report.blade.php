{{-- The Caixa's month: three numbers, open and overdue, by customer and by category (cards, fine on the phone). --}}
@php
    use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
    use App\Support\Money;
    $box = 'border-radius:12px;padding:12px;background:rgba(127,127,127,.07);text-align:center';
    $row = 'display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid rgba(127,127,127,.15)';
@endphp
<x-filament-panels::page>
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px">
        <x-filament::button wire:click="shift(-1)" color="gray" icon="heroicon-o-chevron-left" size="lg">{{ __('caixa.report.previous') }}</x-filament::button>
        <strong style="font-size:1.1rem;text-transform:capitalize" data-caixa="month-name">{{ $monthName }}</strong>
        <x-filament::button wire:click="shift(1)" color="gray" icon="heroicon-o-chevron-right" icon-position="after" size="lg">{{ __('caixa.report.next') }}</x-filament::button>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px" data-caixa="report">
        <div style="{{ $box }}"><div style="font-size:.8rem;opacity:.7">{{ __('caixa.report.received') }}</div><div style="font-size:1.3rem;font-weight:700;color:#15803d">{{ Money::format($totals['received']) }}</div></div>
        <div style="{{ $box }}"><div style="font-size:.8rem;opacity:.7">{{ __('caixa.report.spent') }}</div><div style="font-size:1.3rem;font-weight:700;color:#b91c1c">{{ Money::format($totals['spent']) }}</div></div>
        <div style="{{ $box }}"><div style="font-size:.8rem;opacity:.7">{{ __('caixa.report.result') }}</div><div style="font-size:1.3rem;font-weight:700;color:{{ $totals['result'] < 0 ? '#b91c1c' : 'inherit' }}">{{ Money::format($totals['result']) }}</div></div>
        <div style="{{ $box }}"><div style="font-size:.8rem;opacity:.7">{{ __('caixa.report.open') }}</div><div style="font-size:1.3rem;font-weight:700">{{ Money::format($totals['open']) }}</div></div>
        <div style="{{ $box }}"><div style="font-size:.8rem;opacity:.7">{{ __('caixa.report.overdue') }}</div><div style="font-size:1.3rem;font-weight:700;color:#b91c1c">{{ Money::format($totals['overdue']) }}</div></div>
    </div>
    <p style="font-size:.85rem;opacity:.7">{{ __('caixa.report.help') }}</p>

    <x-filament::section :heading="__('caixa.report.by_customer')">
        @forelse ($customers as $line)
            <div style="{{ $row }}">
                <span>{{ $line['customer'] }}</span>
                <span style="text-align:right;white-space:nowrap">{{ Money::format($line['received']) }}@if ($line['open'] > 0)<br><small style="opacity:.7">{{ __('caixa.report.still_open', ['amount' => Money::format($line['open'])]) }}</small>@endif</span>
            </div>
        @empty
            <p style="opacity:.7">{{ __('caixa.report.none') }}</p>
        @endforelse
    </x-filament::section>

    <x-filament::section :heading="__('caixa.report.by_category')">
        @forelse ($categories as $line)
            <div style="{{ $row }}"><span>{{ $line['category']->getLabel() }}</span><strong>{{ Money::format($line['spent']) }}</strong></div>
        @empty
            <p style="opacity:.7">{{ __('caixa.report.none') }}</p>
        @endforelse
    </x-filament::section>

    <x-filament::section :heading="__('caixa.home.overdue')">
        @forelse ($overdue as $installment)
            <div style="{{ $row }}">
                <a href="{{ ReceivableResource::getUrl('view', ['record' => $installment->receivable]) }}">{{ $installment->receivable->customer?->displayName() }} · {{ $installment->label() }}</a>
                <span style="text-align:right;white-space:nowrap">{{ Money::format($installment->amount_cents) }}<br><small style="color:#b91c1c">{{ trans_choice('caixa.installments.late', $installment->daysLate(), ['days' => $installment->daysLate()]) }}</small></span>
            </div>
        @empty
            <p style="opacity:.7">{{ __('caixa.home.overdue_empty') }}</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
