<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::view('/', 'file-operations.create')->name('file-operations.create');
