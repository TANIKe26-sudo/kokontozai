<?php

namespace App\Services;

use App\Models\Bottle;
use App\Models\Item;
use App\Models\User;
use App\Policies\ItemPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BottleStoreService
{
    public function __construct(private readonly ItemPolicy $items) {}

    public function store(User $user, array $input): Bottle
    {
        return DB::transaction(function () use ($user, $input) {
            $ribbonId = $input['ribbon_id'];
            if ($ribbonId !== null) {
                $ribbon = Item::query()->find($ribbonId);
                abort_unless($ribbon && $this->items->use($user, $ribbon, 'ribbon'), 403);
            }

            return $user->bottles()->create([
                'uuid' => (string) Str::uuid(),
                'content' => $input['content'],
                'category' => $input['category'],
                'ribbon_id' => $ribbonId,
                'return_time' => now('Asia/Tokyo')->startOfSecond()->addHours($input['return_duration']),
            ]);
        });
    }
}
