<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PierBottleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PierController extends Controller
{
    public function index(Request $request, PierBottleService $service): JsonResponse
    {
        return response()->json(['bottles' => $service->list($request->user())]);
    }
}
