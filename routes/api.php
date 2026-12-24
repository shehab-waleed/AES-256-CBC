<?php

declare(strict_types=1);

use App\Http\Controllers\DownloadFileOperationController;
use App\Http\Controllers\StoreFileOperationController;
use App\Http\Controllers\StreamFileOperationEventsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/file-operations', StoreFileOperationController::class)
        ->name('file-operations.store');

    Route::get('/file-operations/{fileOperation}/events', StreamFileOperationEventsController::class)
        ->name('file-operations.events');

    Route::get('/file-operations/{fileOperation}/download', DownloadFileOperationController::class)
        ->name('file-operations.download');
});
