<?php

/* The public website, at the same addresses as before. No session and no cookies: see bootstrap/app.php. */

use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/work.html', [SiteController::class, 'works'])->name('works');
Route::get('/works/{slug}.html', [SiteController::class, 'work'])->where('slug', '[a-z0-9-]+')->name('work');
Route::get('/privacy.html', [SiteController::class, 'legal'])->defaults('page', 'privacy')->name('privacy');
Route::get('/terms.html', [SiteController::class, 'legal'])->defaults('page', 'terms')->name('terms');
Route::get('/index.html', fn () => redirect('/', 301));
