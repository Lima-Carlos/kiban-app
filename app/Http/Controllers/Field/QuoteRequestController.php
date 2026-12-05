<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Modules\Field\Filament\Quotes\QuoteResource;
use App\Modules\Field\FieldModule;
use App\Modules\Field\Models\Customer;
use App\Modules\Field\Services\CustomerRules;
use App\Modules\Field\Services\FieldNotices;
use App\Modules\Field\Services\QuoteService;
use App\Notices\Notice;
use App\Notices\Notifier;
use App\Support\Country;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Request a quote" (05/12/2026): a public page of the company (no login), linked from its website or sent by
 * WhatsApp. The visitor leaves name, mobile, address and what they need; the system finds the customer by the
 * mobile (or creates one) and opens a draft quote with the request in the internal notes, and the office gets a
 * notice on the bell. The company prices it and sends the quote link, as usual. Only with the Campo.
 */
class QuoteRequestController extends Controller
{
    public function show(TenantContext $tenants): View
    {
        $this->ensureCampo($tenants);

        return view('field.quote-request', $this->brand() + ['sent' => session('quote_request_sent', false)]);
    }

    public function store(Request $request, TenantContext $tenants, QuoteService $quotes): RedirectResponse
    {
        $this->ensureCampo($tenants);

        // A field people never see: robots fill it.
        if (filled($request->input('website'))) {
            return redirect()->route('field.quote-request')->with('quote_request_sent', true);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
            'address' => ['nullable', 'string', 'max:300'],
            'need' => ['required', 'string', 'max:2000'],
        ], [], [
            'name' => __('field.quote_request.name'),
            'phone' => __('field.quote_request.phone'),
            'address' => __('field.quote_request.address'),
            'need' => __('field.quote_request.need'),
        ]);

        $phone = Country::phone(trim($data['phone']));
        $customer = Customer::query()->where('phone', $phone)->orWhere('phone_2', $phone)->first();

        if ($customer === null) {
            $customer = new Customer;
            $customer->forceFill(app(CustomerRules::class)->prepare(['name' => trim($data['name']), 'phone' => $data['phone'], 'kind' => Customer::PERSON]))->save();
        }

        $quote = $quotes->create([
            'customer_id' => $customer->getKey(),
            'internal_notes' => __('field.quote_request.internal', [
                'name' => trim($data['name']),
                'phone' => trim($data['phone']),
                'address' => filled($data['address'] ?? null) ? trim($data['address']) : '—',
                'need' => trim($data['need']),
            ]),
        ], [], null);

        app(Notifier::class)->send(app(FieldNotices::class)->team(), new Notice(
            tenantId: $tenants->get()->getKey(),
            titleKey: 'field.quote_request.notice',
            titleParams: ['name' => trim($data['name'])],
            bodyKey: 'field.quote_request.notice_body',
            bodyParams: ['need' => mb_substr(trim($data['need']), 0, 120)],
            url: Notice::path(QuoteResource::getUrl('edit', ['record' => $quote])),
            icon: 'heroicon-o-document-plus',
            color: 'warning',
        ));

        return redirect()->route('field.quote-request')->with('quote_request_sent', true);
    }

    /** The company's own identity (name, logo, color), never the Kiban one: the visitor is the company's customer. */
    protected function brand(): array
    {
        $profile = CompanyProfile::current();

        return [
            'company' => $profile->name(),
            'logo' => $profile->logoDataUrl(),
            'details' => $profile->headerLines(),
            'color' => $profile->color(),
            'phone' => $profile->phone,
        ];
    }

    protected function ensureCampo(TenantContext $tenants): void
    {
        abort_unless($tenants->get()->license()->hasModule(FieldModule::KEY) && ! $tenants->get()->license()->isReadOnly(FieldModule::KEY), 404);
    }
}
