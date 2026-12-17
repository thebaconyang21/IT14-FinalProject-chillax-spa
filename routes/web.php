<?php

use App\Http\Controllers\AddonController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\TherapistController;
use App\Http\Controllers\TherapistPortalController;
use App\Http\Controllers\TherapistRecurringAvailabilityController;
use App\Http\Controllers\TherapistScheduleCalendarController;
use App\Http\Controllers\TherapistScheduleController;
use App\Http\Controllers\TherapistScheduleRequestController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth')->post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware(['auth', 'role:therapist'])->group(function (): void {
    Route::get('/therapist/portal', [TherapistPortalController::class, 'index'])->name('therapist.portal');
    Route::get('/therapist/commissions', [TherapistPortalController::class, 'commissions'])->name('therapist.commissions');
    Route::put('/therapist/portal/schedules/{schedule}', [TherapistPortalController::class, 'updateSchedule'])
        ->name('therapist.portal.schedules.update');
    Route::delete('/therapist/portal/schedules/{schedule}', [TherapistPortalController::class, 'destroySchedule'])
        ->name('therapist.portal.schedules.destroy');
    Route::patch('/therapist/portal/availability', [TherapistPortalController::class, 'updateAvailability'])
        ->name('therapist.portal.availability');
    Route::post('/therapist/portal/schedule-requests', [TherapistScheduleRequestController::class, 'store'])
        ->name('therapist.portal.schedule-requests.store');
    Route::delete('/therapist/portal/schedule-requests/{scheduleRequest}', [TherapistScheduleRequestController::class, 'cancel'])
        ->name('therapist.portal.schedule-requests.cancel');
    Route::post('/therapist/portal/schedules', [TherapistPortalController::class, 'storeSchedule'])
        ->name('therapist.portal.schedules.store');
    Route::patch('/therapist/portal/schedules/{schedule}/availability', [TherapistPortalController::class, 'updateScheduleAvailability'])
        ->name('therapist.portal.schedules.availability');
    Route::delete('/therapist/portal/schedules/{schedule}/availability', [TherapistPortalController::class, 'resetScheduleAvailability'])
        ->name('therapist.portal.schedules.availability.reset');
    Route::post('/therapist/portal/recurring-availability', [TherapistRecurringAvailabilityController::class, 'store'])
        ->name('therapist.portal.recurring-availability.store');
    Route::delete('/therapist/portal/recurring-availability/{recurringAvailability}', [TherapistRecurringAvailabilityController::class, 'destroy'])
        ->name('therapist.portal.recurring-availability.destroy');
    Route::patch('/therapist/portal/appointments/{appointment}/status', [TherapistPortalController::class, 'updateStatus'])
        ->name('therapist.portal.appointments.status');
    Route::patch('/therapist/portal/appointments/{appointment}/end-early', [TherapistPortalController::class, 'endEarly'])
        ->name('therapist.portal.appointments.end-early');
});

Route::middleware(['auth', 'role:admin'])->group(function (): void {
    Route::get('/customers/import', [CustomerController::class, 'importForm'])->name('customers.import.form');
    Route::post('/customers/import', [CustomerController::class, 'import'])->name('customers.import');
    Route::get('/customers/import/template', [CustomerController::class, 'template'])->name('customers.import.template');
});

Route::middleware(['auth', 'role:admin,cashier'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/appointments', [AppointmentController::class, 'index'])->name('appointments');
    Route::get('/appointments/available-therapists', [AppointmentController::class, 'availableTherapists'])->name('appointments.available-therapists');
    Route::get('/appointments/therapist-availability', [AppointmentController::class, 'therapistAvailability'])->name('appointments.therapist-availability');
    Route::post('/appointments', [AppointmentController::class, 'store'])->name('appointments.store');
    Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])->name('appointments.show');
    Route::put('/appointments/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
    Route::patch('/appointments/{appointment}/status', [AppointmentController::class, 'updateStatus'])->name('appointments.status');
    Route::patch('/appointments/{appointment}/end-early', [AppointmentController::class, 'endEarly'])->name('appointments.end-early');
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('/customers/search', [CustomerController::class, 'search'])->name('customers.search');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
    Route::get('/pos', [PosController::class, 'index'])->name('pos');
    Route::post('/pos', [PosController::class, 'store'])->name('pos.store');
    Route::get('/pos/receipt/{transaction}', [PosController::class, 'receipt'])->name('pos.receipt');
    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions');
    Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
});

Route::middleware(['auth', 'role:admin'])->group(function (): void {
    Route::get('/reports', [ReportController::class, 'index'])->name('reports');
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/therapists', [TherapistController::class, 'index'])->name('therapists');
    Route::get('/therapist-schedule-calendar', [TherapistScheduleCalendarController::class, 'index'])->name('therapist-schedule-calendar');
    Route::post('/therapists', [TherapistController::class, 'store'])->name('therapists.store');
    Route::get('/therapists/{therapist}', [TherapistController::class, 'show'])->name('therapists.show');
    Route::put('/therapists/{therapist}', [TherapistController::class, 'update'])->name('therapists.update');
    Route::patch('/therapists/{therapist}/toggle', [TherapistController::class, 'toggle'])->name('therapists.toggle');
    Route::delete('/therapists/{therapist}', [TherapistController::class, 'destroy'])->name('therapists.destroy');
    Route::post('/therapist-schedules', [TherapistScheduleController::class, 'store'])->name('therapist-schedules.store');
    Route::put('/therapist-schedules/{schedule}', [TherapistScheduleController::class, 'update'])->name('therapist-schedules.update');
    Route::delete('/therapist-schedules/{schedule}', [TherapistScheduleController::class, 'destroy'])->name('therapist-schedules.destroy');
    Route::post('/therapist-schedules/rotation', [TherapistScheduleController::class, 'generateRotation'])->name('therapist-schedules.rotation');
    Route::patch('/therapist-schedules/{schedule}/publish', [TherapistScheduleController::class, 'publish'])->name('therapist-schedules.publish');
    Route::patch('/therapist-schedule-requests/{scheduleRequest}/review', [TherapistScheduleRequestController::class, 'review'])
        ->name('therapist-schedule-requests.review');
    Route::get('/services', [ServiceController::class, 'index'])->name('services');
    Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
    Route::put('/services/{service}', [ServiceController::class, 'update'])->name('services.update');
    Route::patch('/services/{service}/toggle', [ServiceController::class, 'toggle'])->name('services.toggle');
    Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');
    Route::post('/addons', [AddonController::class, 'store'])->name('addons.store');
    Route::put('/addons/{addon}', [AddonController::class, 'update'])->name('addons.update');
    Route::patch('/addons/{addon}/toggle', [AddonController::class, 'toggle'])->name('addons.toggle');
    Route::delete('/addons/{addon}', [AddonController::class, 'destroy'])->name('addons.destroy');
    Route::get('/users', [UserController::class, 'index'])->name('users');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
});
