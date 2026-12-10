{{--
    "Free trial: N days left · See plans" (TrialBanner): only while every system is in trial and only for the
    owner/administrators. One line, also on phones; stronger colour in the last days.

    White label company (10/12/2026): a small tag in the right corner, "Free trial until <date>", with no link
    (plans and prices are agreed with the Kiban team, never shown by the system).
--}}
@php
    $tenant = app(\App\Tenancy\TenantContext::class)->current();
    $trial = $tenant ? app(\App\Licensing\TrialBanner::class)->for($tenant, auth()->user()) : null;
    $whiteLabel = app(\App\Support\CompanyBrand::class)->whiteLabel();
@endphp

@if ($trial && $whiteLabel)
    <div data-trial-banner style="display:flex;justify-content:flex-end;margin:4px 0 8px">
        <span title="{{ $trial['days'] === 0 ? __('app.trial.today') : trans_choice('app.trial.days', $trial['days'], ['count' => $trial['days']]) }}"
              style="display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;font-size:12px;line-height:1.4;white-space:nowrap;{{ $trial['urgent'] ? 'background:rgba(234,88,12,.14);color:#c2410c;font-weight:600' : 'background:rgba(120,120,120,.12)' }}">
            <x-filament::icon :icon="$trial['urgent'] ? 'heroicon-m-clock' : 'heroicon-m-gift'" style="width:14px;height:14px;flex:none" />
            {{ __('app.trial.until', ['date' => $trial['ends_at']->setTimezone($tenant->license()->tenant('timezone') ?: config('kiban.timezone'))->translatedFormat(__('app.date_format'))]) }}
        </span>
    </div>
    <style>.dark [data-trial-banner] span { color: {{ $trial['urgent'] ? '#fb923c' : 'inherit' }} !important; }</style>
@elseif ($trial)
    <div data-trial-banner
         style="margin:8px 0 12px;padding:7px 12px;border-radius:10px;display:flex;align-items:center;gap:10px;font-size:13px;line-height:1.3;white-space:nowrap;{{ $trial['urgent'] ? 'background:rgba(234,88,12,.14);color:#c2410c;font-weight:600' : 'background:rgba(4,66,153,.08)' }}">
        <x-filament::icon :icon="$trial['urgent'] ? 'heroicon-m-clock' : 'heroicon-m-gift'" style="width:16px;height:16px;flex:none" />
        <span style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis">
            {{ $trial['days'] === 0 ? __('app.trial.today') : trans_choice('app.trial.days', $trial['days'], ['count' => $trial['days']]) }}
        </span>
        <a href="{{ $trial['url'] }}" target="_blank" rel="noopener"
           style="flex:none;font-weight:600;text-decoration:underline;color:{{ $trial['urgent'] ? 'inherit' : 'var(--primary-600)' }}">{{ __('app.trial.plans') }}</a>
    </div>
    <style>.dark [data-trial-banner] a { color: {{ $trial['urgent'] ? 'inherit' : 'var(--primary-400)' }} !important; } .dark [data-trial-banner] { color: {{ $trial['urgent'] ? '#fb923c' : 'inherit' }} !important; }</style>
@endif
