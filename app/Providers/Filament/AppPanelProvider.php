<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AccessProfilesPage;
use App\Filament\Pages\AskPage;
use App\Filament\Pages\CompanyProfilePage;
use App\Filament\Pages\ConnectionsPage;
use App\Filament\Pages\DocumentsPage;
use App\Filament\Pages\DocumentTypesPage;
use App\Filament\Pages\EpiItemsPage;
use App\Filament\Pages\EpiPage;
use App\Filament\Pages\Home;
use App\Filament\Pages\MyDocumentsPage;
use App\Filament\Pages\MyEpiPage;
use App\Filament\Pages\PeoplePage;
use App\Filament\Pages\PersonDocumentsPage;
use App\Filament\Pages\PersonEpiPage;
use App\Filament\Pages\TeamsPage;
use App\Filament\Pages\TrainingRequirementsPage;
use App\Filament\Pages\TrainingsPage;
use App\Filament\Pages\WeeklyDigestPage;
use App\Http\Middleware\EnsureLicense;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\RecordAccess;
use App\Http\Middleware\RevalidateMembership;
use App\Http\Middleware\SetLocale;
use App\Support\CompanyBrand;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The customer app: one panel for every company, at <subdomain>.<domain>. The menu shows only the
 * modules in the company's license. Sign-in is done by the Kiban Core (no login page here).
 */
class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            ->path('')
            // "With your brand" (05/12/2026): the company's logo and color when it has them (Empresa → Identidade);
            // a "white label" company never sees the Kiban name or logo (CompanyBrand).
            ->brandName(fn (): string => app(CompanyBrand::class)->name())
            ->brandLogo(fn (): ?string => app(CompanyBrand::class)->logo() ?? (app(CompanyBrand::class)->whiteLabel() ? null : asset('images/brand/logo.png')))
            ->darkModeBrandLogo(fn (): ?string => app(CompanyBrand::class)->logo() ?? (app(CompanyBrand::class)->whiteLabel() ? null : asset('images/brand/logo-dark.png')))
            ->brandLogoHeight('2.75rem')
            ->favicon(fn (): string => app(CompanyBrand::class)->favicon())
            ->colors(fn (): array => [
                'primary' => app(CompanyBrand::class)->palette(),
                'gray' => Color::Neutral,
            ])
            ->pages([
                Home::class,
                PeoplePage::class,
                AccessProfilesPage::class,
                TeamsPage::class,
                CompanyProfilePage::class,
                ConnectionsPage::class,
                WeeklyDigestPage::class,
                AskPage::class,
                DocumentsPage::class,
                DocumentTypesPage::class,
                PersonDocumentsPage::class,
                MyDocumentsPage::class,
                TrainingsPage::class,
                TrainingRequirementsPage::class,
                EpiPage::class,
                EpiItemsPage::class,
                PersonEpiPage::class,
                MyEpiPage::class,
                ...$this->modulePages(),
            ])
            ->resources($this->moduleResources())
            ->widgets(collect(config('kiban.modules'))->flatMap(fn (string $module): array => app($module)->widgets())->all())
            ->userMenuItems([
                Action::make('core_account')
                    ->label(fn (): string => __('app.menu.account'))
                    ->icon(Heroicon::OutlinedUserCircle)
                    // A white label company never goes to the Kiban account (the team handles it).
                    ->visible(fn (): bool => ! app(CompanyBrand::class)->whiteLabel())
                    ->url(fn (): string => config('kiban.core.url').'/conta')
                    ->openUrlInNewTab(),
                // White label: the person changes their own password at the company's neutral login address.
                Action::make('change_password')
                    ->label(fn (): string => __('app.menu.change_password'))
                    ->icon(Heroicon::OutlinedKey)
                    ->visible(fn (): bool => app(CompanyBrand::class)->whiteLabel())
                    ->url(fn (): string => \App\Support\Vanity::coreUrl().'/conta/seguranca')
                    ->openUrlInNewTab(),
                // The person's own documents (driver's license, medical exam...), read only, when there are any.
                Action::make('my_documents')
                    ->label(fn (): string => __('documents.mine.title'))
                    ->icon(Heroicon::OutlinedIdentification)
                    ->visible(fn (): bool => MyDocumentsPage::hasDocuments())
                    ->url(fn (): string => MyDocumentsPage::getUrl()),
                // The person's PPE and tools (and the deliveries to sign), when there are any.
                Action::make('my_epi')
                    ->label(fn (): string => __('epi.mine.title'))
                    ->icon(Heroicon::OutlinedWrenchScrewdriver)
                    ->visible(fn (): bool => MyEpiPage::hasDeliveries())
                    ->url(fn (): string => MyEpiPage::getUrl()),
                // LGPD: the privacy channel, "download my data" and requests, in the Kiban account.
                Action::make('privacy')
                    ->label(fn (): string => __('app.menu.privacy'))
                    ->icon(Heroicon::OutlinedShieldCheck)
                    // White label: the company itself answers its people (note for the lawyer in cliente-eletricista.md).
                    ->visible(fn (): bool => ! app(CompanyBrand::class)->whiteLabel())
                    ->url(fn (): string => config('kiban.core.url').'/conta/privacidade')
                    ->openUrlInNewTab(),
                ...$this->localeMenuItems(),
            ])
            // The bell: warnings of the current company, checked every 30 seconds.
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.pwa-head'))
            // A company logo (usually dark on white) stays readable in the dark theme: a light rounded plate behind it.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => app(CompanyBrand::class)->logo() === null ? '' : '<style>.dark .fi-logo{background:#fff;border-radius:.5rem;padding:.2rem .45rem}</style>')
            // The systems of the person as icons at the top of the menu (only with two or more).
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('filament.module-switcher'))
            // "Free trial: N days left · See plans" (owner/administrators, while every system is in trial).
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => app(CompanyBrand::class)->whiteLabel() ? '' : view('filament.trial-banner'))
            // "Your invoice is due in 3 days / today / overdue" (owner/administrators).
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => app(CompanyBrand::class)->whiteLabel() ? '' : view('filament.payment-banner'))
            // "Step 2 of 9 · Back · Next step" above a company first step opened from the start list.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => view('filament.step-guide'))
            // White label: the team hands the app over (with the company icon), so no "install" tip with the Kiban icon.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => app(CompanyBrand::class)->whiteLabel() ? '' : view('filament.install-hint'))
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => view('filament.license-notice'))
            // "News: your systems now work together" (ConnectionCatalog), until each person dismisses it.
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.connections-modal'))
            // A part contracted in the Core shows up when the person comes back to this tab.
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.license-sync'))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                IdentifyTenant::class,
                EnsureLicense::class,
                SetLocale::class,
                // Before Authenticate (which Laravel runs early): someone outside the company gets a clear page, not a bare 403.
                RevalidateMembership::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Also on the screens' background requests (Livewire: buttons, forms, tables). Without these,
            // the company is unknown there and every action is refused (403).
            ->persistentMiddleware([
                IdentifyTenant::class,
                EnsureLicense::class,
                SetLocale::class,
                RevalidateMembership::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                RecordAccess::class,
            ]);
    }

    /**
     * One entry per language in the user menu; the current one is marked with a check.
     *
     * @return array<int, Action>
     */
    protected function localeMenuItems(): array
    {
        return collect(config('kiban.locales'))
            ->map(fn (string $name, string $code): Action => Action::make("locale_{$code}")
                ->label($name)
                ->icon(fn (): Heroicon => app()->getLocale() === $code ? Heroicon::OutlinedCheck : Heroicon::OutlinedLanguage)
                ->url(fn (): string => route('locale.switch', $code)))
            ->values()
            ->all();
    }

    /**
     * @return array<int, class-string>
     */
    protected function modulePages(): array
    {
        return collect(config('kiban.modules'))
            ->flatMap(fn (string $module): array => app($module)->pages())
            ->all();
    }

    /**
     * @return array<int, class-string>
     */
    protected function moduleResources(): array
    {
        return collect(config('kiban.modules'))
            ->flatMap(fn (string $module): array => app($module)->resources())
            ->all();
    }
}
