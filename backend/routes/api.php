<?php

use App\Http\Controllers\Api\BottleController;
use App\Http\Controllers\Api\CsrfTokenController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\PierController;
use Illuminate\Support\Facades\Route;

// 作成: 2026-12-09 / G07。A03〜A10の共通ルート定義。
// web.phpからだけ読み込む。webのsession/CSRF、auth:web、apiプレフィックスを継承する。
Route::get('csrf-token', CsrfTokenController::class)->block();
Route::post('home/sync', [HomeController::class, 'sync'])->block();
Route::post('pier/bottles', [PierController::class, 'index'])->block();
Route::post('bottles/open', [BottleController::class, 'open'])->block();
Route::post('bottles/reactions', [BottleController::class, 'react'])->block();
Route::post('bottles', [BottleController::class, 'store'])->block();
Route::post('home/bottles/collect', [HomeController::class, 'collect'])->block();
Route::get('items', [ItemController::class, 'index'])->block();
