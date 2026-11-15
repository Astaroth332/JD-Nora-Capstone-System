<?php


use App\Http\Controllers\InquiryController;
use App\Models\Service;
use Illuminate\Support\Facades\Route;

// Route::view('/', 'welcome')->name('home');

// Route::middleware(['auth', 'verified'])->group(function () {
//     Route::view('dashboard', 'dashboard')->name('dashboard');
// });

// require __DIR__.'/settings.php';

Route::get("/", function () {

    $services = Service::orderBy('service_name')->get();

    return view("index", [
        'services' => $services
    ]);
});

Route::get("/inquire/create", [InquiryController::class,"create"])->name("inquiry-form");
Route::post("/inquire", [InquiryController::class,"store"]);
