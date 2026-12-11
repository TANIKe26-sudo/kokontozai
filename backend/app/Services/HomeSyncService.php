<?php

namespace App\Services;

use App\Http\Resources\BottleResource;
use App\Models\Bottle;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class HomeSyncService
{
    public function __construct(
        private readonly PierBottleService $pier,
        private readonly OperationTokenService $tokens,
    ) {}

    public function sync(User $viewer, ?array $categories): array
    {
        $now = now()->startOfSecond();
        $interval = config('bottles.arrival_interval_seconds');
        $boundary = (int) floor($now->getTimestamp() / $interval);
        $columns = array_map(fn (int $slot) => 'slot'.$slot, range(1, config('bottles.home_slots')));

        [$slots, $returnable, $reactions] = DB::transaction(function () use ($viewer, $categories, $now, $interval, $boundary, $columns) {
            $user = User::query()->lockForUpdate()->findOrFail($viewer->getKey());
            $home = $user->homeState()->lockForUpdate()->firstOrFail();
            $previousBoundary = (int) floor($user->last_sync_time->getTimestamp() / $interval);
            $slots = array_map(fn (string $column) => $home->{$column}, $columns);
            $occupied = array_values(array_filter($slots));
            $limit = min(count($slots) - count($occupied), max(0, $boundary - $previousBoundary));

            if ($limit > 0 && $categories !== []) {
                $candidates = $this->pier->candidates($user, $now)->whereNotIn('uuid', $occupied);
                if ($categories !== null) {
                    $candidates->whereIn('category', $categories);
                }

                $arrivals = $candidates->inRandomOrder()->limit($limit)->pluck('uuid')->all();
                foreach (array_keys($slots, null, true) as $index) {
                    if ($arrivals === []) {
                        break;
                    }

                    $slots[$index] = array_shift($arrivals);
                    $home->{$columns[$index]} = $slots[$index];
                }

                $home->save();
            }

            // A request that waited for the lock must not undo a newer sync.
            $user->last_sync_time = $user->last_sync_time->max($now);
            $user->save();

            $visible = Bottle::query()->whereKey(array_values(array_filter($slots)))->get()->keyBy('uuid');
            $returnable = $user->bottles()->where('return_time', '<=', $now)->orderBy('return_time')->orderBy('uuid')->get();
            $reactions = DB::table('reactions')
                ->whereIn('bottle_uuid', $returnable->modelKeys())
                ->whereNotNull('decoration_id')
                ->get(['bottle_uuid', 'decoration_id'])
                ->groupBy('bottle_uuid');

            return [array_map(fn (?string $uuid) => $visible->get($uuid), $slots), $returnable, $reactions];
        }, 3);

        $nextArrival = $now->copy()->setTimestamp(($boundary + 1) * $interval);

        return [
            'slots' => array_map(fn (?Bottle $bottle, int $index) => $bottle === null ? null : [
                'bottle' => new BottleResource($bottle),
                'open_token' => $this->tokens->issue('open', $bottle->uuid, 'home', $index + 1),
            ], $slots, array_keys($slots)),
            'returnable_bottles' => $returnable->map(fn (Bottle $bottle) => [
                'bottle' => new BottleResource($bottle),
                'reactions' => collect($reactions->get($bottle->uuid))->map(fn (object $reaction) => [
                    'decoration_id' => (int) $reaction->decoration_id,
                ])->all(),
                'collect_token' => $this->tokens->issue('collect', $bottle->uuid, 'home'),
            ])->all(),
            'server_time' => $now->copy()->setTimezone('Asia/Tokyo')->format(DATE_RFC3339),
            'next_arrival_at' => $nextArrival->setTimezone('Asia/Tokyo')->format(DATE_RFC3339),
        ];
    }
}
