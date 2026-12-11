<?php

namespace App\Services;

use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BottleOpeningService
{
    public function __construct(private readonly OperationTokenService $tokens) {}

    public function open(User $user, string $token): array
    {
        $presentation = $this->tokens->resolve('open', $token);
        $uuid = $presentation['uuid'];

        $item = DB::transaction(function () use ($user, $presentation, $uuid) {
            User::query()->lockForUpdate()->findOrFail($user->getKey());
            if ($presentation['source'] === 'home') {
                $home = $user->homeState()->lockForUpdate()->first();
                $slot = 'slot'.$presentation['slot'];

                if ($home?->getAttribute($slot) === $uuid) {
                    $home->update([$slot => null]);
                }
            }

            return $this->drawItem($user);
        });

        $this->tokens->consume('open', $token);

        return [
            'acquired_item' => $item,
            'reaction_token' => $this->tokens->issue('reaction', $uuid),
        ];
    }

    private function drawItem(User $user): ?Item
    {
        if ($this->randomInt(1, 100) > config('bottles.item_drop_probability') * 100) {
            return null;
        }

        $candidates = Item::query()->where('is_default', false)->orderBy('id')->get();
        if ($candidates->isEmpty()) {
            return null;
        }

        $item = $candidates[$this->randomInt(0, $candidates->count() - 1)];
        if ($user->items()->whereKey($item->getKey())->exists()) {
            return null;
        }

        $user->items()->attach($item);

        return $item;
    }

    protected function randomInt(int $min, int $max): int
    {
        return random_int($min, $max);
    }
}
