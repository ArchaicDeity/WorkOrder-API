<?php

use App\Auth\AuthController;
use App\Auth\RequireActiveStaff;
use App\Customers\CustomerController;
use App\Technicians\TechnicianController;
use Illuminate\Support\Facades\Route;

Route::get('/health', static fn () => response()->json(['status' => 'ok']));
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:staff-login');
Route::pattern('customer', '[1-9][0-9]{0,17}');
Route::pattern('technician', '[1-9][0-9]{0,17}');

Route::middleware(['auth:sanctum', RequireActiveStaff::class])->group(function (): void {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::middleware(RequireActiveStaff::class.':dispatcher')->group(function (): void {
        Route::apiResource('customers', CustomerController::class);
        Route::apiResource('technicians', TechnicianController::class);
    });
});
