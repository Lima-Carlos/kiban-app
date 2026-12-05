<?php

namespace App\Modules\Caixa\Filament;

use App\Models\CompanyProfile;
use App\Modules\Caixa\CaixaModule;
use App\Modules\Caixa\Models\CaixaSetting;
use App\Modules\Caixa\Services\CaixaAccess;
use App\Modules\Concerns\InModuleMenu;
use App\Support\PixPayload;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Caixa settings (manager): the company's own Pix key (type, key, the name and city the bank app shows) for the "copy
 * and paste" codes, and the WhatsApp reminder message.
 */
class CaixaSettingsPage extends Page
{
    use InModuleMenu;

    protected static string $moduleKey = CaixaModule::KEY;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'caixa/configuracoes';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $tenant = app(TenantContext::class)->current();

        return $tenant !== null && $tenant->license()->canWrite(CaixaModule::KEY) && app(CaixaAccess::class)->isManager();
    }

    public static function getNavigationLabel(): string
    {
        return __('caixa.settings.title');
    }

    public function getTitle(): string
    {
        return __('caixa.settings.title');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $settings = CaixaSetting::current();
        $this->form->fill($settings->only(['pix_key_type', 'pix_key', 'pix_name', 'pix_city']) + [
            'pix_name' => $settings->pix_name ?: mb_substr(CompanyProfile::current()->name(), 0, 25),
            'charge_message' => $settings->chargeMessage(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(1)
            ->components([
                Section::make(__('caixa.settings.pix'))
                    ->description(__('caixa.settings.pix_help'))
                    ->columns(['default' => 1, 'sm' => 2])
                    ->components([
                        Select::make('pix_key_type')
                            ->label(__('caixa.settings.key_type'))
                            ->options(collect(PixPayload::KEY_TYPES)->mapWithKeys(fn (string $type): array => [$type => __('caixa.settings.key_types.'.$type)])->all())
                            ->live(),
                        TextInput::make('pix_key')
                            ->label(__('caixa.settings.key'))
                            ->maxLength(120)
                            ->required(fn (Get $get): bool => filled($get('pix_key_type'))),
                        TextInput::make('pix_name')
                            ->label(__('caixa.settings.name'))
                            ->helperText(__('caixa.settings.name_help'))
                            ->maxLength(25),
                        TextInput::make('pix_city')
                            ->label(__('caixa.settings.city'))
                            ->helperText(__('caixa.settings.city_help'))
                            ->maxLength(15),
                    ]),
                Section::make(__('caixa.settings.message'))
                    ->description(__('caixa.settings.message_help'))
                    ->components([
                        Textarea::make('charge_message')->hiddenLabel()->rows(5)->maxLength(1000),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('caixa.settings.save'))->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $type = $state['pix_key_type'] ?? null;
        $key = null;

        if (filled($type)) {
            $key = PixPayload::normalizeKey((string) $type, $state['pix_key'] ?? null);

            if ($key === null) {
                throw ValidationException::withMessages(['data.pix_key' => __('caixa.settings.key_invalid')]);
            }
        }

        $message = trim((string) ($state['charge_message'] ?? ''));
        $settings = CaixaSetting::current();
        $settings->update([
            'pix_key_type' => filled($type) ? $type : null,
            'pix_key' => $key,
            'pix_name' => filled($state['pix_name'] ?? null) ? trim((string) $state['pix_name']) : null,
            'pix_city' => filled($state['pix_city'] ?? null) ? trim((string) $state['pix_city']) : null,
            'charge_message' => $message !== '' && $message !== __('caixa.messages.charge_default') ? $message : null,
            'configured_at' => $settings->configured_at ?? now(),
        ]);

        $this->form->fill(['pix_key' => $key] + $this->data);
        Notification::make()->success()->title(__('caixa.settings.saved'))->send();
    }
}
