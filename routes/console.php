<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Actualiza curso.estado_curso a medianoche y cada hora en horario laboral (08:00 a 18:00).
Schedule::command('cursos:sincronizar-estado')
    ->hourly()
    ->between('08:00', '18:00')
    ->withoutOverlapping();

Schedule::command('cursos:sincronizar-estado')
    ->dailyAt('00:10')
    ->withoutOverlapping();
