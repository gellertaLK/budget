<?php

use App\Http\Controllers\Settings\NotificationController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\ThresholdController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/security');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/notifications', [NotificationController::class, 'edit'])->name('notifications.edit');
    Route::patch('settings/notifications', [NotificationController::class, 'update'])->name('notifications.update');
    Route::post('settings/notifications/subscription', [NotificationController::class, 'subscribe'])->name('push-subscriptions.store');
    Route::delete('settings/notifications/subscription', [NotificationController::class, 'unsubscribe'])->name('push-subscriptions.destroy');
    Route::post('settings/notifications/test', [NotificationController::class, 'test'])->name('push-test');

    Route::get('settings/thresholds', [ThresholdController::class, 'edit'])->name('thresholds.edit');
    Route::post('settings/thresholds', [ThresholdController::class, 'store'])->name('thresholds.store');
    Route::patch('settings/thresholds/warning', [ThresholdController::class, 'warning'])->name('thresholds.warning');
    Route::put('settings/thresholds/{threshold}', [ThresholdController::class, 'update'])->name('thresholds.update');
    Route::delete('settings/thresholds/{threshold}', [ThresholdController::class, 'destroy'])->name('thresholds.destroy');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});
