<?php

use App\Auth\AuthController;
use App\Auth\RequireActiveStaff;
use App\Customers\CustomerController;
use App\Technicians\TechnicianController;
use App\WorkOrders\WorkOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/health', static fn () => response()->json(['status' => 'ok']));
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:staff-login');

Route::pattern('customer', '[1-9][0-9]{0,17}');
Route::pattern('technician', '[1-9][0-9]{0,17}');
Route::pattern('order', '[1-9][0-9]{0,17}');

Route::middleware(['auth:sanctum', RequireActiveStaff::class])->group(function (): void {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/work-orders', [WorkOrderController::class, 'index']);
    Route::get('/work-orders/{order}', [WorkOrderController::class, 'show']);
    Route::patch('/work-orders/{order}/status', [WorkOrderController::class, 'transition']);

    Route::middleware(RequireActiveStaff::class.':dispatcher')->group(function (): void {
        Route::apiResource('customers', CustomerController::class);
        Route::apiResource('technicians', TechnicianController::class);
        Route::post('/work-orders', [WorkOrderController::class, 'store']);
        Route::patch('/work-orders/{order}', [WorkOrderController::class, 'update']);
        Route::put('/work-orders/{order}/assignment', [WorkOrderController::class, 'assign']);
    });
});
