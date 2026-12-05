<?php

namespace App\Modules\Caixa\Services;

use App\Access\AccessManager;
use App\Models\User;
use App\Modules\Caixa\CaixaModule;
use App\Modules\Caixa\Enums\CaixaRole;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;

/**
 * Who the signed-in person is in the Caixa: manager, staff, viewer or none. Owners and administrators are managers.
 */
class CaixaAccess
{
    public function __construct(protected TenantContext $context) {}

    public function role(?User $user = null): CaixaRole
    {
        $user ??= Auth::user();

        if (! $user instanceof User || $this->context->current() === null) {
            return CaixaRole::None;
        }

        return CaixaRole::tryFrom((string) app(AccessManager::class)->role($user, CaixaModule::KEY)) ?? CaixaRole::None;
    }

    public function isManager(?User $user = null): bool
    {
        return $this->role($user) === CaixaRole::Manager;
    }

    public function writes(?User $user = null): bool
    {
        return $this->role($user)->writes() && (bool) $this->context->current()?->license()->canWrite(CaixaModule::KEY);
    }

    public function seesReport(?User $user = null): bool
    {
        return $this->role($user)->seesReport();
    }

    public function sees(?User $user = null): bool
    {
        return $this->role($user) !== CaixaRole::None;
    }
}
