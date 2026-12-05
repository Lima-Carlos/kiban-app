<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Support\CompanyBrand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "With your brand" (05/12/2026): the company color in the panel, and for a "white label" company (license from the
 * Core) no Kiban name, logo or Kiban-account links anywhere.
 */
class CompanyBrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_normal_company_keeps_kiban_and_gets_its_own_color(): void
    {
        $company = $this->tenant('padaria');
        $this->signIn($company);
        CompanyProfile::query()->create(['color' => '#F5C400']);

        $this->get($company->url('/'))->assertOk()
            ->assertSee('images/brand/logo.png', false)
            ->assertSee(__('app.menu.account'));

        $brand = app(CompanyBrand::class);
        $this->assertFalse($brand->whiteLabel());
        $this->assertSame('#f5c400', $brand->color());
        $this->assertStringContainsString('Kiban', __('app.menu.account'));
    }

    public function test_a_white_label_company_never_sees_kiban(): void
    {
        $company = $this->tenant('braz-eletrica', tenantClaims: ['white_label' => true]);
        $this->signIn($company);
        CompanyProfile::query()->create(['color' => '#F5C400']);

        $page = $this->get($company->url('/'))->assertOk();
        $page->assertDontSee('images/brand/logo.png', false)
            ->assertDontSee('Minha conta Kiban')
            ->assertSee('Braz Eletrica');

        $html = $page->getContent();
        // No visible "Kiban" word in the page text (scripts like KibanPunchQueue are code, not text).
        $text = strip_tags(preg_replace('#<(script|style)\b[^>]*>.*?</\1>#si', '', $html));
        $this->assertStringNotContainsString('Kiban', $text);

        $this->assertSame('Minha conta', __('app.menu.account'));
        $this->assertStringStartsWith('data:image/svg+xml', app(CompanyBrand::class)->favicon());
    }
}
