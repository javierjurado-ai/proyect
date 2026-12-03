<?php

namespace App\Console\Commands;

use App\Models\Curso;
use Illuminate\Console\Command;

class SincronizarEstadoCursos extends Command
{
    protected $signature = 'cursos:sincronizar-estado';

    protected $description = 'Guarda en curso.estado_curso el estado calculado de cada curso (cambios por fecha y cursos sin estado)';

    public function handle(): int
    {
        $revisados = 0;
        $actualizados = 0;

        Curso::query()->chunkById(200, function ($cursos) use (&$revisados, &$actualizados) {
            foreach ($cursos as $curso) {
                $revisados++;

                if ($curso->estado_curso === $curso->estado()) {
                    continue;
                }

                // Curso::booted() rellena estado_curso al guardar.
                // Sin timestamps, para no cambiar updated_at por un ajuste automático.
                $curso->timestamps = false;
                $curso->save();
                $actualizados++;
            }
        });

        $this->info("Cursos revisados: {$revisados}. Actualizados: {$actualizados}.");

        return self::SUCCESS;
    }
}