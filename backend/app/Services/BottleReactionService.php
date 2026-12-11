<?php

namespace App\Services;

use App\Models\Bottle;
use App\Models\Item;
use App\Models\User;
use App\Policies\ItemPolicy;
use Illuminate\Support\Facades\DB;

class BottleReactionService
{
    public function __construct(
        private readonly OperationTokenService $tokens,
        private readonly ItemPolicy $items,
    ) {}

    public function react(User $user, string $token, ?int $decorationId): void
    {
        $uuid = $this->tokens->resolve('reaction', $token)['uuid'];
        if ($decorationId !== null) {
            $decoration = Item::query()->find($decorationId);
            abort_unless($decoration && $this->items->use($user, $decoration, 'decoration'), 403);
        }

        DB::transaction(function () use ($user, $uuid, $decorationId) {
            if (! Bottle::query()->lockForUpdate()->find($uuid)) {
                return;
            }

            $key = ['bottle_uuid' => $uuid, 'user_id' => $user->getKey()];
            if (DB::table('reactions')->where($key)->lockForUpdate()->first() === null) {
                DB::table('reactions')->insert($key + ['decoration_id' => $decorationId]);
            }
        });

        $this->tokens->consume('reaction', $token);
    }
}
