<?php

use Illuminate\Support\Facades\Route;
use App\Filament\Pages\Auth\SetPassword;

// Unificamos el GET y POST en el componente de Filament
// Firma RELATIVA: valida path+query sin importar host/puerto/esquema,
// evita 403 "Invalid signature" al abrir el enlace desde otro dominio o puerto
Route::get('/set-password/{user}', SetPassword::class)
    ->name('password.set')
    ->middleware('signed:relative');