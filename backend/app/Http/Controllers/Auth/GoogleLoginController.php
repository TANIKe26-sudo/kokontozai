<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class GoogleLoginController extends Controller
{
    public function redirect(): JsonResponse
    {
        // Replaced by the feature implementation after the common foundation.
        return response()->json(['message' => 'Not implemented.'], 501);
    }

    public function callback(): JsonResponse
    {
        // Replaced by the feature implementation after the common foundation.
        return response()->json(['message' => 'Not implemented.'], 501);
    }
}
