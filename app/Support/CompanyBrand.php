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

        return $color !== null ? $this->anchored($color) : array_map(Color::convertToOklch(...), config('kiban.brand.primary_palette'));
    }

    /**
     * Filament's palette for a color, with its lightness moved so that the main shade (600, the buttons) is the
     * chosen color itself. Without this a dark gray came out as a pale gray (05/12/2026); hue and chroma stay.
     *
     * @return array<int|string, string>
     */
    protected function anchored(string $hex): array
    {
        $palette = Color::hex($hex);
        $lightness = fn (string $oklch): float => (float) (sscanf($oklch, 'oklch(%f %f %f)')[0] ?? 0.5);
        $target = $this->oklabLightness($hex);
        $base = $lightness($palette[600]);
        $top = $lightness($palette[50]);
        $bottom = $lightness($palette[950]);

        foreach ($palette as $shade => $value) {
            [$l, $c, $h] = sscanf($value, 'oklch(%f %f %f)');
            $new = $l >= $base
                ? $target + ($top > $base ? ($l - $base) / ($top - $base) : 0) * (0.98 - $target)
                : $target - ($base > $bottom ? ($base - $l) / ($base - $bottom) : 0) * ($target - 0.15);
            $palette[$shade] = sprintf('oklch(%.4f %.4f %.3f)', max(0, min(1, $new)), $c, $h);
        }

        return $palette;
    }

    /** OKLab lightness (0 black … 1 white) of a #rrggbb color. */
    protected function oklabLightness(string $hex): float
    {
        $linear = array_map(function (int $channel): float {
            $c = $channel / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, sscanf($hex, '#%02x%02x%02x'));
        [$r, $g, $b] = $linear;

        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);

        return 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
    }

    /** Puts the company in place of Kiban in a text (white label only). */
    public function neutral(string $text): string
    {
        if (! $this->whiteLabel() || ! str_contains($text, 'Kiban')) {
            return $text;
        }

        $company = (string) $this->tenants->current()?->name;

        return strtr($text, [
            // Sentences that only make sense with Kiban as a third party: dropped, or said without it.
            ' Ela não muda o visual do sistema por dentro (menus e telas): isso continua com a marca Kiban Core.' => '',
            ' It does not change how the system looks inside (menus and screens): that stays with the Kiban Core brand.' => '',
            ' No cambia el aspecto interno del sistema (menús y pantallas): eso sigue con la marca Kiban Core.' => '',
            'O dinheiro cai direto na sua conta: a Kiban não passa por ele.' => 'O dinheiro cai direto na sua conta.',
            'The money goes straight to your account: Kiban does not handle it.' => 'The money goes straight to your account.',
            'El dinero va directo a tu cuenta: Kiban no pasa por él.' => 'El dinero va directo a tu cuenta.',
            'Todos da empresa nos sistemas da Kiban.' => 'Todos da empresa.',
            'Everyone of the company in the Kiban systems.' => 'Everyone of the company.',
            'Todos los de la empresa en los sistemas de Kiban.' => 'Todos los de la empresa.',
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
