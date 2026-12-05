{{--
    The payment on the customer's pages (quote link, work order report, "your page"): the installments as rows
    (with paid/open when the Caixa has the charge) and, when the company has its Pix key in the Caixa, the Pix
    "copy and paste" code with the QR. Data from App\Connections\Bridges\FieldCaixa (plain arrays only).
    Expects: $payment (array|null), $color, optional $title and $method.
--}}
@if (! empty($payment))
    <div style="text-align:left;margin:18px 0" data-payment="1">
        <h2 style="font-size:15px;margin:0 0 6px;color:{{ $color }}">{{ $title ?? __('field.quotes.payment.title') }}</h2>
        @if (! empty($method))
            <p style="text-align:left;margin:0 0 6px;font-size:14px">{{ $method }}</p>
        @endif
        <div style="border:1px solid #e5e7eb;border-radius:10px;font-size:14px">
            @foreach ($payment['rows'] as $row)
                <div style="display:flex;justify-content:space-between;gap:10px;padding:9px 12px;border-bottom:1px solid #f0f0f0">
                    <div>
                        <strong>{{ $row['label'] }}</strong>
                        <div style="color:#6b7280">{{ __('field.quotes.payment.due', ['date' => $row['due']]) }}</div>
                    </div>
                    <div style="text-align:right;white-space:nowrap">
                        {{ $row['amount'] }}
                        @if ($row['status'])
                            <div style="color:{{ $row['color'] }};font-weight:bold;font-size:13px">{{ $row['status'] }}</div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        @if (! empty($payment['pix']))
            <div style="margin-top:14px;padding:14px;border:1px solid #e5e7eb;border-radius:10px;text-align:center" data-pix="1">
                <strong style="display:block;margin-bottom:6px">{{ $payment['pix']['title'] }}</strong>
                <div style="display:inline-block;background:#fff;padding:6px">{!! $payment['pix']['qr'] !!}</div>
                <textarea readonly rows="3" id="pix-code" style="width:100%;font-family:monospace;font-size:12px;border:1px solid #d1d5db;border-radius:8px;padding:8px;margin-top:8px;resize:none" onclick="this.select()">{{ $payment['pix']['payload'] }}</textarea>
                <button type="button" class="button" style="margin-top:8px"
                    onclick="(navigator.clipboard ? navigator.clipboard.writeText(document.getElementById('pix-code').value) : Promise.reject()).then(function () { document.getElementById('pix-copied').style.display = 'block'; }).catch(function () { var code = document.getElementById('pix-code'); code.select(); document.execCommand('copy'); document.getElementById('pix-copied').style.display = 'block'; });">{{ __('payments.pix.copy') }}</button>
                <p id="pix-copied" style="display:none;color:#15803d;font-size:13px;margin-top:8px">{{ __('payments.pix.copied') }}</p>
                <p class="muted" style="margin-top:8px;font-size:13px;color:#6b7280">{{ __('payments.pix.help') }}</p>
            </div>
        @endif
    </div>
@endif
