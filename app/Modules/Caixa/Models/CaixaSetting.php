<?php

namespace App\Modules\Caixa\Models;

use App\Models\CompanyProfile;
use App\Modules\ReportsFirstSteps;
use App\Support\PixPayload;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\TenantContext;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Model;

/**
 * Caixa settings of the company: its own Pix key (with the name and city the bank app shows) and the WhatsApp
 * reminder message. Also keeps the last number of the charges.
 */
class CaixaSetting extends Model
{
    use BelongsToTenant, ReportsFirstSteps;

    protected $table = 'cx_settings';

    protected $fillable = ['pix_key_type', 'pix_key', 'pix_name', 'pix_city', 'charge_message', 'configured_at'];

    protected function casts(): array
    {
        return [
            'last_receivable_number' => 'integer',
            'configured_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::create([])->refresh();
    }

    public function hasPix(): bool
    {
        return filled($this->pix_key) && filled($this->pix_key_type);
    }

    /** The Pix "copy and paste" code for this amount, or null without a key. */
    public function pixPayload(int $cents, ?string $reference = null, ?string $description = null): ?string
    {
        if (! $this->hasPix()) {
            return null;
        }

        return PixPayload::make((string) $this->pix_key, $this->pix_name ?: CompanyProfile::current()->name(), $this->pix_city ?: '', $cents, $reference, $description);
    }

    /** The reminder message: the company's own, or the ready one. */
    public function chargeMessage(): string
    {
        return filled($this->charge_message) ? (string) $this->charge_message : __('caixa.messages.charge_default');
    }

    /** The company's time zone (from its license). */
    public static function timezone(): string
    {
        return app(TenantContext::class)->current()?->license()->tenant('timezone') ?: FilamentTimezone::get();
    }
}
