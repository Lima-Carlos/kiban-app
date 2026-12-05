<?php

namespace App\Support;

use App\Models\CompanyProfile;
use App\Tenancy\TenantContext;
use Filament\Support\Colors\Color;

/**
 * "With your brand" (05/12/2026): the system shows the company's own logo and color (Empresa → Identidade) in the
 * menu, the top bar, the buttons and the installed app. A company the Core marks "white label" sees no mention of
 * Kiban at all: its own name in place of "Kiban", no links to the Kiban account, its own app icon.
 * Outside a company (central pages) or without an identity, everything stays as before (Kiban logo and blue).
 */
class CompanyBrand
{
    /** @var array<string, mixed> one lookup per request and company */
    protected array $cache = [];

    public function __construct(protected TenantContext $tenants) {}

    public function whiteLabel(): bool
    {
        if ($this->tenants->current() === null) {
            return false;
        }

        return $this->remember('white_label', fn (): bool => (bool) $this->tenants->current()?->license()->tenant('white_label', false));
    }

    /** The company name (white label) or the platform name. */
    public function name(): string
    {
        return $this->whiteLabel() ? (string) $this->tenants->current()?->name : (string) config('app.name');
    }

    /** The company logo as a data URL, or null (no company, no logo). */
    public function logo(): ?string
    {
        return $this->remember('logo', fn (): ?string => $this->profile()?->logoDataUrl());
    }

    /** The tab icon: the company logo, a plain dot in the company color (white label) or the Kiban icon. */
    public function favicon(): string
    {
        if (($logo = $this->logo()) !== null) {
            return $logo;
        }

        if (! $this->whiteLabel()) {
            return asset('images/brand/favicon.png');
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><circle cx="16" cy="16" r="15" fill="'.($this->color() ?? '#39383a').'"/></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** The main color for our own bars and highlights (the company color or the Kiban blue). */
    public function accent(): string
    {
        return $this->color() ?? (string) config('kiban.brand.blue');
    }

    /** Text that reads on top of the main color: dark on light colors (yellow), white on dark ones (blue). */
    public function onAccent(): string
    {
        [$r, $g, $b] = sscanf($this->accent(), '#%02x%02x%02x');

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255 > 0.6 ? '#111111' : '#ffffff';
    }

    /** The company color (#rrggbb) when it chose one, otherwise null. */
    public function color(): ?string
    {
        return $this->remember('color', function (): ?string {
            $color = (string) $this->profile()?->color;

            return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : null;
        });
    }

    /**
     * The primary palette of the panel: the company color, or the Kiban blue.
     *
     * @return array<int|string, string>
     */
    public function palette(): array
    {
        $color = $this->color();

        return $color !== null ? Color::hex($color) : array_map(Color::convertToOklch(...), config('kiban.brand.primary_palette'));
    }

    /** Puts the company in place of Kiban in a text (white label only). */
    public function neutral(string $text): string
    {
        if (! $this->whiteLabel() || ! str_contains($text, 'Kiban')) {
            return $text;
        }

        $company = (string) $this->tenants->current()?->name;

        return strtr($text, [
            'Minha conta Kiban' => __('app.white_label.account'),
            'My Kiban account' => __('app.white_label.account'),
            'Mi cuenta Kiban' => __('app.white_label.account'),
            'conta Kiban' => __('app.white_label.account_lower'),
            'Kiban account' => __('app.white_label.account_lower'),
            'cuenta Kiban' => __('app.white_label.account_lower'),
            'Kiban Core ' => '',
            'Kiban Core' => $company,
            'Kiban' => $company,
        ]);
    }

    protected function profile(): ?CompanyProfile
    {
        if ($this->tenants->current() === null) {
            return null;
        }

        return $this->remember('profile', fn (): ?CompanyProfile => CompanyProfile::query()->first());
    }

    protected function remember(string $key, callable $value): mixed
    {
        $key = ($this->tenants->current()?->getKey() ?? 'none').':'.$key;

        if (! array_key_exists($key, $this->cache)) {
            $this->cache[$key] = $value();
        }

        return $this->cache[$key];
    }
}
