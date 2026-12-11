<?php

use App\Http\Controllers\Auth\GoogleLoginController;
use Illuminate\Support\Facades\Route;

Route::get('/api/health', function () {
    return response()->json(['status' => 'ok']);
})->withoutMiddleware('web');

Route::get('/auth/google/redirect', [GoogleLoginController::class, 'redirect'])->block();
Route::get('/auth/google/callback', [GoogleLoginController::class, 'callback'])->block();

Route::prefix('api')->middleware('auth:web')->group(base_path('routes/api.php'));
