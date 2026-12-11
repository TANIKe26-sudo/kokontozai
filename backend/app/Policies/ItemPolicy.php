<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;

class ItemPolicy
{
    public function use(User $user, Item $item, string $type): bool
    {
        return $item->type === $type
            && ($item->is_default || $user->items()->whereKey($item->getKey())->exists());
    }
}
