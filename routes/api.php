<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PaymentController;

/*
|--------------------------------------------------------------------------
| PUBLIC API
|--------------------------------------------------------------------------
*/

// AUTH
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

// MIDTRANS WEBHOOK (WAJIB PUBLIC)
Route::post('/webhook/midtrans', [PaymentController::class, 'webhook']);

// MIDTRANS CALLBACK (PUBLIC)
Route::get('/payment/finish', [PaymentController::class, 'finish']);
Route::get('/payment/error',  [PaymentController::class, 'error']);


/*
|--------------------------------------------------------------------------
| PROTECTED API (SANCTUM)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {

    // AUTH
    Route::post('/logout', [AuthController::class, 'logout']);

    // UPDATE PROFILE
    Route::put('/user', [AuthController::class, 'update']);

    // DELETE
    Route::middleware('auth:sanctum')->delete('/user', [AuthController::class, 'delete']);

    // PAYMENT
    Route::post('/payment/{donation}', [PaymentController::class, 'store']);

    // RIWAYAT TRANSAKSI 
    Route::get('/payments', [PaymentController::class, 'history']);
});
