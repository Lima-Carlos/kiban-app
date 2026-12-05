{{-- "Request a quote" (QuoteRequestController): the company's public page, with its own name, logo and color. --}}
<x-layout :title="__('field.quote_request.title')" :brand="$company" :logo="$logo" :color="$color" :details="$details ?? []">
    @if ($sent)
        <h1>{{ __('field.quote_request.thanks') }}</h1>
        <p>{{ __('field.quote_request.thanks_help', ['company' => $company]) }}</p>
    @else
        <h1>{{ __('field.quote_request.title') }}</h1>
        <p>{{ __('field.quote_request.help', ['company' => $company]) }}</p>

        @if ($errors->any())
            <p style="color:#b42318">{{ $errors->first() }}</p>
        @endif

        <form method="POST" action="{{ route('field.quote-request.store') }}" style="text-align:left">
            @csrf
            {{-- Robots fill this hidden field; people never see it. --}}
            <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">

            <label for="name">{{ __('field.quote_request.name') }}</label>
            <div class="address"><input id="name" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="120" required></div>

            <label for="phone">{{ __('field.quote_request.phone') }}</label>
            <div class="address"><input id="phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" maxlength="30" inputmode="tel" required></div>

            <label for="address">{{ __('field.quote_request.address') }} <span style="font-weight:normal;color:#6b7280">{{ __('field.quote_request.optional') }}</span></label>
            <div class="address"><input id="address" name="address" value="{{ old('address') }}" autocomplete="street-address" maxlength="300"></div>

            <label for="need">{{ __('field.quote_request.need') }}</label>
            <textarea id="need" name="need" rows="5" maxlength="2000" required placeholder="{{ __('field.quote_request.need_placeholder') }}"
                      style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:10px;font-size:15px;font-family:inherit">{{ old('need') }}</textarea>

            <button type="submit">{{ __('field.quote_request.send') }}</button>
        </form>
    @endif
</x-layout>
