<?php

namespace App\Services;

use App\Http\Resources\BottleResource;
use App\Models\Bottle;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class PierBottleService
{
    public function __construct(private readonly OperationTokenService $tokens) {}

    public function list(User $viewer): array
    {
        $bottles = $this->candidates($viewer, now())->inRandomOrder()->limit(config('bottles.pier_limit'))->get();

        return $bottles->map(fn (Bottle $bottle) => [
            'bottle' => new BottleResource($bottle),
            'open_token' => $this->tokens->issue('open', $bottle->uuid, 'pier'),
        ])->all();
    }

    public function candidates(User $viewer, CarbonInterface $now): Builder
    {
        return Bottle::query()
            ->where('return_time', '>', $now)
            ->where('user_id', '!=', $viewer->getKey())
            ->whereNotExists(function (QueryBuilder $query) use ($viewer) {
                $query->selectRaw('1')->from('reactions')
                    ->whereColumn('reactions.bottle_uuid', 'bottles.uuid')
                    ->where('reactions.user_id', $viewer->getKey());
            });
    }
}
