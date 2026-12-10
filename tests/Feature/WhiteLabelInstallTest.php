<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Installing the app on the phone (07/12/2026): a white label company gets its own name, logo and color on the
 * home screen; everyone else keeps the Kiban app. Also the sentences that only made sense with Kiban in them.
 */
class WhiteLabelInstallTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_white_label_company_installs_with_its_own_name_and_logo(): void
    {
        Storage::fake('local');
        $company = $this->tenant('braz-eletrica', tenantClaims: ['white_label' => true]);
        $this->signIn($company);
        $logo = imagecreatetruecolor(300, 100);
        ob_start();
        imagepng($logo);
        Storage::disk('local')->put('tenants/'.$company->getKey().'/brand/logo.png', (string) ob_get_clean());
        CompanyProfile::query()->create(['color' => '#4B4F54', 'logo_path' => 'tenants/'.$company->getKey().'/brand/logo.png']);

        $this->get($company->url('/'))->assertOk()
            ->assertSee('manifest.webmanifest?empresa=braz-eletrica', false)
            ->assertSee('content="'.$company->name.'"', false)
            ->assertDontSee('images/brand/icon.png', false);

        $manifest = $this->get('/manifest.webmanifest?empresa=braz-eletrica')->assertOk()->json();
        $this->assertSame($company->name, $manifest['name']);
        $this->assertSame('/braz-eletrica', $manifest['start_url']);
        $this->assertSame('#4b4f54', $manifest['theme_color']);
        $this->assertStringContainsString('manifest-icon.png?empresa=braz-eletrica', $manifest['icons'][0]['src']);

        $icon = $this->get('/manifest-icon.png?empresa=braz-eletrica')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame([512, 512], array_slice(getimagesizefromstring($icon->getContent()), 0, 2));

        // A square mark made for the icon wins over the wide logo (a red square here: the icon's center is red).
        $mark = imagecreatetruecolor(200, 200);
        imagefill($mark, 0, 0, imagecolorallocate($mark, 255, 0, 0));
        ob_start();
        imagepng($mark);
        Storage::disk('local')->put('tenants/'.$company->getKey().'/brand/icon.png', (string) ob_get_clean());
        $png = imagecreatefromstring($this->get('/manifest-icon.png?empresa=braz-eletrica')->assertOk()->getContent());
        $this->assertSame(255, (imagecolorat($png, 256, 256) >> 16) & 255);

        // The texts that named Kiban as a third party say it without it.
        $this->assertStringNotContainsString($company->name, __('caixa.settings.pix_help'));
        $this->assertStringNotContainsString($company->name, __('app.people.help'));
    }

    public function test_other_companies_keep_the_kiban_app(): void
    {
        $this->tenant('padaria');

        $manifest = $this->get('/manifest.webmanifest?empresa=padaria')->assertOk()->json();
        $this->assertSame(config('app.name'), $manifest['name']);
        $this->assertSame('/', $manifest['start_url']);
        $this->get('/manifest-icon.png?empresa=padaria')->assertNotFound();
    }

    public function test_the_name_under_the_icon_keeps_whole_words(): void
    {
        $this->assertSame('Braz', \App\Http\Controllers\ManifestController::shortName('Braz Instalações Elétricas'));
        $this->assertSame('Braz Luz', \App\Http\Controllers\ManifestController::shortName('Braz Luz Elétrica Ltda'));
        $this->assertSame('Superinstal…', \App\Http\Controllers\ManifestController::shortName('Superinstaladora Norte'));
    }
}
