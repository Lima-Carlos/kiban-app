<?php

namespace App\Modules\Caixa\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Charges: never deleted (a wrong one is cancelled with the reason, and the payments already received stay).
 */
class ReceivablePolicy extends CaixaPolicy
{
    public function delete(User $user, Model $record): Response
    {
        return Response::deny(__('caixa.denied.never_deleted'));
    }

    public function deleteAny(User $user): Response
    {
        return Response::deny(__('caixa.denied.never_deleted'));
    }
}
