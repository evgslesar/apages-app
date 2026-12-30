<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\LandingRenderController;
use App\Http\Controllers\LeadController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/preview/{slug}', [LandingRenderController::class, 'preview'])
    ->middleware('auth')
    ->name('landing.preview');
Route::get('/render/{slug}', [LandingRenderController::class, 'render'])->name('landing.render');
Route::get('/thanks/{lead}', [LeadController::class, 'thanks'])->name('landing.thanks');
Route::get('/api/c/{slug}/{index}', [LandingRenderController::class, 'chunk'])->whereNumber('index')->name('landing.chunk');
