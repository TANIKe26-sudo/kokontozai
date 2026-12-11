<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OpenBottleRequest;
use App\Http\Requests\ReactToBottleRequest;
use App\Http\Requests\StoreBottleRequest;
use App\Http\Resources\ItemResource;
use App\Services\BottleOpeningService;
use App\Services\BottleReactionService;
use App\Services\BottleStoreService;
use Illuminate\Http\JsonResponse;

class BottleController extends Controller
{
    public function store(StoreBottleRequest $request, BottleStoreService $service): JsonResponse
    {
        $bottle = $service->store($request->user(), $request->validated());

        return response()->json([
            'uuid' => $bottle->uuid,
            'return_time' => $bottle->return_time->format(DATE_RFC3339),
        ], 201);
    }

    public function open(OpenBottleRequest $request, BottleOpeningService $service): JsonResponse
    {
        $result = $service->open($request->user(), $request->validated('open_token'));
        $item = $result['acquired_item'];

        return response()->json([
            'acquired_item' => $item === null ? null : (new ItemResource($item))->resolve($request),
            'reaction_token' => $result['reaction_token'],
        ]);
    }

    public function react(ReactToBottleRequest $request, BottleReactionService $service): JsonResponse
    {
        $service->react($request->user(), $request->validated('reaction_token'), $request->validated('decoration_id'));

        return response()->json(['success' => true]);
    }
}
