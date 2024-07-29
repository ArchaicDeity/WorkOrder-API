<?php

use App\Auth\AuthController;
use App\Auth\RequireActiveStaff;
use Illuminate\Support\Facades\Route;

Route::get('/health', static fn () => response()->json(['status' => 'ok']));
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:staff-login');

Route::middleware(['auth:sanctum', RequireActiveStaff::class])->group(function (): void {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
});
