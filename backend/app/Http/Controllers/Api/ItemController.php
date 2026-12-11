<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ItemResource;
use App\Services\ItemListService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ItemController extends Controller
{
    public function index(Request $request, ItemListService $items): JsonResponse
    {
        $owned = $items->forUser($request->user());

        return response()->json([
            'decorations' => ItemResource::collection($owned->where('type', 'decoration')->values())->resolve($request),
            'ribbons' => ItemResource::collection($owned->where('type', 'ribbon')->values())->resolve($request),
        ]);
    }
}
