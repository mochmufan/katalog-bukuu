<?php

use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\SyncController;
use Illuminate\Support\Facades\Route;

Route::apiResource('books', BookController::class);
Route::post('books/sync', [SyncController::class, 'sync']);
Route::get('sync-logs', [SyncController::class, 'logs']);