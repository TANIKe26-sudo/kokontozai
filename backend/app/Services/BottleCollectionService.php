<?php

namespace App\Services;

use App\Models\Bottle;
use App\Models\User;
use App\Policies\BottlePolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class BottleCollectionService
{
    public function __construct(
        private readonly OperationTokenService $tokens,
        private readonly BottlePolicy $policy,
    ) {}

    public function collect(User $user, string $token): void
    {
        $token = strtolower($token);
        $grant = $this->tokens->resolve('collect', $token);
        $now = now();

        DB::transaction(function () use ($user, $grant, $now) {
            $bottle = Bottle::query()->lockForUpdate()->find($grant['uuid']);

            if ($bottle === null || ! $this->policy->collect($user, $bottle, $now)) {
                throw new AuthorizationException('This bottle cannot be collected.');
            }

            // Database foreign keys clear home slots and remove reactions.
            $bottle->delete();
        }, 3);

        $this->tokens->consume('collect', $token);
    }
}
