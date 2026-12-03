<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Actualiza curso.estado_curso con los cambios por fecha. Ver "Tareas programadas" en el README.
Schedule::command('cursos:sincronizar-estado')->dailyAt('00:10')->withoutOverlapping();
