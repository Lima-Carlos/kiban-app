<?php

namespace App\Connections;

use App\Access\AccessManager;
use App\Access\CurrentModule;
use App\Filament\Pages\DocumentsPage;
use App\Filament\Pages\EpiPage;
use App\Filament\Pages\Home;
use App\Filament\Pages\PeoplePage;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Agenda\AgendaModule;
use App\Modules\Caixa\CaixaModule;
use App\Modules\Caixa\Filament\Receivables\ReceivableResource;
use App\Modules\Agenda\Filament\CalendarPage;
use App\Modules\Field\FieldModule;
use App\Modules\Field\Filament\Dashboard\FieldDashboard;
use App\Modules\Field\Filament\MyOrdersPage;
use App\Modules\Fleet\Filament\Inspections\InspectionResource;
use App\Modules\Fleet\Filament\Vehicles\VehicleResource;
use App\Modules\Fleet\FleetModule;
use App\Modules\Module;
use App\Modules\Pmoc\Filament\Plans\PlanResource;
use App\Modules\Pmoc\PmocModule;
use App\Modules\Rotina\Filament\SummaryPage;
use App\Modules\Rotina\RotinaModule;
use App\Modules\Stock\Filament\Balances\BalanceResource;
use App\Modules\Stock\Filament\MyStockPage;
use App\Modules\Stock\StockModule;
use App\Modules\ModuleArrivals;
use App\Modules\ModuleRegistry;
use App\Modules\TimeClock\Filament\Punches\PunchResource;
use App\Modules\TimeClock\Filament\PunchPage;
use App\Modules\TimeClock\Services\TimeClockAccess;
use App\Modules\TimeClock\TimeClockModule;
use App\People\Documents\PersonDocumentService;
use App\People\Epi\EpiService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * The connections between the Kiban systems ("your systems now work together"): the list, which ones work for a
 * company (it has the systems), which ones matter to a person (role) and which ones the person still has to see.
 *
 * Rule of the project: every new feature that links two systems gets an entry here (key, systems, who it matters
 * to, "See where" and the texts in lang/<locale>/connections.php). The window and the "Integrations" page read
 * only from here.
 */
class ConnectionCatalog
{
    /** Session key: "Got it" without "Do not show again" hides the window until the next day or sign-in. */
    public const SNOOZE = 'kiban.connections.snoozed';

    /** At most this many connections in the window; the others are on the "Integrations" page. */
    public const WINDOW_MAX = 3;

    /** @var array<string, Connection>|null */
    protected ?array $connections = null;

    public function __construct(
        protected ModuleRegistry $modules,
        protected AccessManager $access,
        protected TenantContext $context,
    ) {}

    /**
     * Every connection, in the order they are shown.
     *
     * @return array<string, Connection>
     */
    public function all(): array
    {
        if ($this->connections !== null) {
            return $this->connections;
        }

        $field = FieldModule::KEY;
        $fleet = FleetModule::KEY;
        $clock = TimeClockModule::KEY;
        $agenda = AgendaModule::KEY;
        $stock = StockModule::KEY;
        $pmoc = PmocModule::KEY;
        $rotina = RotinaModule::KEY;

        $list = [
            // Campo + Ponto (O7): "you have not clocked in yet" at the first order, "clock out" after the last one.
            new Connection('punch_reminder', [$field, $clock], 'heroicon-o-finger-print',
                audience: fn (User $user): bool => ($this->is($user, $field, 'technician') && $this->clocksIn($user))
                    || $this->is($user, $field, 'manager') || $this->is($user, $clock, 'manager'),
                url: fn (User $user): string => $this->is($user, $field, 'technician') ? MyOrdersPage::getUrl() : PunchResource::getUrl('index'),
            ),
            // Campo + Ponto: hours on the time clock × hours at the customers, per technician.
            new Connection('utilization', [$field, $clock], 'heroicon-o-chart-pie',
                audience: fn (User $user): bool => $this->is($user, $field, 'manager'),
                url: fn (): string => FieldDashboard::getUrl(),
            ),
            // Campo + Frota: the km typed at arrival goes to the vehicle's km history.
            new Connection('field_km_to_fleet', [$field, $fleet], 'heroicon-o-truck',
                audience: fn (User $user): bool => ($this->is($user, $field, 'technician') && $this->is($user, $fleet, 'driver'))
                    || $this->is($user, $fleet, 'manager', 'viewer') || $this->is($user, $field, 'manager'),
                url: fn (User $user): string => $this->is($user, $field, 'technician') ? MyOrdersPage::getUrl() : VehicleResource::getUrl('index'),
            ),
            // Campo + Frota: km driven to the customer × the vehicle's cost per km = estimated travel cost.
            new Connection('travel_cost', [$field, $fleet], 'heroicon-o-banknotes',
                audience: fn (User $user): bool => $this->is($user, $field, 'manager'),
                url: fn (): string => FieldDashboard::getUrl(),
            ),
            // Frota + Ponto: after clocking in, "do the vehicle's inspection now" (only a suggestion).
            new Connection('inspection_after_punch', [$fleet, $clock], 'heroicon-o-clipboard-document-check',
                audience: fn (User $user): bool => ($this->is($user, $fleet, 'driver') && $this->clocksIn($user)) || $this->is($user, $fleet, 'manager'),
                url: fn (User $user): string => $this->clocksIn($user) && $this->is($user, $fleet, 'driver') ? PunchPage::getUrl() : InspectionResource::getUrl('index'),
            ),
            // Ponto + Frota: the driver's license HR registers in People warns the Frota and updates the driver.
            new Connection('documents_license', [$clock, $fleet], 'heroicon-o-identification',
                audience: fn (User $user): bool => $this->is($user, $clock, 'manager') || $this->is($user, $fleet, 'manager', 'viewer'),
                url: fn (User $user): string => $this->documentsUrl($user, $fleet),
            ),
            // Ponto + Campo: the safety trainings (NR) HR registers warn the office when scheduling a technician.
            new Connection('documents_training', [$clock, $field], 'heroicon-o-academic-cap',
                audience: fn (User $user): bool => $this->is($user, $clock, 'manager') || $this->is($user, $field, 'manager', 'dispatcher'),
                url: fn (User $user): string => $this->documentsUrl($user, $field),
            ),
            // Ponto (HR delivers the PPE in People) + Campo: the technician without the PPE the type of service needs
            // (e.g. work at height → harness) is warned when scheduled and when starting. Never blocks.
            new Connection('epi_field', [$clock, $field], 'heroicon-o-wrench-screwdriver',
                // Not the technicians: the warning on their phone explains itself (one window less for them).
                audience: fn (User $user): bool => $this->is($user, $clock, 'manager') || $this->is($user, $field, 'manager', 'dispatcher'),
                url: fn (User $user): string => app(EpiService::class)->canHandle($user) ? EpiPage::getUrl() : Home::getUrl([CurrentModule::QUERY => $field]),
            ),
            // Agenda + Campo: the pick-up and drop-off ("leva e traz") of an appointment becomes a Campo work order with
            // one click; the client is the same customer in both systems.
            new Connection('agenda_pickup', [$agenda, $field], 'heroicon-o-truck',
                audience: fn (User $user): bool => $this->is($user, $agenda, 'manager', 'desk') || $this->is($user, $field, 'manager', 'dispatcher'),
                url: fn (User $user): string => $this->is($user, $agenda, 'manager', 'desk') ? CalendarPage::getUrl() : FieldDashboard::getUrl(),
            ),
            // Agenda + Ponto: the professionals' hours follow their work schedule and the calendar shows who clocked in.
            new Connection('agenda_clock', [$agenda, $clock], 'heroicon-o-finger-print',
                audience: fn (User $user): bool => $this->is($user, $agenda, 'manager', 'desk') || $this->is($user, $clock, 'manager'),
                url: fn (User $user): string => $this->is($user, $agenda, 'manager', 'desk') ? CalendarPage::getUrl() : PunchResource::getUrl('index'),
            ),
            // Campo + Estoque: a material written down on a work order leaves the technician's own stock.
            new Connection('stock_field', [$field, $stock], 'heroicon-o-archive-box',
                audience: fn (User $user): bool => $this->is($user, $stock, 'manager', 'technician') || $this->is($user, $field, 'manager'),
                url: fn (User $user): string => $this->is($user, $stock, 'technician') && MyStockPage::canAccess() ? MyStockPage::getUrl() : BalanceResource::getUrl('index'),
            ),
            // Campo + PMOC: the visits of the maintenance plans become work orders by themselves, with the period's tasks.
            new Connection('pmoc_field', [$field, $pmoc], 'heroicon-o-clipboard-document-list',
                audience: fn (User $user): bool => $this->is($user, $pmoc, 'manager') || $this->is($user, $field, 'manager', 'dispatcher'),
                url: fn (): string => PlanResource::getUrl('index'),
            ),
            // Rotina + Ponto: the hours clocked next to the hours logged on projects, in the month summary.
            new Connection('rotina_clock', [$rotina, $clock], 'heroicon-o-clock',
                audience: fn (User $user): bool => $this->is($user, $rotina, 'manager') || $this->is($user, $clock, 'manager'),
                url: fn (): string => SummaryPage::getUrl(),
            ),
            // Campo + Caixa: a quote approved by the customer on the link becomes a charge with its installments, and
            // the customer's links show the installments and the Pix.
            new Connection('caixa_field', [$field, CaixaModule::KEY], 'heroicon-o-banknotes',
                audience: fn (User $user): bool => $this->is($user, CaixaModule::KEY, 'manager', 'staff') || $this->is($user, $field, 'manager', 'dispatcher'),
                url: fn (): string => ReceivableResource::getUrl('index'),
            ),
            // Any pair: one register of people, one login, profiles that give two systems at once.
            new Connection('one_person', [$fleet, $clock, $field, $agenda], 'heroicon-o-users',
                audience: fn (User $user): bool => $user->canManageTenant()
                    || collect($this->modules->enabledFor($this->context->get()))->contains(fn (Module $module): bool => $module->managesPeople($user)),
                url: fn (): string => PeoplePage::getUrl(),
                needs: 2,
            ),
        ];

        return $this->connections = collect($list)->keyBy(fn (Connection $connection): string => $connection->key)->all();
    }

    public function get(string $key): ?Connection
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * Connections that work for the company (it has the systems).
     *
     * @return array<string, Connection>
     */
    public function active(?Tenant $tenant = null): array
    {
        $enabled = $this->enabled($tenant);

        return array_filter($this->all(), fn (Connection $connection): bool => $connection->activeWith($enabled));
    }

    /**
     * Active connections that matter to the person: their role in the systems involved fits the connection's
     * audience (e.g. the HR manager sees that the driver's license they register warns the Frota, even without
     * opening the Frota; a technician only sees what changes something on their own phone).
     *
     * @return array<string, Connection>
     */
    public function relevant(User $user): array
    {
        return array_filter($this->active(), fn (Connection $connection): bool => $connection->matters($user));
    }

    /**
     * Relevant connections the person has not dismissed ("Do not show again") in this company.
     *
     * @return array<string, Connection>
     */
    public function pending(User $user): array
    {
        $relevant = $this->relevant($user);

        if ($relevant === []) {
            return [];
        }

        $dismissed = ConnectionDismissal::query()->where('user_id', $user->getKey())->pluck('connection')->all();

        return array_diff_key($relevant, array_flip($dismissed));
    }

    /**
     * The window shows up only when the company already used one system and contracted another LATER
     * (ModuleArrivals: at least 3 days after the first one; never in a new company's first days), only for who
     * manages (owner, administrators and the managers of the systems involved; never employees, technicians or
     * drivers), only with connections that involve the newer system, at most WINDOW_MAX of them, and not when
     * hidden today ("Got it" without the box). The rest stays on the "Integrations" page ("See all").
     *
     * @return array<string, Connection>
     */
    public function forWindow(User $user): array
    {
        $tenant = $this->context->get();

        if (session(self::SNOOZE.'.'.$tenant->getKey()) === $this->today()) {
            return [];
        }

        $later = app(ModuleArrivals::class)->addedLater($tenant);

        if ($later === []) {
            return [];
        }

        $shown = array_filter($this->pending($user), fn (Connection $connection): bool => array_intersect($connection->modules, $later) !== []
            && $this->managesAny($user, $connection));

        return $this->pickFor($user, $shown);
    }

    /**
     * The WINDOW_MAX connections that matter most to the person's role: first the ones closest to what they manage
     * (fewer systems of the connection they do not manage, e.g. the Frota manager gets "Frota + Campo" before "one
     * register of people for all systems"), then the catalog's order. Owners and administrators: the catalog's order.
     *
     * @param  array<string, Connection>  $connections
     * @return array<string, Connection>
     */
    protected function pickFor(User $user, array $connections): array
    {
        $enabled = $this->enabled();
        $order = array_flip(array_keys($this->all()));
        $distance = fn (Connection $connection): int => $user->canManageTenant() ? 0
            : collect(array_intersect($connection->modules, $enabled))->reject(fn (string $module): bool => $this->isManager($user, $module))->count();

        uksort($connections, fn (string $a, string $b): int => [$distance($connections[$a]), $order[$a] ?? PHP_INT_MAX] <=> [$distance($connections[$b]), $order[$b] ?? PHP_INT_MAX]);

        return array_slice($connections, 0, self::WINDOW_MAX, true);
    }

    /** Owner, administrator or manager of one of the systems of the connection. */
    protected function managesAny(User $user, Connection $connection): bool
    {
        return $user->canManageTenant()
            || collect($connection->modules)->contains(fn (string $module): bool => $this->isManager($user, $module));
    }

    protected function isManager(User $user, string $module): bool
    {
        $all = $this->modules->all();

        return isset($all[$module]) && $this->access->role($user, $module) === $all[$module]->managerRole();
    }

    /**
     * "Got it": hides the window until tomorrow (or the next sign-in); with "Do not show again", these
     * connections never show up again for this person in this company.
     *
     * @param  array<int, string>  $keys
     */
    public function dismiss(User $user, array $keys, bool $forever): void
    {
        session()->put(self::SNOOZE.'.'.$this->context->get()->getKey(), $this->today());

        if (! $forever) {
            return;
        }

        foreach (array_intersect($keys, array_keys($this->all())) as $key) {
            ConnectionDismissal::query()->firstOrCreate(['user_id' => $user->getKey(), 'connection' => $key]);
        }
    }

    /**
     * What the "Integrations" page shows the person: every active connection for who manages the company, the
     * relevant ones for the others.
     *
     * @return array<string, Connection>
     */
    public function forPage(User $user): array
    {
        return $user->canManageTenant() ? $this->active() : $this->relevant($user);
    }

    /**
     * Connections of the page the person has not seen yet: never opened the "Integrations" page since they
     * appeared, nor dismissed them in the window ("Do not show again"). Feeds the menu counter and the note on
     * the start page; the window keeps its own rule (pending()).
     *
     * @return array<string, Connection>
     */
    public function unseen(User $user): array
    {
        $shown = $this->forPage($user);

        if ($shown === []) {
            return [];
        }

        $seen = array_merge(
            ConnectionView::query()->where('user_id', $user->getKey())->pluck('connection')->all(),
            ConnectionDismissal::query()->where('user_id', $user->getKey())->pluck('connection')->all(),
        );

        return array_diff_key($shown, array_flip($seen));
    }

    /** The person opened the "Integrations" page: what it shows now counts as seen. */
    public function markSeen(User $user): void
    {
        foreach (array_keys($this->unseen($user)) as $key) {
            ConnectionView::query()->firstOrCreate(['user_id' => $user->getKey(), 'connection' => $key]);
        }
    }

    /**
     * Every connection marked as seen for these people (e.g. the accounts used to record the videos): no window,
     * no counter in the menu.
     *
     * @param  iterable<User>  $users
     */
    public function dismissAllFor(iterable $users): void
    {
        foreach ($users as $user) {
            foreach (array_keys($this->all()) as $key) {
                ConnectionDismissal::query()->firstOrCreate(['user_id' => $user->getKey(), 'connection' => $key]);
                ConnectionView::query()->firstOrCreate(['user_id' => $user->getKey(), 'connection' => $key]);
            }
        }
    }

    /**
     * What another system would add: for each system the company does not have, the connections it would
     * switch on ("With the Ponto, you would also have: ...").
     *
     * @return array<string, array{module: Module, connections: array<string, Connection>}>
     */
    public function potential(?Tenant $tenant = null): array
    {
        $enabled = $this->enabled($tenant);
        $result = [];

        foreach ($this->sellable() as $key => $module) {
            if (in_array($key, $enabled, true)) {
                continue;
            }

            $more = array_filter($this->all(), fn (Connection $connection): bool => ! $connection->activeWith($enabled) && $connection->activeWith([...$enabled, $key]));

            if ($more !== []) {
                $result[$key] = ['module' => $module, 'connections' => $more];
            }
        }

        return $result;
    }

    /**
     * Names of the systems of a connection ("Campo + Ponto"), only those the company has when it has more.
     *
     * @param  array<int, string>|null  $enabled
     */
    public function systemsLabel(Connection $connection, ?array $enabled = null): string
    {
        $keys = $enabled !== null && $connection->activeWith($enabled) ? array_values(array_intersect($connection->modules, $enabled)) : $connection->modules;
        $all = $this->modules->all();

        return collect($keys)->filter(fn (string $key): bool => isset($all[$key]))->map(fn (string $key): string => $all[$key]->name())->implode(' + ');
    }

    /**
     * Systems the company has (product codes).
     *
     * @return array<int, string>
     */
    public function enabled(?Tenant $tenant = null): array
    {
        return array_keys($this->modules->enabledFor($tenant ?? $this->context->get()));
    }

    /**
     * The systems sold (the demonstration module is left out).
     *
     * @return array<string, Module>
     */
    protected function sellable(): array
    {
        $keys = collect($this->all())->flatMap(fn (Connection $connection): array => $connection->modules)->unique()->all();

        // A module ready but not in the Core's catalog yet (Module::forSale) is not offered.
        return array_filter(array_intersect_key($this->modules->all(), array_flip($keys)), fn (Module $module): bool => $module->forSale());
    }

    /** The company's day, for "Got it" (hidden until tomorrow). */
    protected function today(): string
    {
        $tenant = $this->context->get();

        return CarbonImmutable::now($tenant->license()->tenant('timezone') ?: config('kiban.timezone'))->toDateString();
    }

    /** The person's role in a system is one of these. */
    protected function is(User $user, string $module, string ...$roles): bool
    {
        return in_array($this->access->role($user, $module), $roles, true);
    }

    /** The person clocks in (an active employee of the time clock). */
    protected function clocksIn(User $user): bool
    {
        return app(TimeClockAccess::class)->employeeFor($user) !== null;
    }

    /** The documents screen for who keeps the documents; the system's start page ("Attention") for the others. */
    protected function documentsUrl(User $user, string $module): string
    {
        return app(PersonDocumentService::class)->canManage($user) ? DocumentsPage::getUrl() : Home::getUrl([CurrentModule::QUERY => $module]);
    }
}
