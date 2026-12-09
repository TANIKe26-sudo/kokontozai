<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class PierController extends Controller
{
    public function index(): JsonResponse
    {
        // Replaced by the feature implementation after the common foundation.
        return response()->json(['message' => 'Not implemented.'], 501);
    }
}
