<?php

use App\Http\Controllers\BookController;
use App\Http\Controllers\SyncController;
use Illuminate\Support\Facades\Route;

Route::apiResource('books', BookController::class);

Route::post('sync', [SyncController::class, 'run']);
Route::get('sync-logs', [SyncController::class, 'logs']);