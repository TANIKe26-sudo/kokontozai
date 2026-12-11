<?php

namespace App\Services;

use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ItemListService
{
    public function forUser(User $user): Collection
    {
        return Item::query()
            ->where('is_default', true)
            ->orWhereHas('users', fn ($query) => $query->where('users.id', $user->getKey()))
            ->orderBy('id')
            ->get();
    }
}
