<?php

/* The CMS, under /admin. The public website is in routes/site.php. */

use App\Http\Controllers\CmsController;
use App\Http\Controllers\LoginController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [LoginController::class, 'show'])->name('login');
        Route::post('/login', [LoginController::class, 'store']);
    });

    Route::middleware('auth')->group(function () {
        Route::get('/', [CmsController::class, 'shell'])->name('cms');
        Route::post('/api/uploadVideo', [CmsController::class, 'video']);
        Route::post('/api/{action}', [CmsController::class, 'call'])->where('action', '[A-Za-z]+');
        Route::get('/assets/{file}', [CmsController::class, 'asset'])->where('file', '[A-Za-z0-9.\-]+');
        Route::get('/img/{id}', [CmsController::class, 'image'])->where('id', '[a-f0-9]{16}');
        Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    });
});
