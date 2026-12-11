<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CollectBottleRequest;
use App\Http\Requests\SyncHomeRequest;
use App\Services\BottleCollectionService;
use App\Services\HomeSyncService;
use Illuminate\Http\JsonResponse;

class HomeController extends Controller
{
    public function sync(SyncHomeRequest $request, HomeSyncService $service): JsonResponse
    {
        return response()->json($service->sync($request->user(), $request->validated('categories')));
    }

    public function collect(CollectBottleRequest $request, BottleCollectionService $service): JsonResponse
    {
        $service->collect($request->user(), $request->validated('collect_token'));

        return response()->json(['success' => true]);
    }
}
