<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FrontDeskController;
use App\Http\Controllers\Api\GuestController;
use App\Http\Controllers\Api\HotelProfileController;
use App\Http\Controllers\Api\HousekeepingController;
use App\Http\Controllers\Api\InquiryController;
use App\Http\Controllers\Api\MaintenanceController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PublicBrandingController;
use App\Http\Controllers\Api\PublicInquiryController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\RoomTypeController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\StaffProfileController;
use App\Http\Controllers\Api\UserController;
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
})->middleware('throttle:health');

Route::prefix('public')->name('api.public.')->group(function (): void {
    Route::post('/inquiries', [PublicInquiryController::class, 'store'])
        ->middleware('throttle:public-inquiries')
        ->name('inquiries.store');

    Route::get('/branding', [PublicBrandingController::class, 'show'])
        ->middleware('throttle:public-branding')
        ->name('branding.show');

    Route::get('/media/{category}/{filename}', [PublicBrandingController::class, 'media'])
        ->where([
            'category' => 'branding|avatars',
            'filename' => '[A-Za-z0-9_-]+\.(png|jpg|webp)',
        ])
        ->name('media.show');
});

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('api.auth.login');

    Route::post('/forgot-password', [PasswordResetController::class, 'forgotPassword'])
        ->middleware('throttle:password-reset')
        ->name('api.auth.forgot-password');

    Route::post('/reset-password', [PasswordResetController::class, 'resetPassword'])
        ->middleware('throttle:password-reset')
        ->name('api.auth.reset-password');

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])
            ->name('api.auth.me');
        Route::post('/password', [PasswordResetController::class, 'changePassword'])
            ->name('api.auth.password.update');
    });

    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware('auth:sanctum')
        ->name('api.auth.logout');
});

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::prefix('users')->name('api.users.')->group(function (): void {
        Route::post('/', [UserController::class, 'store'])
            ->middleware('permission:users.create')
            ->name('store');
    });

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

    Route::prefix('guests')->name('api.guests.')->group(function (): void {
        Route::get('/', [GuestController::class, 'index'])
            ->middleware('permission:guests.view')
            ->name('index');
        Route::post('/', [GuestController::class, 'store'])
            ->middleware('permission:guests.create')
            ->name('store');
        Route::get('/{guest}', [GuestController::class, 'show'])
            ->middleware('permission:guests.view')
            ->name('show');
        Route::match(['put', 'patch'], '/{guest}', [GuestController::class, 'update'])
            ->middleware('permission:guests.update')
            ->name('update');
        Route::delete('/{guest}', [GuestController::class, 'destroy'])
            ->middleware('permission:guests.delete')
            ->name('destroy');
    });

    Route::prefix('reservations')->name('api.reservations.')->group(function (): void {
        Route::get('/availability', [ReservationController::class, 'availability'])
            ->middleware('permission:reservations.view')
            ->name('availability');
        Route::get('/', [ReservationController::class, 'index'])
            ->middleware('permission:reservations.view')
            ->name('index');
        Route::post('/', [ReservationController::class, 'store'])
            ->middleware('permission:reservations.create')
            ->name('store');
        Route::get('/{reservation}', [ReservationController::class, 'show'])
            ->middleware('permission:reservations.view')
            ->name('show');
        Route::match(['put', 'patch'], '/{reservation}', [ReservationController::class, 'update'])
            ->middleware('permission:reservations.update')
            ->name('update');
        Route::post('/{reservation}/cancel', [ReservationController::class, 'cancel'])
            ->middleware('permission:reservations.cancel')
            ->name('cancel');
        Route::post('/{reservation}/assign-rooms', [FrontDeskController::class, 'assignRooms'])
            ->middleware('permission:front_desk.check_in')
            ->name('assign-rooms');
        Route::post('/{reservation}/check-in', [FrontDeskController::class, 'checkIn'])
            ->middleware('permission:front_desk.check_in')
            ->name('check-in');
        Route::post('/{reservation}/check-out', [FrontDeskController::class, 'checkOut'])
            ->middleware('permission:front_desk.check_out')
            ->name('check-out');
        Route::get('/{reservation}/payments', [PaymentController::class, 'reservationPayments'])
            ->middleware('permission:payments.view')
            ->name('payments.index');
        Route::post('/{reservation}/payments', [PaymentController::class, 'store'])
            ->middleware('permission:payments.record')
            ->name('payments.store');
    });

    Route::prefix('inquiries')->name('api.inquiries.')->group(function (): void {
        Route::get('/', [InquiryController::class, 'index'])
            ->middleware('permission:inquiries.view')
            ->name('index');
        Route::get('/{inquiry}', [InquiryController::class, 'show'])
            ->middleware('permission:inquiries.view')
            ->name('show');
        Route::match(['put', 'patch'], '/{inquiry}', [InquiryController::class, 'update'])
            ->middleware('permission:inquiries.update')
            ->name('update');
    });

    Route::prefix('front-desk')->name('api.front-desk.')->group(function (): void {
        Route::get('/arrivals', [FrontDeskController::class, 'arrivals'])
            ->middleware('permission:reservations.view')
            ->name('arrivals');
        Route::get('/in-house', [FrontDeskController::class, 'inHouse'])
            ->middleware('permission:reservations.view')
            ->name('in-house');
        Route::get('/departures', [FrontDeskController::class, 'departures'])
            ->middleware('permission:reservations.view')
            ->name('departures');
    });

    Route::prefix('payments')->name('api.payments.')->group(function (): void {
        Route::get('/', [PaymentController::class, 'index'])
            ->middleware('permission:payments.view')
            ->name('index');
        Route::get('/{payment}', [PaymentController::class, 'show'])
            ->middleware('permission:payments.view')
            ->name('show');
        Route::post('/{payment}/refund', [PaymentController::class, 'refund'])
            ->middleware('permission:payments.refund')
            ->name('refund');
        Route::post('/{payment}/void', [PaymentController::class, 'void'])
            ->middleware('permission:payments.void')
            ->name('void');
    });

    Route::prefix('housekeeping-tasks')->name('api.housekeeping-tasks.')->group(function (): void {
        Route::get('/', [HousekeepingController::class, 'index'])
            ->middleware('permission:housekeeping.view')
            ->name('index');
        Route::post('/', [HousekeepingController::class, 'store'])
            ->middleware('permission:housekeeping.create')
            ->name('store');
        Route::get('/{housekeepingTask}', [HousekeepingController::class, 'show'])
            ->middleware('permission:housekeeping.view')
            ->name('show');
        Route::post('/{housekeepingTask}/assign', [HousekeepingController::class, 'assign'])
            ->middleware('permission:housekeeping.assign')
            ->name('assign');
        Route::post('/{housekeepingTask}/start', [HousekeepingController::class, 'start'])
            ->middleware('permission:housekeeping.update_status')
            ->name('start');
        Route::post('/{housekeepingTask}/report-completion', [HousekeepingController::class, 'reportCompletion'])
            ->middleware('permission:housekeeping.update_status')
            ->name('report-completion');
        Route::post('/{housekeepingTask}/confirm-readiness', [HousekeepingController::class, 'confirmReadiness'])
            ->middleware('permission:housekeeping.confirm_readiness')
            ->name('confirm-readiness');
        Route::patch('/{housekeepingTask}/status', [HousekeepingController::class, 'updateStatus'])
            ->middleware('permission:housekeeping.update_status')
            ->name('update-status');
        Route::post('/{housekeepingTask}/cancel', [HousekeepingController::class, 'cancel'])
            ->middleware('permission:housekeeping.cancel')
            ->name('cancel');
        Route::delete('/{housekeepingTask}', [HousekeepingController::class, 'destroy'])
            ->middleware('permission:housekeeping.delete')
            ->name('destroy');
    });

    Route::prefix('maintenance-requests')->name('api.maintenance-requests.')->group(function (): void {
        Route::get('/', [MaintenanceController::class, 'index'])
            ->middleware('permission:maintenance.view')
            ->name('index');
        Route::post('/', [MaintenanceController::class, 'store'])
            ->middleware('permission:maintenance.create')
            ->name('store');
        Route::get('/{maintenanceRequest}', [MaintenanceController::class, 'show'])
            ->middleware('permission:maintenance.view')
            ->name('show');
        Route::post('/{maintenanceRequest}/assign', [MaintenanceController::class, 'assign'])
            ->middleware('permission:maintenance.assign')
            ->name('assign');
        Route::post('/{maintenanceRequest}/start', [MaintenanceController::class, 'start'])
            ->middleware('permission:maintenance.update_status')
            ->name('start');
        Route::post('/{maintenanceRequest}/report-completion', [MaintenanceController::class, 'reportCompletion'])
            ->middleware('permission:maintenance.update_status')
            ->name('report-completion');
        Route::post('/{maintenanceRequest}/verify-close', [MaintenanceController::class, 'verifyClose'])
            ->middleware('permission:maintenance.verify_close')
            ->name('verify-close');
        Route::patch('/{maintenanceRequest}/status', [MaintenanceController::class, 'updateStatus'])
            ->middleware('permission:maintenance.update_status')
            ->name('update-status');
        Route::post('/{maintenanceRequest}/cancel', [MaintenanceController::class, 'cancel'])
            ->middleware('permission:maintenance.cancel')
            ->name('cancel');
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('api.dashboard.index');

    Route::prefix('reports')->name('api.reports.')->group(function (): void {
        Route::get('/reservations', [ReportController::class, 'reservations'])
            ->middleware('permission:reports.view')
            ->name('reservations');
        Route::get('/revenue', [ReportController::class, 'revenue'])
            ->middleware('permission:reports.view')
            ->name('revenue');
        Route::get('/occupancy', [ReportController::class, 'occupancy'])
            ->middleware('permission:reports.view')
            ->name('occupancy');
        Route::get('/guests', [ReportController::class, 'guests'])
            ->middleware('permission:reports.view')
            ->name('guests');
        Route::get('/{category}/export', [ReportController::class, 'export'])
            ->middleware(['permission:reports.export', 'throttle:report-exports'])
            ->name('export');
    });

    Route::prefix('account')->name('api.account.')->group(function (): void {
        Route::get('/profile', [AccountController::class, 'show'])
            ->name('profile.show');
        Route::patch('/profile', [AccountController::class, 'update'])
            ->name('profile.update');
        Route::post('/avatar', [AccountController::class, 'uploadAvatar'])
            ->name('avatar.upload');
        Route::delete('/avatar', [AccountController::class, 'removeAvatar'])
            ->name('avatar.remove');
    });

    Route::prefix('hotel-profile')->name('api.hotel-profile.')->group(function (): void {
        Route::get('/', [HotelProfileController::class, 'show'])
            ->name('show');
        Route::patch('/', [HotelProfileController::class, 'update'])
            ->middleware('permission:settings.update')
            ->name('update');
        Route::post('/logo', [HotelProfileController::class, 'uploadLogo'])
            ->middleware('permission:settings.update')
            ->name('logo.upload');
        Route::delete('/logo', [HotelProfileController::class, 'removeLogo'])
            ->middleware('permission:settings.update')
            ->name('logo.remove');
    });

    Route::prefix('settings')->name('api.settings.')->group(function (): void {
        Route::get('/', [SettingController::class, 'index'])
            ->middleware('permission:settings.view')
            ->name('index');
        Route::patch('/{group}', [SettingController::class, 'update'])
            ->middleware('permission:settings.update')
            ->name('update');
    });

    Route::prefix('audit-logs')->name('api.audit-logs.')->group(function (): void {
        Route::get('/', [AuditLogController::class, 'index'])
            ->middleware('permission:activity_logs.view')
            ->name('index');
        Route::get('/{activityLog}', [AuditLogController::class, 'show'])
            ->middleware('permission:activity_logs.view')
            ->name('show');
    });
});
