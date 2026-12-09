<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class HomeController extends Controller
{
    public function sync(): JsonResponse
    {
        // Replaced by the feature implementation after the common foundation.
        return response()->json(['message' => 'Not implemented.'], 501);
    }

    public function collect(): JsonResponse
    {
        // Replaced by the feature implementation after the common foundation.
        return response()->json(['message' => 'Not implemented.'], 501);
    }
}
