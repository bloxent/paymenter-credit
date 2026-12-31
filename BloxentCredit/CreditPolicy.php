<?php

namespace Paymenter\Extensions\Others\BloxentCredit;

use App\Models\User;
use App\Policies\BasePolicy;
use Illuminate\Database\Eloquent\Model;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;
use Paymenter\Extensions\Others\BloxentCredit\Models\Move;

class CreditPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('admin.bxcredit.view');
    }

    public function view(User $user, Model $one): bool
    {
        return $user->hasPermission('admin.bxcredit.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('admin.bxcredit.update');
    }

    /** The history is never changed. */
    public function update(User $user, Model $one): bool
    {
        return ! $one instanceof Move && $user->hasPermission('admin.bxcredit.update');
    }

    /** A card that was used stays, so that its story can be read. */
    public function delete(User $user, Model $one): bool
    {
        return ! $one instanceof Move && ! ($one instanceof Card && $one->used) && $user->hasPermission('admin.bxcredit.update');
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
