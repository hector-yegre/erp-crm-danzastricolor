<?php

use Illuminate\Support\Facades\Route;
use App\Filament\Pages\Auth\SetPassword;

// Unificamos el GET y POST en el componente de Filament
Route::get('/set-password/{user}', SetPassword::class)
    ->name('password.set')
    ->middleware('signed');