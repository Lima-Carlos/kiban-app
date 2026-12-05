<?php

namespace Tests\Feature;

use App\Modules\Field\Models\Customer;
use App\Modules\Field\Models\ServiceType;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Field\Services\FieldTemplates;
use App\Modules\Field\Services\QuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 05/12/2026: a quote with items typed by hand (no type of service) still becomes a work order when approved; and
 * the electrician business brings its ready types and materials.
 */
class FieldQuoteToOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_approved_quote_with_typed_items_always_becomes_an_order(): void
    {
        $company = $this->tenant('braz', ['campo' => []]);
        $this->signIn($company);
        $customer = new Customer;
        $customer->forceFill(['name' => 'Cliente Exemplo', 'kind' => Customer::PERSON, 'phone' => '+5535988880000'])->save();

        $quotes = app(QuoteService::class);
        $quote = $quotes->create(['customer_id' => $customer->id, 'title' => 'Troca de chuveiro'], [
            ['description' => 'Chuveiro novo', 'quantity' => 1, 'unit' => 'un', 'unit_price_cents' => 25000],
        ], null);
        $quotes->send($quote);
        $this->post($quotes->link($quote->fresh()), ['answer' => 'approve'])->assertRedirect();

        // No type of service in the company yet: a plain "Service" one is created for the order.
        $order = WorkOrder::query()->sole();
        $this->assertSame(__('field.service_types.generic'), $order->serviceType->name);
        $this->assertSame($order->getKey(), $quote->fresh()->order_id);
        $this->assertSame('Troca de chuveiro', $quote->fresh()->title);
    }

    public function test_the_electrician_business_brings_its_types_and_materials(): void
    {
        $company = $this->tenant('braz', ['campo' => []]);
        $this->signIn($company);

        $added = app(FieldTemplates::class)->apply('electrical');

        $this->assertSame(['types' => 5, 'materials' => 8], $added);
        $this->assertTrue(ServiceType::query()->where('name', __('field.templates.electrical.types.panel'))->exists());
        $panel = ServiceType::query()->where('name', __('field.templates.electrical.types.panel'))->sole();
        $this->assertContains('grounding_checked', array_column($panel->checklist, 'key'));
    }
}
