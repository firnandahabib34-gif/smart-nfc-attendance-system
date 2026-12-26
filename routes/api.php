<?php

use App\Http\Controllers\AttendanceController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1')->prefix('device/nfc')->group(function () {
    Route::get('/status', [AttendanceController::class, 'deviceStatus'])
        ->name('device.nfc.status');
    Route::post('/scan', [AttendanceController::class, 'recordDeviceNfc'])
        ->name('device.nfc.scan');
    Route::post('/enroll', [AttendanceController::class, 'registerDeviceNfc'])
        ->name('device.nfc.enroll');
});
