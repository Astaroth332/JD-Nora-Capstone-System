<?php

use App\Http\Controllers\InquiryController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\StaffRegistrationController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ServiceController::class, 'home'])->name('home');
Route::get('/services', [ServiceController::class, 'index'])->name('services.index');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

// Route::livewire('/todos', 'pages::todos')->name('todos')->middleware('auth');
Route::middleware(['auth', 'can:register-staff'])->group(function () {
    Route::get('/register', [StaffRegistrationController::class, 'create'])->name('register');
    Route::post('/register', [StaffRegistrationController::class, 'store'])->name('register.store');
});

Route::livewire('/users', 'pages::users')
    ->name('users')
    ->middleware(['auth', 'can:manage-users']);

Route::livewire('/appointments', 'pages::appointments')
    ->name('appointments')
    ->middleware(['auth', 'can:manage-appointments']);

Route::livewire('/tasks', 'pages::tasks')
    ->name('tasks')
    ->middleware(['auth', 'verified', 'can:manage-staff-tasks']);

Route::livewire('/suppliers', 'pages::suppliers')
    ->name('suppliers')
    ->middleware(['auth', 'can:manage-suppliers']);

Route::livewire('/products', 'pages::products')
    ->name('products')
    ->middleware(['auth', 'can:manage-products']);

Route::get('/inquire/create', [InquiryController::class, 'create'])->name('inquiry-form');
Route::post('/inquire', [InquiryController::class, 'store']);

Route::match(['get', 'post'], '/inquiry/{inquiry}/reschedule', [InquiryController::class, 'reschedule'])
    ->name('inquiry.reschedule')
    ->middleware('signed');

Route::livewire('/inquiry/{inquiry}/manage', 'pages::client.manage-inquiry')
    ->name('client.inquiry.manage')
    ->middleware('signed');

Route::livewire('/appointment/{appointment}/reminder', 'pages::client.appointment-reminder')
    ->name('client.appointment.reminder')
    ->middleware('signed');
