<?php

namespace App\Policies;

use App\Models\Bottle;
use App\Models\User;
use Carbon\CarbonInterface;

class BottlePolicy
{
    public function collect(User $user, Bottle $bottle, CarbonInterface $now): bool
    {
        return $bottle->user_id === $user->getKey() && $bottle->return_time->lte($now);
    }
}
