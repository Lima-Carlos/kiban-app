<?php

namespace App\Modules\Field\Services;

use App\Access\AccessManager;
use App\Models\User;
use App\Modules\Field\Enums\FieldRole;
use App\Modules\Field\FieldModule;
use App\Modules\Field\Models\FieldSetting;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Who the signed-in person is in Kiban Campo: manager, service desk, technician, viewer or none.
 * Owners and administrators are managers; the others get a role in the People screen (or an access profile).
 */
class FieldAccess
{
    public function __construct(protected TenantContext $context) {}

    public function role(?User $user = null): FieldRole
    {
        $user ??= Auth::user();

        if (! $user instanceof User || $this->context->current() === null) {
            return FieldRole::None;
        }

        return FieldRole::tryFrom((string) app(AccessManager::class)->role($user, FieldModule::KEY)) ?? FieldRole::None;
    }

    public function isManager(?User $user = null): bool
    {
        return $this->role($user) === FieldRole::Manager;
    }

    public function managesCustomers(?User $user = null): bool
    {
        return $this->role($user)->managesCustomers();
    }

    /**
     * Technicians of the company (they get work orders on the agenda), by name. With "managers attend too" on
     * (Campo settings, small companies where the owner does the services), the managers come too, unless
     * $onlyTechnicians (the plan's limit counts only the technicians).
     *
     * @return Collection<int, User>
     */
    public function technicians(bool $onlyTechnicians = false): Collection
    {
        return $this->context->get()->users()->get()
            ->filter(fn (User $user): bool => $onlyTechnicians ? $this->role($user) === FieldRole::Technician : $this->attends($this->role($user)))
            ->sortBy('name')
            ->values()
            ->toBase();
    }

    public function isTechnician(User $user): bool
    {
        return $user->belongsToTenant($this->context->get()) && $this->attends($this->role($user));
    }

    /** Whether someone with this role does services (is scheduled and has "My orders"). */
    public function attends(FieldRole $role): bool
    {
        return $role === FieldRole::Technician
            || ($role === FieldRole::Manager && FieldSetting::current()->managers_attend);
    }
}
