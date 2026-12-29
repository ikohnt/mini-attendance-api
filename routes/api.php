<?php

use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CorrectionController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn']);
    Route::get('/attendance/me', [AttendanceController::class, 'me']);

    Route::post('/corrections', [CorrectionController::class, 'store'])
        ->middleware('throttle:corrections');
    Route::post('/corrections/{correction}/approve', [CorrectionController::class, 'approve']);
    Route::post('/corrections/{correction}/reject', [CorrectionController::class, 'reject']);
});
