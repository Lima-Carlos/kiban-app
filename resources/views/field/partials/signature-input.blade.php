{{--
    Signature with the finger on the customer's pages without login (quote link, work order report): the same drawing
    as the Campo's signature-pad, in plain JavaScript (these pages have no Livewire). The drawing goes to the hidden
    field "signature" as a PNG when the finger leaves the screen; "Clear" empties it.
--}}
<div data-signature-input style="margin-top:14px">
    <label style="margin-bottom:6px">{{ __('field.quote_page.signature') }}</label>
    <div style="position:relative">
        <canvas style="display:block;width:100%;height:170px;touch-action:none;background:#fff;border:1.5px dashed #9ca3af;border-radius:12px;cursor:crosshair"></canvas>
        <span data-hint style="position:absolute;left:0;right:0;bottom:12px;text-align:center;color:#9ca3af;font-size:13px;pointer-events:none">{{ __('field.quote_page.signature_hint') }}</span>
    </div>
    <input type="hidden" name="signature" value="">
    <a href="#" data-clear style="display:inline-block;margin-top:6px;font-size:13px;color:#6b7280">{{ __('field.quote_page.signature_clear') }}</a>
    @error('signature')<p style="color:#b91c1c;text-align:left">{{ $message }}</p>@enderror
</div>
<script>
    (function () {
        var box = document.currentScript.previousElementSibling;
        var pad = box.querySelector('canvas');
        var input = box.querySelector('input[name=signature]');
        var hint = box.querySelector('[data-hint]');
        var ctx = null, drawing = false, used = false;

        function setup() {
            var rect = pad.getBoundingClientRect();
            var ratio = window.devicePixelRatio || 1;
            pad.width = Math.max(1, Math.round(rect.width * ratio));
            pad.height = Math.max(1, Math.round(rect.height * ratio));
            ctx = pad.getContext('2d');
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            ctx.lineWidth = 2.6;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#111827';
        }

        function point(event) {
            var rect = pad.getBoundingClientRect();
            return [event.clientX - rect.left, event.clientY - rect.top];
        }

        pad.addEventListener('pointerdown', function (event) {
            event.preventDefault();
            if (! ctx || (! used && pad.width !== Math.round(pad.getBoundingClientRect().width * (window.devicePixelRatio || 1)))) { setup(); }
            drawing = true;
            pad.setPointerCapture(event.pointerId);
            var p = point(event);
            ctx.beginPath();
            ctx.moveTo(p[0], p[1]);
            ctx.lineTo(p[0] + 0.1, p[1] + 0.1);
            ctx.stroke();
        });
        pad.addEventListener('pointermove', function (event) {
            if (! drawing) { return; }
            event.preventDefault();
            var p = point(event);
            ctx.lineTo(p[0], p[1]);
            ctx.stroke();
            used = true;
            hint.style.display = 'none';
        });
        function end() {
            if (! drawing) { return; }
            drawing = false;
            if (used) { input.value = pad.toDataURL('image/png'); }
        }
        pad.addEventListener('pointerup', end);
        pad.addEventListener('pointercancel', end);
        box.querySelector('[data-clear]').addEventListener('click', function (event) {
            event.preventDefault();
            if (ctx) {
                ctx.save();
                ctx.setTransform(1, 0, 0, 1, 0, 0);
                ctx.clearRect(0, 0, pad.width, pad.height);
                ctx.restore();
            }
            used = false;
            input.value = '';
            hint.style.display = '';
        });
        window.addEventListener('load', setup);
    })();
</script>
