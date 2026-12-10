<?php

namespace App\Http\Controllers;

use App\Models\CompanyProfile;
use App\Models\Tenant;
use App\Support\CompanyBrand;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web app manifest: lets the phone "install" the system with the Kiban icon. One app for every company (single
 * address): it opens on the last company used on the device.
 *
 * A white label company (07/12/2026) gets its own: its name, its logo as the icon and its color, opening on its
 * page (?empresa=<address>), so nothing of Kiban shows on the phone's home screen.
 */
class ManifestController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $tenant = $this->whiteLabel((string) $request->query('empresa'));
        $name = $tenant !== null ? (string) $tenant->name : (string) config('app.name');
        $color = $tenant !== null ? app(TenantContext::class)->run($tenant, fn (): string => app(CompanyBrand::class)->accent()) : (string) config('kiban.brand.blue');
        $icon = $tenant !== null && $this->logo($tenant) !== null ? route('manifest.icon', ['empresa' => $tenant->subdomain]) : null;

        return response()->json([
            'name' => $name,
            'short_name' => static::shortName($name),
            'start_url' => $tenant !== null ? '/'.$tenant->subdomain : '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => $color,
            'lang' => str_replace('_', '-', app()->getLocale()),
            'icons' => $icon !== null ? [
                ['src' => $icon, 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => $icon, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ] : ($tenant !== null ? [] : [
                ['src' => asset('images/brand/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => asset('images/brand/icon.png'), 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => asset('images/brand/icon.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ]),
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    /** The white label company's mark or logo on a white square (the phone's icon), 512 × 512. */
    public function icon(Request $request): Response
    {
        $tenant = $this->whiteLabel((string) $request->query('empresa'));
        // A square mark made for the icon (tenants/<id>/brand/icon.png), when the company has one; else the logo.
        $iconPath = $tenant !== null ? 'tenants/'.$tenant->getKey().'/brand/icon.png' : null;
        $logo = $iconPath !== null && Storage::disk('local')->exists($iconPath)
            ? Storage::disk('local')->get($iconPath)
            : ($tenant !== null ? $this->logo($tenant) : null);
        $source = $logo !== null ? @imagecreatefromstring($logo) : false;

        abort_if($source === false, 404);

        $size = 512;
        $square = imagecreatetruecolor($size, $size);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        // A margin so the round masks of the phones do not cut the logo.
        $box = (int) round($size * 0.72);
        $scale = min($box / imagesx($source), $box / imagesy($source));
        $width = (int) round(imagesx($source) * $scale);
        $height = (int) round(imagesy($source) * $scale);
        imagecopyresampled($square, $source, (int) (($size - $width) / 2), (int) (($size - $height) / 2), 0, 0, $width, $height, imagesx($source), imagesy($source));

        ob_start();
        imagepng($square);

        return response((string) ob_get_clean(), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    /**
     * The name under the icon on the phone (about 12 characters fit): whole words only, so "Braz Instalações
     * Elétricas" becomes "Braz" and never "Braz Instal…". A first word that is already too long is cut.
     */
    public static function shortName(string $name): string
    {
        $short = '';
        foreach (preg_split('/\s+/u', trim($name)) ?: [] as $word) {
            $next = trim($short.' '.$word);
            if (mb_strlen($next) > 12) {
                break;
            }
            $short = $next;
        }

        return $short !== '' ? $short : mb_strimwidth(trim($name), 0, 12, '…');
    }

    protected function whiteLabel(string $subdomain): ?Tenant
    {
        $tenant = $subdomain !== '' ? Tenant::query()->where('subdomain', $subdomain)->first() : null;

        return $tenant !== null && $tenant->license()->tenant('white_label', false) ? $tenant : null;
    }

    protected function logo(Tenant $tenant): ?string
    {
        $path = app(TenantContext::class)->run($tenant, fn (): ?string => CompanyProfile::query()->value('logo_path'));

        return filled($path) && Storage::disk('local')->exists($path) ? Storage::disk('local')->get($path) : null;
    }
}
