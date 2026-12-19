<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class TradingAccountPolicy
{
    public function view(User $user, TradingAccount $account): Response
    {
        if ($user->id === $account->user_id) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }
}
