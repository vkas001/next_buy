<?php

// Appointments module routes — registered under module.enabled:appointments
// middleware. The module prefix (api/company/appointments) is applied by
// ModuleServiceProvider.

use Ibiz\Modules\Appointments\Http\Controllers\AppointmentController;
use Ibiz\Modules\Appointments\Http\Controllers\ApptDepartmentController;
use Ibiz\Modules\Appointments\Http\Controllers\ApptResourceController;
use Ibiz\Modules\Appointments\Http\Controllers\ApptSlotController;
use Ibiz\Modules\Appointments\Http\Controllers\ApptVisitTypeController;
use Illuminate\Support\Facades\Route;

// --- Appointments (lifecycle) -----------------------------------------------
Route::get('availability', [AppointmentController::class, 'availability'])
    ->name('appointments.availability')
    ->middleware('permission:appointment:view');

Route::get('/', [AppointmentController::class, 'index'])
    ->name('appointments.index')
    ->middleware('permission:appointment:view');
Route::post('/', [AppointmentController::class, 'store'])
    ->name('appointments.store')
    ->middleware('permission:appointment:create');
Route::get('/{id}', [AppointmentController::class, 'show'])
    ->whereNumber('id')
    ->name('appointments.show')
    ->middleware('permission:appointment:view');
Route::put('/{id}', [AppointmentController::class, 'update'])
    ->whereNumber('id')
    ->name('appointments.update')
    ->middleware('permission:appointment:edit');

Route::post('/{id}/confirm', [AppointmentController::class, 'confirm'])
    ->whereNumber('id')
    ->name('appointments.confirm')
    ->middleware('permission:appointment:edit');
Route::post('/{id}/check-in', [AppointmentController::class, 'checkIn'])
    ->whereNumber('id')
    ->name('appointments.check-in')
    ->middleware('permission:appointment:check_in');
Route::post('/{id}/start', [AppointmentController::class, 'start'])
    ->whereNumber('id')
    ->name('appointments.start')
    ->middleware('permission:appointment:check_in');
Route::post('/{id}/complete', [AppointmentController::class, 'complete'])
    ->whereNumber('id')
    ->name('appointments.complete')
    ->middleware('permission:appointment:complete');
Route::post('/{id}/cancel', [AppointmentController::class, 'cancel'])
    ->whereNumber('id')
    ->name('appointments.cancel')
    ->middleware('permission:appointment:cancel');

// --- Catalogs ----------------------------------------------------------------
Route::prefix('departments')->group(function (): void {
    Route::get('/', [ApptDepartmentController::class, 'index'])->name('appt-departments.index')->middleware('permission:appt_department:view');
    Route::post('/', [ApptDepartmentController::class, 'store'])->name('appt-departments.store')->middleware('permission:appt_department:create');
    Route::get('/{id}', [ApptDepartmentController::class, 'show'])->name('appt-departments.show')->middleware('permission:appt_department:view');
    Route::put('/{id}', [ApptDepartmentController::class, 'update'])->name('appt-departments.update')->middleware('permission:appt_department:edit');
    Route::delete('/{id}', [ApptDepartmentController::class, 'destroy'])->name('appt-departments.destroy')->middleware('permission:appt_department:delete');
});

Route::prefix('resources')->group(function (): void {
    Route::get('/', [ApptResourceController::class, 'index'])->name('appt-resources.index')->middleware('permission:appt_resource:view');
    Route::post('/', [ApptResourceController::class, 'store'])->name('appt-resources.store')->middleware('permission:appt_resource:create');
    Route::get('/{id}', [ApptResourceController::class, 'show'])->name('appt-resources.show')->middleware('permission:appt_resource:view');
    Route::put('/{id}', [ApptResourceController::class, 'update'])->name('appt-resources.update')->middleware('permission:appt_resource:edit');
    Route::delete('/{id}', [ApptResourceController::class, 'destroy'])->name('appt-resources.destroy')->middleware('permission:appt_resource:delete');
});

Route::prefix('slots')->group(function (): void {
    Route::get('/', [ApptSlotController::class, 'index'])->name('appt-slots.index')->middleware('permission:appt_slot:view');
    Route::post('/', [ApptSlotController::class, 'store'])->name('appt-slots.store')->middleware('permission:appt_slot:create');
    Route::get('/{id}', [ApptSlotController::class, 'show'])->name('appt-slots.show')->middleware('permission:appt_slot:view');
    Route::put('/{id}', [ApptSlotController::class, 'update'])->name('appt-slots.update')->middleware('permission:appt_slot:edit');
    Route::delete('/{id}', [ApptSlotController::class, 'destroy'])->name('appt-slots.destroy')->middleware('permission:appt_slot:delete');
});

Route::prefix('visit-types')->group(function (): void {
    Route::get('/', [ApptVisitTypeController::class, 'index'])->name('appt-visit-types.index')->middleware('permission:appt_visit_type:view');
    Route::post('/', [ApptVisitTypeController::class, 'store'])->name('appt-visit-types.store')->middleware('permission:appt_visit_type:create');
    Route::get('/{id}', [ApptVisitTypeController::class, 'show'])->name('appt-visit-types.show')->middleware('permission:appt_visit_type:view');
    Route::put('/{id}', [ApptVisitTypeController::class, 'update'])->name('appt-visit-types.update')->middleware('permission:appt_visit_type:edit');
    Route::delete('/{id}', [ApptVisitTypeController::class, 'destroy'])->name('appt-visit-types.destroy')->middleware('permission:appt_visit_type:delete');
});
