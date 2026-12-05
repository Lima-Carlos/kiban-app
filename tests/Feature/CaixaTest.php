<?php

namespace Tests\Feature;

use App\Access\AccessManager;
use App\Connections\ConnectionCatalog;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Caixa\Enums\ExpenseCategory;
use App\Modules\Caixa\Enums\InstallmentStatus;
use App\Modules\Caixa\Filament\CaixaHomePage;
use App\Modules\Caixa\Filament\CaixaReportsPage;
use App\Modules\Caixa\Filament\CaixaSettingsPage;
use App\Modules\Caixa\Filament\Expenses\ExpenseResource;
use App\Modules\Caixa\Filament\Expenses\Pages\ManageExpenses;
use App\Modules\Caixa\Filament\Receivables\Pages\CreateReceivable;
use App\Modules\Caixa\Filament\Receivables\Pages\ViewReceivable;
use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
use App\Modules\Caixa\Models\CaixaSetting;
use App\Modules\Caixa\Models\Expense;
use App\Modules\Caixa\Models\Installment;
use App\Modules\Caixa\Models\Receivable;
use App\Modules\Caixa\Services\CaixaException;
use App\Modules\Caixa\Services\CaixaMessages;
use App\Modules\Caixa\Services\CaixaReports;
use App\Modules\Caixa\Services\ExpenseBook;
use App\Modules\Caixa\Services\ReceivableService;
use App\Modules\Field\Models\Customer;
use App\Modules\ModuleRegistry;
use App\Support\Money;
use App\Support\PixPayload;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kiban Core Caixa (a small company's money, run from the phone): charges with a down payment and installments that
 * add up to the total, "Recebi" in one tap (and undo), overdue in the company's time zone, the Pix of the company's own
 * key, the WhatsApp reminder (only a link), expenses with the receipt, the month's report and spreadsheet, the roles,
 * the screens and one company never seeing another one's money.
 */
class CaixaTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $company;

    protected User $owner;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        // Saturday 05/12/2026, 10:00 in São Paulo.
        $this->travelTo(CarbonImmutable::parse('2026-12-05 13:00:00', 'UTC'));
        $this->company = $this->tenant('eletricaexemplo', ['caixa' => []]);
        $this->owner = $this->signIn($this->company);
        $this->customer = Customer::create(['kind' => Customer::PERSON, 'name' => 'Maria Exemplo', 'phone' => '5531999990000']);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function charge(int $total = 100000, array $extra = []): Receivable
    {
        return app(ReceivableService::class)->create(['customer_id' => $this->customer->getKey(), 'description' => 'Instalação do chuveiro', 'total_cents' => $total, 'payment_method' => 'pix'] + $extra, $this->owner);
    }

    protected function setPix(): void
    {
        CaixaSetting::current()->update(['pix_key_type' => 'phone', 'pix_key' => '+5531988887777', 'pix_name' => 'Eletrica Exemplo', 'pix_city' => 'Belo Horizonte', 'configured_at' => now()]);
    }

    public function test_a_charge_with_a_down_payment_and_installments_adds_up_to_the_total(): void
    {
        $charge = $this->charge(100000, ['down_payment_percent' => 30, 'installments' => 3]);

        $this->assertSame([1, 'Cobrança 000001'], [$charge->number, $charge->label()]);
        // 30% today, then 3 × of the rest, one month apart, the last one with the rounding.
        $this->assertSame([[0, 30000, '2026-12-05'], [1, 23333, '2027-01-05'], [2, 23333, '2027-02-05'], [3, 23334, '2027-03-05']],
            $charge->installments->map(fn (Installment $i): array => [$i->number, $i->amount_cents, $i->due_on->toDateString()])->all());
        $this->assertSame(100000, (int) $charge->installments->sum('amount_cents'));
        $this->assertSame(['Entrada', 'Parcela 2 de 3'], [$charge->installments[0]->label(), $charge->installments[2]->label()]);

        // A fixed down payment and a chosen first day.
        $second = $this->charge(50000, ['down_payment_cents' => 10000, 'installments' => 2, 'first_due_on' => '2026-12-20', 'installment_interval' => 'weekly']);
        $this->assertSame(['2026-12-05', '2026-12-20', '2026-12-27'], $second->installments->map(fn (Installment $i): string => $i->due_on->toDateString())->all());
        $this->assertSame(2, $second->number);

        // The rules.
        foreach ([
            [['total_cents' => 0], 'caixa.errors.total_required'],
            [['down_payment_cents' => 200000], 'caixa.errors.down_too_big'],
            [['description' => ''], 'caixa.errors.description_required'],
            [['customer_id' => 999999], 'caixa.errors.customer_required'],
        ] as [$data, $error]) {
            $this->assertSame(__($error), rescue(fn () => app(ReceivableService::class)->create($data + ['customer_id' => $this->customer->getKey(), 'description' => 'X', 'total_cents' => 100000], $this->owner), fn (CaixaException $e) => $e->getMessage(), false));
        }
    }

    public function test_new_charge_on_the_phone_with_the_installments_shown_as_typed(): void
    {
        Livewire::test(CreateReceivable::class)
            ->fillForm(['customer_id' => $this->customer->getKey(), 'description' => 'Troca do quadro de luz', 'total_cents' => '900.00', 'payment_method' => 'pix', 'installments' => 3, 'down_payment' => '300', 'down_payment_kind' => 'money'])
            ->assertSee('Entrada · R$')
            ->call('create')
            ->assertHasNoFormErrors();

        $charge = Receivable::query()->sole();
        $this->assertSame([90000, [30000, 20000, 20000, 20000]], [$charge->total_cents, $charge->installments->pluck('amount_cents')->all()]);
    }

    public function test_recebi_in_one_tap_with_undo_and_overdue_in_the_company_time_zone(): void
    {
        $charge = $this->charge(30000, ['installments' => 3, 'first_due_on' => '2026-11-04']);
        [$first, $second, $third] = $charge->installments->all();

        // 04/11 and 04/12 are past (overdue), 04/01 is open.
        $this->assertSame([InstallmentStatus::Overdue, InstallmentStatus::Overdue, InstallmentStatus::Open], [$first->status(), $second->status(), $third->status()]);
        $this->assertSame([31, 1], [$first->daysLate(), $second->daysLate()]);

        // 01:30 UTC on the 5th is still the 4th in São Paulo: due today, not overdue.
        $this->travelTo(CarbonImmutable::parse('2026-12-05 01:30:00', 'UTC'));
        $this->assertSame(InstallmentStatus::DueToday, $second->fresh()->status());
        $this->travelTo(CarbonImmutable::parse('2026-12-05 13:00:00', 'UTC'));

        // The overdue list: the most late first.
        $this->assertSame([$first->getKey(), $second->getKey()], app(CaixaReports::class)->overdue()->pluck('id')->all());

        Livewire::test(CaixaHomePage::class)
            ->assertSee('Maria Exemplo')
            ->assertSee(trans_choice('caixa.installments.late', 31, ['days' => 31]))
            ->call('payNow', $first->getKey())
            ->assertNotified(__('caixa.installments.paid', ['amount' => Money::format(10000)]));

        $first->refresh();
        $this->assertSame(['2026-12-05', 10000, 'pix', $this->owner->getKey()], [$first->paid_on->toDateString(), $first->paid_cents, $first->paid_method->value, $first->paid_by]);
        $this->assertSame(InstallmentStatus::Paid, $first->status());

        // Paid twice: refused. Undo: open again.
        $this->assertSame(__('caixa.errors.already_paid'), rescue(fn () => app(ReceivableService::class)->markPaid($first, $this->owner), fn (CaixaException $e) => $e->getMessage(), false));
        Livewire::test(CaixaHomePage::class)->call('undoPayment', $first->getKey())->assertNotified(__('caixa.installments.reopened'));
        $this->assertNull($first->fresh()->paid_on);

        // Another amount or day (with a discount), never in the future.
        Livewire::test(ViewReceivable::class, ['record' => $charge->getKey()])
            ->callAction('payOther', ['paid_on' => '2026-12-01', 'amount' => '95.00', 'method' => 'cash'], ['installment' => $second->getKey()])
            ->assertHasNoActionErrors();
        $this->assertSame(['2026-12-01', 9500, 'cash'], [$second->fresh()->paid_on->toDateString(), $second->fresh()->paid_cents, $second->fresh()->paid_method->value]);
        $this->assertSame(__('caixa.errors.paid_in_future'), rescue(fn () => app(ReceivableService::class)->markPaid($third, $this->owner, '2026-12-06'), fn (CaixaException $e) => $e->getMessage(), false));

        // Cancelled: the open installments stop counting, the paid one stays; never deleted.
        app(ReceivableService::class)->cancel($charge, 'Cliente desistiu');
        $this->assertSame([InstallmentStatus::Cancelled, InstallmentStatus::Paid], [$third->fresh()->status(), $second->fresh()->status()]);
        $this->assertSame(0, (int) Installment::query()->open()->sum('amount_cents'));
        $this->assertFalse(ReceivableResource::canDelete($charge));
        $this->assertSame(__('caixa.errors.cancelled'), rescue(fn () => app(ReceivableService::class)->markPaid($first->fresh(), $this->owner), fn (CaixaException $e) => $e->getMessage(), false));
    }

    public function test_pix_of_the_company_key_and_the_whatsapp_reminder(): void
    {
        $charge = $this->charge(25050, ['installments' => 1, 'first_due_on' => '2026-12-04']);
        $installment = $charge->installments->first();
        $messages = app(CaixaMessages::class);

        // Without a key: no Pix, the reminder still works.
        $this->assertNull($messages->pix($installment));
        $this->assertStringStartsWith('https://wa.me/5531999990000?text=', (string) $messages->whatsapp($installment));

        // The settings page keeps the key the way the Pix network wants it.
        Livewire::test(CaixaSettingsPage::class)
            ->fillForm(['pix_key_type' => 'phone', 'pix_key' => '(31) 98888-7777', 'pix_name' => 'Elétrica Exemplo', 'pix_city' => 'Belo Horizonte'])
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('+5531988887777', CaixaSetting::current()->pix_key);
        Livewire::test(CaixaSettingsPage::class)->fillForm(['pix_key_type' => 'cpf', 'pix_key' => '123'])->call('save')->assertHasErrors(['data.pix_key']);

        $pix = (string) $messages->pix($installment->fresh());
        $this->assertStringContainsString('0114+5531988887777', $pix);
        $this->assertStringContainsString('5406250.50', $pix);
        $this->assertSame(PixPayload::crc16(substr($pix, 0, -4)), substr($pix, -4));

        // The polite message in the company's name: amount, due day, which installment and the Pix code.
        $text = $messages->text($installment->fresh());
        $this->assertStringContainsString('Olá, Maria!', $text);
        $this->assertStringContainsString('Eletricaexemplo', $text);
        $this->assertStringContainsString("R$\u{a0}250,50", $text);
        $this->assertStringContainsString('04/12/2026', $text);
        $this->assertStringContainsString($pix, $text);
        $this->assertStringContainsString(rawurlencode($pix), (string) $messages->whatsapp($installment->fresh()));

        // Opening the reminder is written down (nothing is sent by itself).
        Livewire::test(CaixaHomePage::class)->call('reminded', $installment->getKey())->assertSee(__('caixa.installments.whatsapp'));
        $this->assertNotNull($installment->fresh()->reminded_at);

        // The Pix window shows the QR and the code.
        Livewire::test(ViewReceivable::class, ['record' => $charge->getKey()])
            ->mountAction('pix', ['installment' => $installment->getKey()])
            ->assertMountedActionModalSee($pix);
        $this->assertStringContainsString('<svg', (string) $messages->pixQr($installment->fresh()));
    }

    public function test_expenses_with_the_receipt_and_the_month_report(): void
    {
        $charge = $this->charge(50000, ['installments' => 2, 'first_due_on' => '2026-12-01']);
        app(ReceivableService::class)->markPaid($charge->installments[0], $this->owner, '2026-12-02');
        $other = Customer::create(['name' => 'João Exemplo']);
        $older = app(ReceivableService::class)->create(['customer_id' => $other->getKey(), 'description' => 'Tomadas', 'total_cents' => 8000], $this->owner);
        app(ReceivableService::class)->markPaid($older->installments[0], $this->owner, '2026-11-30');

        // "Lançar gasto" opens the window right away; the rules live in ExpenseBook.
        $this->get(CaixaHomePage::getUrl())->assertSee(ExpenseResource::getUrl('index', ['action' => 'create']), false);
        Livewire::test(ManageExpenses::class)
            ->callAction('create', ['category' => 'material', 'amount_cents' => '120.00', 'spent_on' => '2026-12-03', 'description' => 'Fios e disjuntores', 'paid_with' => 'card'])
            ->assertHasNoActionErrors();
        app(ExpenseBook::class)->save(null, ['category' => ExpenseCategory::Fuel, 'amount_cents' => 5000, 'spent_on' => '2026-12-04'], $this->owner);
        app(ExpenseBook::class)->save(null, ['category' => 'employee', 'amount_cents' => 40000, 'spent_on' => '2026-11-28'], $this->owner);
        $this->assertSame(['Fios e disjuntores', 'Combustível / transporte'], Expense::query()->where('spent_on', '>=', '2026-12-01')->orderBy('spent_on')->pluck('description')->all());
        $this->assertSame(__('caixa.errors.spent_in_future'), rescue(fn () => app(ExpenseBook::class)->save(null, ['category' => 'tools', 'amount_cents' => 100, 'spent_on' => '2026-12-06'], $this->owner), fn (CaixaException $e) => $e->getMessage(), false));
        $this->assertSame(__('caixa.errors.amount_required'), rescue(fn () => app(ExpenseBook::class)->save(null, ['category' => 'tools', 'amount_cents' => 0], $this->owner), fn (CaixaException $e) => $e->getMessage(), false));

        // December: 250,00 in, 170,00 out, 80,00 result; 250,00 still open, nothing overdue yet (due 01/01).
        $reports = app(CaixaReports::class);
        $december = CarbonImmutable::parse('2026-12-01');
        $this->assertSame(['received' => 25000, 'spent' => 17000, 'result' => 8000, 'open' => 25000, 'overdue' => 0, 'overdue_count' => 0], $reports->month($december));
        $this->assertSame([['customer' => 'Maria Exemplo', 'received' => 25000, 'open' => 25000]], $reports->byCustomer($december)->all());
        $this->assertSame([[ExpenseCategory::Material, 12000], [ExpenseCategory::Fuel, 5000]], $reports->byCategory($december)->map(fn (array $line): array => [$line['category'], $line['spent']])->all());
        $this->assertSame(-32000, $reports->month(CarbonImmutable::parse('2026-11-01'))['result']);

        // The page with previous / next month and the spreadsheet.
        Livewire::test(CaixaReportsPage::class)
            ->assertSee('dezembro')
            ->call('shift', -1)
            ->assertSee('novembro')
            ->assertSee('João Exemplo')
            ->callAction('export')
            ->assertFileDownloaded();
        $this->assertFileExists($file = $reports->export($december));
        unlink($file);
    }

    public function test_roles_staff_and_viewer(): void
    {
        $charge = $this->charge(10000);

        $staff = User::factory()->memberOf($this->company, 'member')->create();
        app(AccessManager::class)->set($staff, 'caixa', 'staff');
        $this->actingAs($staff);
        $this->assertTrue(ReceivableResource::canCreate());
        $this->assertTrue(ExpenseResource::canCreate());
        $this->assertTrue(CaixaHomePage::canAccess());
        $this->assertFalse(CaixaReportsPage::canAccess());
        $this->assertFalse(CaixaSettingsPage::canAccess());
        Livewire::test(CaixaHomePage::class)->call('payNow', $charge->installments[0]->getKey());
        $this->assertNotNull($charge->installments[0]->fresh()->paid_on);

        $viewer = User::factory()->memberOf($this->company, 'member')->create();
        app(AccessManager::class)->set($viewer, 'caixa', 'viewer');
        $this->actingAs($viewer);
        $this->assertTrue(ReceivableResource::canViewAny());
        $this->assertTrue(CaixaReportsPage::canAccess());
        $this->assertFalse(ReceivableResource::canCreate());
        Livewire::test(CaixaHomePage::class)->call('undoPayment', $charge->installments[0]->getKey())->assertNotified(__('caixa.denied.writer'));
        $this->assertNotNull($charge->installments[0]->fresh()->paid_on);

        // Someone without a role in the Caixa sees nothing of it.
        $other = User::factory()->memberOf($this->company, 'member')->create();
        $this->actingAs($other);
        $this->assertFalse(CaixaHomePage::canAccess());
        $this->assertFalse(ReceivableResource::canViewAny());
        $this->get(CaixaHomePage::getUrl())->assertForbidden();
    }

    public function test_screens_open_the_start_page_and_the_first_steps(): void
    {
        $steps = fn (): array => collect(app(ModuleRegistry::class)->get('caixa')->progress($this->company))->pluck('done', 'key')->all();
        $this->assertSame(['pix' => false, 'receivable' => false, 'expense' => false], $steps());

        $this->setPix();
        $charge = $this->charge(10000, ['first_due_on' => '2026-12-01']);
        $expense = app(ExpenseBook::class)->save(null, ['category' => 'tools', 'amount_cents' => 3000], $this->owner);
        $this->assertSame(['pix' => true, 'receivable' => true, 'expense' => true], $steps());

        foreach ([CaixaHomePage::getUrl(), CaixaReportsPage::getUrl(), CaixaSettingsPage::getUrl(), ReceivableResource::getUrl('index'), ReceivableResource::getUrl('create'),
            ReceivableResource::getUrl('view', ['record' => $charge]), ExpenseResource::getUrl('index')] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(CaixaHomePage::getUrl())->assertSee(__('caixa.home.new_receivable'))->assertSee(__('caixa.home.new_expense'))->assertSee(__('caixa.installments.pay_now'));
        $this->get($this->company->url('/'))->assertOk()
            ->assertSee(__('caixa.widget.title'))
            ->assertSee(trans_choice('caixa.attention.overdue', 1, ['count' => 1, 'amount' => "R$\u{a0}100,00"]));
        $this->assertNotNull($expense->getKey());

        // Ready but not sold: never offered to companies that do not have it.
        $this->assertFalse(app(ModuleRegistry::class)->get('caixa')->forSale());
    }

    public function test_each_company_only_sees_its_own_money(): void
    {
        $charge = $this->charge(10000);
        $other = $this->tenant('outraeletrica', ['caixa' => []]);

        app(TenantContext::class)->run($other, function () use ($charge): void {
            $this->assertSame([0, 0, 0], [Receivable::query()->count(), Installment::query()->count(), Expense::query()->count()]);
            $this->assertNull(Installment::query()->find($charge->installments[0]->getKey()));
            $this->assertSame(1, app(ReceivableService::class)->create(['customer_id' => Customer::create(['name' => 'Outro'])->getKey(), 'description' => 'X', 'total_cents' => 500], null)->number);
        });

        // "Recebi" with another company's installment does nothing.
        $foreign = Installment::withoutGlobalScopes()->where('tenant_id', $other->getKey())->value('id');
        Livewire::test(CaixaHomePage::class)->call('payNow', $foreign);
        $this->assertNull(Installment::withoutGlobalScopes()->find($foreign)->paid_on);
        $this->get(ReceivableResource::getUrl('view', ['record' => Receivable::withoutGlobalScopes()->where('tenant_id', $other->getKey())->value('id')]))->assertNotFound();

        // The database refuses a charge of one company for a customer of another.
        $this->expectException(QueryException::class);
        DB::table('cx_receivables')->insert(['tenant_id' => $other->getKey(), 'number' => 99, 'customer_id' => $this->customer->getKey(), 'description' => 'X', 'total_cents' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_connection_is_listed_with_the_campo(): void
    {
        $this->assertNotNull(app(ConnectionCatalog::class)->get('caixa_field'));
        $this->assertNotSame('connections.items.caixa_field.title', __('connections.items.caixa_field.title'));
    }
}
