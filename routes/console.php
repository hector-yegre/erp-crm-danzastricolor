<?php

use App\Console\Commands\CheckPendingFees;
use App\Console\Commands\GenerateMonthlyFees;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Ejecuta la verificación de cuotas todos los días a las 8:00 AM
// withoutOverlapping: evita ejecuciones solapadas si una corrida tarda más de lo esperado
Schedule::command(CheckPendingFees::class)->dailyAt('08:00')->withoutOverlapping();

// Genera las cuotas del mes el día 1 a las 00:05 (idempotente: re-ejecutar no duplica)
Schedule::command(GenerateMonthlyFees::class)->monthlyOn(1, '00:05')->withoutOverlapping();