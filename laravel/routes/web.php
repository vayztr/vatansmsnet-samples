<?php

use App\Http\Controllers\OtpController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// OTP: IP başına dakikada 5 istek (throttle). Numara başına bekleme süresi OtpService içinde.
Route::middleware('throttle:5,1')->group(function () {
    Route::post('/otp/send', [OtpController::class, 'send']);
    Route::post('/otp/verify', [OtpController::class, 'verify']);
});
