@php
    use App\Modules\Caixa\Filament\CaixaHomePage;
    use App\Modules\Caixa\Filament\Expenses\ExpenseResource;
    use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
    use App\Support\Money;
    $lists = $this->lists();
    $colors = ['overdue' => 'danger', 'today' => 'warning', 'soon' => 'info'];
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-banknotes">
        <x-slot name="heading">{{ __('caixa.widget.title') }}</x-slot>
        <x-slot name="afterHeader">
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                @if ($this->canWrite())
                    <x-filament::button tag="a" :href="ReceivableResource::getUrl('create')" size="sm" icon="heroicon-o-plus">{{ __('caixa.home.new_receivable') }}</x-filament::button>
                    <x-filament::button tag="a" :href="ExpenseResource::getUrl('index', ['action' => 'create'])" size="sm" color="gray" icon="heroicon-o-minus">{{ __('caixa.home.new_expense') }}</x-filament::button>
                @endif
            </div>
        </x-slot>

        <a href="{{ CaixaHomePage::getUrl() }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:10px" data-caixa="widget">
            @foreach ($lists as $key => $list)
                <div style="border-radius:10px;padding:10px;background:rgba(127,127,127,.07);text-align:center">
                    <div style="font-size:1.4rem;font-weight:700">{{ $list->count() }}</div>
                    <div style="font-size:.8rem;opacity:.75">{{ Money::format((int) $list->sum('amount_cents')) }}</div>
                    <x-filament::badge :color="$colors[$key]">{{ __('caixa.home.'.$key) }}</x-filament::badge>
                </div>
            @endforeach
        </a>
    </x-filament::section>
</x-filament-widgets::widget>
