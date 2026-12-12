<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\RoomTypeController;
use App\Http\Controllers\Api\StaffProfileController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

Route::get('/health', function (): JsonResponse {
    try {
        DB::connection()->getPdo();

        return response()->json([
            'status' => 'ok',
            'service' => 'resotel-api',
            'database' => 'connected',
        ]);
    } catch (Throwable) {
        return response()->json([
            'status' => 'error',
            'service' => 'resotel-api',
            'database' => 'disconnected',
        ], Response::HTTP_SERVICE_UNAVAILABLE);
    }
});

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('api.auth.login');

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])
            ->name('api.auth.me');
    });

    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware('auth:sanctum')
        ->name('api.auth.logout');
});

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::prefix('staff-profiles')->name('api.staff-profiles.')->group(function (): void {
        Route::get('/', [StaffProfileController::class, 'index'])
            ->middleware('permission:staff_profiles.view')
            ->name('index');
        Route::post('/', [StaffProfileController::class, 'store'])
            ->middleware('permission:staff_profiles.manage')
            ->name('store');
        Route::get('/{staffProfile}', [StaffProfileController::class, 'show'])
            ->middleware('permission:staff_profiles.view')
            ->name('show');
        Route::match(['put', 'patch'], '/{staffProfile}', [StaffProfileController::class, 'update'])
            ->middleware('permission:staff_profiles.manage')
            ->name('update');
        Route::delete('/{staffProfile}', [StaffProfileController::class, 'destroy'])
            ->middleware('permission:staff_profiles.manage')
            ->name('destroy');
    });

    Route::prefix('room-types')->name('api.room-types.')->group(function (): void {
        Route::get('/', [RoomTypeController::class, 'index'])
            ->middleware('permission:room_types.view')
            ->name('index');
        Route::post('/', [RoomTypeController::class, 'store'])
            ->middleware('permission:room_types.manage')
            ->name('store');
        Route::get('/{roomType}', [RoomTypeController::class, 'show'])
            ->middleware('permission:room_types.view')
            ->name('show');
        Route::match(['put', 'patch'], '/{roomType}', [RoomTypeController::class, 'update'])
            ->middleware('permission:room_types.manage')
            ->name('update');
        Route::delete('/{roomType}', [RoomTypeController::class, 'destroy'])
            ->middleware('permission:room_types.manage')
            ->name('destroy');
    });

    Route::prefix('rooms')->name('api.rooms.')->group(function (): void {
        Route::get('/', [RoomController::class, 'index'])
            ->middleware('permission:rooms.view')
            ->name('index');
        Route::post('/', [RoomController::class, 'store'])
            ->middleware('permission:rooms.manage')
            ->name('store');
        Route::get('/{room}', [RoomController::class, 'show'])
            ->middleware('permission:rooms.view')
            ->name('show');
        Route::match(['put', 'patch'], '/{room}', [RoomController::class, 'update'])
            ->middleware('permission:rooms.manage')
            ->name('update');
        Route::patch('/{room}/status', [RoomController::class, 'updateStatus'])
            ->middleware('permission:rooms.update_status')
            ->name('update-status');
        Route::get('/{room}/status-logs', [RoomController::class, 'statusLogs'])
            ->middleware('permission:rooms.view')
            ->name('status-logs');
        Route::delete('/{room}', [RoomController::class, 'destroy'])
            ->middleware('permission:rooms.manage')
            ->name('destroy');
    });
});
