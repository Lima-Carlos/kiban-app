<?php

namespace App\Http\Controllers\Field;

use App\Connections\Bridges\FieldCaixa;
use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Modules\Field\Enums\QuoteStatus;
use App\Modules\Field\FieldModule;
use App\Modules\Field\Models\FieldSetting;
use App\Modules\Field\Models\Quote;
use App\Modules\Field\Services\FieldException;
use App\Modules\Field\Services\QuoteService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The customer's page of a quote (no login): the link is long and random, on the company's address. The customer
 * reads the lines, the total and how to pay (down payment, installments, the Pix when the company has the Caixa) and
 * approves (typing their name and, when the company asks, drawing the signature with the finger) or declines (with
 * the reason, optional). A draft is never shown; an answered or expired quote only shows its situation.
 */
class QuoteLinkController extends Controller
{
    public function show(string $token, QuoteService $quotes): View
    {
        $quote = $this->quote($token);
        $quotes->viewed($quote);

        return view('field.quote-public', $this->data($quote));
    }

    public function answer(Request $request, string $token, QuoteService $quotes): RedirectResponse|View
    {
        $quote = $this->quote($token);
        $origin = ['ip' => $request->ip(), 'device' => (string) $request->userAgent()];

        try {
            if ($request->input('answer') === 'approve') {
                // An expired or answered quote says so (QuoteService) instead of asking for the signature.
                $signature = FieldSetting::current()->quote_signature && $quote->status === QuoteStatus::Sent && ! $quote->isExpired();
                // 05/12/2026 (owner): approving is one button ("I approve this quote of R$ X"); the name is optional
                // (the customer's own by default) and the time, IP and device are kept as the proof. The drawn
                // signature is only asked when the company turns it on in the Campo settings.
                $request->validate([
                    'name' => ['nullable', 'string', 'max:120'],
                    'signature' => [$signature ? 'required' : 'nullable', 'string', 'starts_with:data:image/png;base64,', 'max:7000000'],
                ], ['signature.required' => __('field.quote_page.signature_required')], [
                    'name' => __('field.quote_page.your_name'),
                    'signature' => __('field.quote_page.signature'),
                ]);
                $name = filled($request->input('name')) ? trim((string) $request->input('name')) : $quote->customer->displayName();
                $quotes->approve($quote, $name, $origin, $request->filled('signature') ? (string) $request->input('signature') : null);
            } else {
                $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
                $quotes->decline($quote, $request->input('name'), $request->input('reason'), $origin);
            }
        } catch (FieldException $exception) {
            return view('field.quote-public', $this->data($quote->refresh()) + ['error' => $exception->getMessage()]);
        }

        return redirect()->route('field.quote', ['token' => $token]);
    }

    protected function quote(string $token): Quote
    {
        abort_unless(app(TenantContext::class)->get()->license()->hasModule(FieldModule::KEY), 404);

        $quote = Quote::query()->with(['items', 'customer', 'site', 'order'])->where('token', $token)->first();

        abort_if($quote === null || $quote->status === QuoteStatus::Draft, 404);

        return $quote;
    }

    /**
     * @return array<string, mixed>
     */
    protected function data(Quote $quote): array
    {
        // The company's own identity (name, logo, color), never the Kiban one: the customer is theirs.
        $profile = CompanyProfile::current();

        return [
            'quote' => $quote,
            'company' => $profile->name(),
            'logo' => $profile->logoDataUrl(),
            'details' => $profile->headerLines(),
            'color' => $profile->color(),
            'canAnswer' => $quote->status === QuoteStatus::Sent && ! $quote->isExpired(),
            'askSignature' => FieldSetting::current()->quote_signature,
            'payment' => $quote->status === QuoteStatus::Declined ? null : app(FieldCaixa::class)->forQuote($quote),
        ];
    }
}
