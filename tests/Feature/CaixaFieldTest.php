<?php

namespace Tests\Feature;

use App\Access\AccessManager;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Caixa\Models\CaixaSetting;
use App\Modules\Caixa\Models\Installment;
use App\Modules\Caixa\Models\Receivable;
use App\Modules\Caixa\Services\ReceivableService;
use App\Modules\Field\Enums\FieldRole;
use App\Modules\Field\Enums\OrderStatus;
use App\Modules\Field\Enums\QuoteStatus;
use App\Modules\Field\Filament\FieldFields;
use App\Modules\Field\Filament\Quotes\Pages\CreateQuote;
use App\Modules\Field\Filament\Quotes\Pages\EditQuote;
use App\Modules\Field\Filament\Quotes\Pages\ViewQuote;
use App\Modules\Field\Models\Customer;
use App\Modules\Field\Models\FieldSetting;
use App\Modules\Field\Models\OrderEvent;
use App\Modules\Field\Models\Quote;
use App\Modules\Field\Models\ServiceType;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Field\Services\CustomerPortal;
use App\Modules\Field\Services\FieldTemplates;
use App\Modules\Field\Services\OrderReport;
use App\Modules\Field\Services\QuoteService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Campo quotes with payment terms and the finger signature, and the Campo + Caixa connection: a quote approved by the
 * customer becomes a charge with its installments; the customer's links (quote, work order report, "your page") show
 * the installments and the Pix; the customer can sign a done order on the link. Without the Caixa, the Campo works
 * as always (the terms are still shown, no charge, no Pix).
 */
class CaixaFieldTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $company;

    protected User $owner;

    protected Customer $customer;

    protected ServiceType $service;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        // Saturday 05/12/2026, 10:00 in São Paulo.
        $this->travelTo(CarbonImmutable::parse('2026-12-05 13:00:00', 'UTC'));
    }

    /**
     * @param  array<string, array<mixed>>  $modules
     */
    protected function company(array $modules): void
    {
        $this->company = $this->tenant('eletricaexemplo', $modules);
        $this->owner = $this->signIn($this->company);
        FieldSetting::current()->update(['business' => 'general', 'configured_at' => now()]);
        app(FieldTemplates::class)->apply('general');
        $this->service = ServiceType::query()->active()->orderBy('sort')->firstOrFail();
        $this->customer = Customer::create(['kind' => Customer::PERSON, 'name' => 'Maria Exemplo', 'phone' => '5531999990000']);
        $this->customer->sites()->create(['street' => 'Rua Inventada', 'number' => '10', 'city' => 'Belo Horizonte', 'is_main' => true]);
    }

    /**
     * A sent quote of R$ 1.000,00: 30% down payment and 2 installments, by Pix.
     *
     * @param  array<string, mixed>  $terms
     */
    protected function sentQuote(array $terms = ['payment_method' => 'pix', 'down_payment_percent' => 30, 'installments' => 2]): Quote
    {
        $quote = app(QuoteService::class)->create(['customer_id' => $this->customer->getKey()] + $terms, [
            ['service_type_id' => $this->service->getKey(), 'description' => 'Instalação do chuveiro', 'quantity' => 1, 'unit' => 'un', 'unit_price_cents' => 60000],
            ['description' => 'Disjuntor 40A', 'quantity' => 2, 'unit' => 'un', 'unit_price_cents' => 20000],
        ], $this->owner);

        return app(QuoteService::class)->send($quote);
    }

    protected function approve(Quote $quote): void
    {
        $this->post(app(QuoteService::class)->link($quote), ['answer' => 'approve', 'name' => 'Maria Exemplo', 'agree' => '1', 'signature' => EpiTest::SIGNATURE], ['User-Agent' => 'Celular da Maria'])
            ->assertRedirect(app(QuoteService::class)->link($quote));
    }

    public function test_a_quote_on_the_phone_with_typed_items_and_payment_terms(): void
    {
        $this->company(['campo' => []]);

        Livewire::test(CreateQuote::class)
            ->fillForm([
                'customer_id' => $this->customer->getKey(),
                // Typed directly (no catalog): name and price.
                'items' => [['description' => 'Troca do quadro de luz', 'quantity' => '1', 'unit' => 'un', 'unit_price_cents' => '850.00']],
                'payment_method' => 'pix',
                'down_payment' => '30',
                'down_payment_kind' => 'percent',
                'installments' => 2,
            ])
            ->assertSee('Total: R$')
            ->call('create')
            ->assertHasNoFormErrors();

        $quote = Quote::query()->sole();
        $this->assertSame([85000, '30.00', 25500, 2, 'pix'], [$quote->total_cents, $quote->down_payment_percent, $quote->down_payment_cents, $quote->installments, $quote->payment_method->value]);
        $this->assertSame([25500, 29750, 29750], array_column($quote->paymentPlan(), 'amount_cents'));
        $this->assertSame(['2026-12-05', '2027-01-05', '2027-02-05'], array_map(fn (array $line): string => $line['due_on']->toDateString(), $quote->paymentPlan()));

        // A new total keeps the same percent.
        Livewire::test(EditQuote::class, ['record' => $quote->getKey()])
            ->assertFormSet(['down_payment' => 30.0, 'down_payment_kind' => 'percent', 'installments' => 2])
            ->fillForm(['items' => [['description' => 'Troca do quadro de luz', 'quantity' => '1', 'unit' => 'un', 'unit_price_cents' => '1000.00']]])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([100000, 30000], [$quote->fresh()->total_cents, $quote->fresh()->down_payment_cents]);

        // A new customer with only the name and the phone, right there.
        $id = FieldFields::quickCustomer(['name' => 'José Novo', 'phone' => '(31) 98888-1111']);
        $this->assertSame(['José Novo', '5531988881111', Customer::PERSON], [Customer::find($id)->name, Customer::find($id)->phone, Customer::find($id)->kind]);

        $this->get(ViewQuote::getUrl(['record' => $quote]))->assertOk()->assertSee(__('field.quotes.payment.title'))->assertSee($quote->fresh()->paymentSummary());
    }

    public function test_without_the_caixa_the_quote_shows_the_terms_and_no_charge_is_made(): void
    {
        $this->company(['campo' => []]);
        $quote = $this->sentQuote();
        $link = app(QuoteService::class)->link($quote);

        $this->get($link)->assertOk()
            ->assertSee('data-payment="1"', false)
            ->assertSee(__('payments.down'))
            ->assertSee(__('payments.installment', ['number' => 2, 'count' => 2]))
            ->assertDontSee('data-pix="1"', false)
            ->assertDontSee(__('field.quote_page.signature_hint'));

        // One button by default (05/12/2026); the drawn signature only when the company turns it on.
        FieldSetting::current()->forceFill(['quote_signature' => true])->save();
        $this->get($link)->assertSee(__('field.quote_page.signature_hint'));
        $this->post($link, ['answer' => 'approve', 'name' => 'Maria'])->assertSessionHasErrors(['signature']);
        $this->approve($quote);
        $this->assertSame(QuoteStatus::Approved, $quote->fresh()->status);
        $this->assertTrue(Storage::disk('local')->exists($quote->fresh()->signature_path));
        $this->assertSame(0, Receivable::query()->count());

        FieldSetting::current()->update(['quote_signature' => false]);
        $other = $this->sentQuote();
        $this->get(app(QuoteService::class)->link($other))->assertDontSee(__('field.quote_page.signature_hint'));
        $this->post(app(QuoteService::class)->link($other), ['answer' => 'approve', 'name' => 'Maria', 'agree' => '1'])->assertRedirect();
        $this->assertNull($other->fresh()->signature_path);
    }

    public function test_the_approved_quote_becomes_a_charge_with_its_installments_and_pix(): void
    {
        $this->company(['campo' => [], 'caixa' => []]);
        CaixaSetting::current()->update(['pix_key_type' => 'email', 'pix_key' => 'pix@eletrica.com', 'pix_name' => 'Eletrica Exemplo', 'pix_city' => 'Belo Horizonte', 'configured_at' => now()]);
        $quote = $this->sentQuote();
        $link = app(QuoteService::class)->link($quote);

        // Before the answer: the plan and the Pix of the down payment (R$ 300,00).
        $this->get($link)->assertOk()->assertSee('data-pix="1"', false)->assertSee('5406300.00')->assertSee(__('payments.pix.copy'));

        $this->approve($quote);
        $quote->refresh();

        // One charge, with the quote's terms, pointing to the work order the quote became.
        $charge = Receivable::query()->with('installments')->sole();
        $order = WorkOrder::query()->sole();
        $this->assertSame([$quote->getKey(), $order->getKey(), $this->customer->getKey(), 100000, 'pix'], [$charge->quote_id, $charge->work_order_id, $charge->customer_id, $charge->total_cents, $charge->payment_method->value]);
        $this->assertSame([[0, 30000, '2026-12-05'], [1, 35000, '2027-01-05'], [2, 35000, '2027-02-05']],
            $charge->installments->map(fn (Installment $i): array => [$i->number, $i->amount_cents, $i->due_on->toDateString()])->all());
        $this->assertStringContainsString($quote->label(), $charge->description);

        // Approving again never makes a second charge.
        app(ReceivableService::class)->fromQuote($quote);
        $this->assertSame(1, Receivable::query()->count());

        // The quote's page links to the charge; the customer's link shows the installments and the Pix of the next one.
        $this->get(ViewQuote::getUrl(['record' => $quote]))->assertOk()->assertSee($charge->label());
        app(ReceivableService::class)->markPaid($charge->installments[0], $this->owner);
        $this->get($link)->assertOk()
            ->assertSee(__('caixa.enums.status.paid'))
            ->assertSee('5406350.00');

        // The customer's page: what is still to pay.
        $this->get(app(CustomerPortal::class)->url($this->customer))->assertOk()
            ->assertSee(__('field.portal.to_pay'))
            ->assertSee(__('payments.installment', ['number' => 1, 'count' => 2]));
    }

    public function test_the_work_order_link_shows_the_charge_and_the_customer_signs_it(): void
    {
        $this->company(['campo' => [], 'caixa' => []]);
        CaixaSetting::current()->update(['pix_key_type' => 'email', 'pix_key' => 'pix@eletrica.com', 'configured_at' => now()]);
        $quote = $this->sentQuote();
        $this->approve($quote);
        $order = WorkOrder::query()->sole();

        // The technician finished without the customer's signature (not required for this service).
        $technician = User::factory()->memberOf($this->company, 'member')->create(['name' => 'Lucas Técnico']);
        app(AccessManager::class)->set($technician, 'campo', FieldRole::Technician->value);
        $order->forceFill(['technician_id' => $technician->getKey(), 'scheduled_at' => now()->subHours(2), 'checked_in_at' => now()->subHour(), 'finished_at' => now(), 'status' => OrderStatus::Done, 'signature_required' => false])->save();
        $order->refresh();

        $reports = app(OrderReport::class);
        $this->get($reports->url($order))->assertOk()
            ->assertSee(__('field.report.sign_title'))
            ->assertSee(__('payments.down'))
            ->assertSee('data-pix="1"', false);

        // The customer signs on the link: name, finger, and the history keeps where it came from.
        $sign = $reports->data($order)['signUrl'];
        $this->post($sign, ['name' => '', 'signature' => ''])->assertSessionHasErrors(['name', 'signature']);
        $this->post($sign, ['name' => 'Maria Exemplo', 'signature' => EpiTest::SIGNATURE])->assertRedirect();
        $order->refresh();
        $this->assertSame('Maria Exemplo', $order->signed_by);
        $this->assertTrue(Storage::disk('local')->exists($order->signature_path));
        $this->assertTrue(OrderEvent::query()->where('order_id', $order->getKey())->where('type', 'signed_on_link')->exists());
        $this->get($reports->url($order))->assertOk()->assertDontSee(__('field.report.sign_title'))->assertSee(__('field.report.signature'));

        // Signed once: never again.
        $this->post($sign, ['name' => 'Outra Pessoa', 'signature' => EpiTest::SIGNATURE])->assertSessionHasErrors(['signature']);
        $this->assertSame('Maria Exemplo', $order->fresh()->signed_by);

        // The PDF shows the payment too.
        $this->assertNotEmpty($reports->pdf($order->fresh()));
    }
}
