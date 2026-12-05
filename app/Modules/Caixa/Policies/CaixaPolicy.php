<?php

namespace App\Modules\Caixa\Policies;

use App\Models\User;
use App\Modules\Caixa\CaixaModule;
use App\Modules\Caixa\Enums\CaixaRole;
use App\Modules\Caixa\Services\CaixaAccess;
use App\Modules\ModulePolicy;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Base rules of the Caixa screens: everyone of the Caixa sees them; the manager and the staff write down charges,
 * payments and expenses; the viewer only looks.
 */
class CaixaPolicy extends ModulePolicy
{
    protected string $module = CaixaModule::KEY;

    /** @var array<int, CaixaRole> */
    protected array $editRoles = [CaixaRole::Manager, CaixaRole::Staff];

    public function viewAny(User $user): Response
    {
        $access = parent::viewAny($user);

        if ($access->allowed() && app(CaixaAccess::class)->role($user) === CaixaRole::None) {
            return Response::deny(__('app.denied.no_access'));
        }

        return $access;
    }

    public function create(User $user): Response
    {
        return $this->editors($user, fn (): Response => parent::create($user));
    }

    public function update(User $user, Model $record): Response
    {
        return $this->editors($user, fn (): Response => parent::update($user, $record));
    }

    public function delete(User $user, Model $record): Response
    {
        return $this->editors($user, fn (): Response => parent::delete($user, $record));
    }

    public function deleteAny(User $user): Response
    {
        return $this->editors($user, fn (): Response => parent::deleteAny($user));
    }

    /**
     * @param  callable(): Response  $next
     */
    protected function editors(User $user, callable $next): Response
    {
        $response = $next();

        if ($response->allowed() && ! in_array(app(CaixaAccess::class)->role($user), $this->editRoles, true)) {
            return Response::deny(__('caixa.denied.writer'));
        }

        return $response;
    }
}
