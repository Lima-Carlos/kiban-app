<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Modules\Field\Enums\QuoteStatus;
use App\Modules\Field\Models\Customer;
use App\Modules\Field\Models\Quote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Request a quote" (05/12/2026): the company's public page becomes a draft quote for the customer found by the
 * mobile (or a new one), with a notice to the office; never the Kiban brand on it.
 */
class FieldQuoteRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_request_becomes_a_draft_quote_for_the_customer_found_by_the_mobile(): void
    {
        $company = $this->tenant('braz', ['campo' => []], ['white_label' => true]);
        $owner = $this->signIn($company);
        CompanyProfile::query()->create(['legal_name' => 'Braz Instalações', 'color' => '#4B4F54']);
        auth()->logout();

        $this->get($company->url('/pedir-orcamento'))->assertOk()
            ->assertSee('Braz Instalações')
            ->assertSee(__('field.quote_request.title'))
            ->assertDontSee('images/brand/favicon.png', false);

        $form = ['name' => 'Ana Exemplo', 'phone' => '(35) 98888-0000', 'address' => 'Rua Inventada, 10', 'need' => 'Trocar o chuveiro'];
        $this->post($company->url('/pedir-orcamento'), $form)->assertRedirect();
        $this->post($company->url('/pedir-orcamento'), [...$form, 'need' => 'Também 2 tomadas'])->assertRedirect();

        // Same mobile, same customer; one draft quote per request, with the request in the internal notes.
        $this->assertSame(1, Customer::query()->count());
        $quotes = Quote::query()->orderBy('id')->get();
        $this->assertCount(2, $quotes);
        $this->assertSame(QuoteStatus::Draft, $quotes[0]->status);
        $this->assertStringContainsString('Trocar o chuveiro', (string) $quotes[0]->internal_notes);
        $this->assertStringContainsString('Rua Inventada, 10', (string) $quotes[0]->internal_notes);

        // The office hears it on the bell.
        $this->assertSame(2, $owner->fresh()->notifications()->count());

        // Robots (hidden field) and companies without the Campo get nothing.
        $this->post($company->url('/pedir-orcamento'), [...$form, 'website' => 'http://spam'])->assertRedirect();
        $this->assertSame(2, Quote::query()->count());

        $other = $this->tenant('padaria', ['demo' => []]);
        $this->get($other->url('/pedir-orcamento'))->assertNotFound();
    }
}
