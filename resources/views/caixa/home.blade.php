{{-- The Caixa's home (phone first): the two quick buttons, the month, and the installments to charge. --}}
@php
    use App\Modules\Caixa\Filament\CaixaReportsPage;
    use App\Modules\Caixa\Filament\Expenses\ExpenseResource;
    use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
    use App\Support\Money;
    $box = 'border-radius:12px;padding:12px;background:rgba(127,127,127,.07);text-align:center';
@endphp
<x-filament-panels::page>
    @if ($canWrite)
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px" data-caixa="quick">
            <x-filament::button tag="a" :href="ReceivableResource::getUrl('create')" icon="heroicon-o-plus-circle" size="xl" color="success" style="min-height:64px">{{ __('caixa.home.new_receivable') }}</x-filament::button>
            <x-filament::button tag="a" :href="ExpenseResource::getUrl('index', ['action' => 'create'])" icon="heroicon-o-minus-circle" size="xl" color="danger" style="min-height:64px">{{ __('caixa.home.new_expense') }}</x-filament::button>
        </div>
    @endif

    <x-filament::section>
        <x-slot name="heading">{{ __('caixa.home.month', ['month' => $monthName]) }}</x-slot>
        @if ($seesReport)
            <x-slot name="afterHeader">
                <x-filament::link :href="CaixaReportsPage::getUrl()" icon="heroicon-o-chart-bar">{{ __('caixa.report.title') }}</x-filament::link>
            </x-slot>
        @endif
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px" data-caixa="month">
            <div style="{{ $box }}"><div style="font-size:.8rem;opacity:.7">{{ __('caixa.report.received') }}</div><div style="font-size:1.3rem;font-weight:700;color:#15803d">{{ Money::format($month['received']) }}</div></div>
            <div style="{{ $box }}"><div style="font-size:.8rem;opacity:.7">{{ __('caixa.report.spent') }}</div><div style="font-size:1.3rem;font-weight:700;color:#b91c1c">{{ Money::format($month['spent']) }}</div></div>
            @if ($seesReport)
                <div style="{{ $box }}"><div style="font-size:.8rem;opacity:.7">{{ __('caixa.report.result') }}</div><div style="font-size:1.3rem;font-weight:700">{{ Money::format($month['result']) }}</div></div>
            @endif
            <div style="{{ $box }}"><div style="font-size:.8rem;opacity:.7">{{ __('caixa.report.open') }}</div><div style="font-size:1.3rem;font-weight:700">{{ Money::format($month['open']) }}</div></div>
        </div>
    </x-filament::section>

    @foreach (['overdue' => [$overdue, 'danger'], 'today' => [$today, 'warning'], 'soon' => [$soon, 'info']] as $key => [$list, $color])
        <div data-caixa="{{ $key }}">
        <x-filament::section>
            <x-slot name="heading">{{ __('caixa.home.'.$key) }} <x-filament::badge :color="$color" style="display:inline-flex;margin-left:6px">{{ $list->count() }} · {{ Money::format((int) $list->sum('amount_cents')) }}</x-filament::badge></x-slot>
            @if ($list->isEmpty())
                <p style="opacity:.7">{{ __('caixa.home.'.$key.'_empty') }}</p>
            @else
                <div style="display:flex;flex-direction:column;gap:10px">
                    @foreach ($list as $installment)
                        @include('caixa.installment-row', ['installment' => $installment, 'showCustomer' => true, 'canWrite' => $canWrite])
                    @endforeach
                </div>
            @endif
        </x-filament::section>
        </div>
    @endforeach

    <div style="display:flex;flex-wrap:wrap;gap:10px">
        <x-filament::link :href="ReceivableResource::getUrl('index')" icon="heroicon-o-document-text">{{ __('caixa.receivables.page_title') }}</x-filament::link>
        <x-filament::link :href="ExpenseResource::getUrl('index')" icon="heroicon-o-receipt-percent">{{ __('caixa.expenses.page_title') }}</x-filament::link>
    </div>
</x-filament-panels::page>
