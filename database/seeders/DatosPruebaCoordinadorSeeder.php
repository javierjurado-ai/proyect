<?php

namespace Database\Seeders;

use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\CursoAsistencia;
use App\Services\AsistenciaService;
use Database\Seeders\Concerns\AyudasSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Datos para ver funcionando la parte del coordinador: comunicaciones FUNDAE pendientes y enviadas,
 * asistencia (con algún alumno por debajo del 75 % y sesiones sin pasar lista), grupos cerrados
 * con diplomas y cuestionarios a medias, un curso pendiente de cierre y documentos del expediente.
 *
 *   php artisan db:seed --class=DatosPruebaCoordinadorSeeder
 *
 * Antes hay que ejecutar en MySQL database/sql/2026_12_01_coordinador.sql.
 * Se puede ejecutar varias veces: si ya hay asistencia registrada, no hace nada.
 */
class DatosPruebaCoordinadorSeeder extends Seeder
{
    use AyudasSeeder;

    public function run(): void
    {
        if (! Schema::hasTable('curso_asistencia') || ! Schema::hasColumn('curso', 'cerrado_at')) {
            throw new RuntimeException('Antes ejecuta en MySQL database/sql/2026_12_01_coordinador.sql');
        }
        if (CursoAsistencia::exists()) {
            $this->command?->warn('Ya hay asistencia registrada: no se repiten los datos de prueba del coordinador.');

            return;
        }

        $coordinador = $this->personaId(PersonaSeeder::PERSONAL['coordinador'][5]);
        $hoy = $this->hoy();

        DB::transaction(function () use ($coordinador, $hoy) {
            $cursos = Curso::with(['alumnos', 'comunicacionesFundae'])->orderBy('fecha_inicio')->get();

            // 1. Grupo de cotización: todos menos dos alumnos de un curso que empieza pronto (para ver el aviso)
            $proximo = $cursos->first(fn ($c) => $c->fecha_inicio->gt($hoy) && $c->alumnos->count() >= 2);
            foreach ($cursos as $c) {
                foreach ($c->alumnos as $i => $a) {
                    $sinDato = $proximo && $c->id === $proximo->id && $i < 2;
                    $a->update(['grupo_cotizacion' => $sinDato ? null : [5, 7, 8, 9, 3, 10][$a->id % 6]]);
                }
            }

            // 2. Inicio pendiente en los cursos futuros que no lo tienen
            foreach ($cursos as $c) {
                if ($c->fecha_inicio->gt($hoy) && ! $c->comunicacionesFundae->contains(fn ($x) => $x->tipo?->value === 'INICIO')) {
                    $c->comunicacionesFundae()->create(['tipo' => 'INICIO', 'fecha_limite' => $c->fecha_inicio->copy()->subDays(2)->toDateString()]);
                }
            }

            // 3. Asistencia de las sesiones pasadas (el último alumno de cada curso falta a muchas)
            $empezados = $cursos->filter(fn ($c) => $c->fecha_inicio->lte($hoy) && $c->alumnos->isNotEmpty());
            $sinListaCurso = $empezados->first(fn ($c) => $c->fecha_fin->gte($hoy) && $c->modalidad?->value === 'PRESENCIAL');
            foreach ($empezados as $c) {
                $sesiones = $c->calendario()->whereDate('fecha', '<=', $hoy)->orderBy('fecha')->get();
                // En un curso en marcha se deja la última sesión sin pasar lista
                if ($sinListaCurso && $c->id === $sinListaCurso->id && $sesiones->count() > 1) {
                    $sesiones->pop();
                }
                $ultimo = $c->alumnos->sortBy('id')->last();
                foreach ($sesiones as $n => $s) {
                    foreach ($c->alumnos as $a) {
                        $falta = $a->id === $ultimo->id ? $n % 5 < 2 : ($a->id + $n) % 31 === 0;
                        CursoAsistencia::create([
                            'curso_calendario_id' => $s->id, 'curso_alumno_id' => $a->id, 'asiste' => ! $falta,
                            'horas' => ! $falta && ($a->id + $n) % 11 === 0 ? max(1, $s->horas() - 1) : null,
                            'observaciones' => ! $falta && ($a->id + $n) % 11 === 0 ? 'Llegó una hora tarde' : null,
                        ]);
                    }
                }
                // Teleformación: actividades y horas de conexión de la plataforma
                if ($c->modalidad?->value !== 'PRESENCIAL') {
                    foreach ($c->alumnos as $a) {
                        $horasTele = (float) $c->horas_teleformacion;
                        $malo = $a->id === $ultimo->id;
                        $a->update([
                            'porcentaje_actividades'   => $malo ? 55 : 80 + ($a->id % 20),
                            'horas_conexion'           => round($horasTele * ($malo ? 0.6 : 0.8 + ($a->id % 20) / 100), 2),
                            'porcentaje_teleformacion' => $malo ? 55 : 80 + ($a->id % 20),
                        ]);
                    }
                }
            }

            // 4. Cursos terminados: los que ya tienen la finalización comunicada quedan cerrados;
            //    el más reciente se deja pendiente de cierre (se borra su finalización)
            $terminados = $cursos->filter(fn ($c) => $c->fecha_fin->lt($hoy));
            $pendienteCierre = $terminados->last();
            if ($pendienteCierre) {
                $pendienteCierre->comunicacionesFundae()->where('tipo', 'FINALIZACION')->delete();
            }
            $asistencia = app(AsistenciaService::class);
            foreach ($terminados as $k => $c) {
                if ($pendienteCierre && $c->id === $pendienteCierre->id) {
                    continue;
                }
                $res = $asistencia->resumen($c);
                foreach ($res['alumnos'] as $id => $fila) {
                    CursoAlumno::where('id', $id)->update([
                        'finalizado' => $fila['llega'] ? 'SI' : 'NO',
                        'apto'       => $fila['llega'] ? ($id % 9 === 0 ? 'NO' : 'SI') : null,
                        'diploma'    => $fila['llega'] ? 'SI' : 'NO',
                    ]);
                }
                $c->update(['cerrado_at' => $c->fecha_fin->copy()->addDays(5)]);
                if (! $c->comunicacionesFundae()->where('tipo', 'FINALIZACION')->exists()) {
                    $c->comunicacionesFundae()->create(['tipo' => 'FINALIZACION', 'fecha_limite' => $c->fecha_fin->copy()->endOfYear()->toDateString()]);
                }
                // Diplomas y cuestionarios: el primero completo, los demás a medias
                $fin = CursoAlumno::where('curso_id', $c->id)->where('finalizado', 'SI')->orderBy('id')->get();
                foreach ($fin as $i => $a) {
                    $completo = $k === $terminados->keys()->first() || $i % 3 !== 0;
                    $a->update([
                        'diploma_entregado'      => $completo ? $c->fecha_fin->copy()->addDays(15) : null,
                        'cuestionario_entregado' => $c->fecha_fin->toDateString(),
                        'cuestionario_recibido'  => $completo ? $c->fecha_fin->toDateString() : null,
                    ]);
                }
            }

            // 5. Una modificación pendiente en un curso en marcha con el inicio ya comunicado
            $enMarcha = $cursos->first(fn ($c) => $c->fecha_inicio->lte($hoy) && $c->fecha_fin->gte($hoy)
                && $c->comunicacionesFundae->contains(fn ($x) => $x->tipo?->value === 'INICIO' && $x->fecha_envio));
            if ($enMarcha && ! $enMarcha->comunicacionesFundae()->where('tipo', 'MODIFICACION')->whereNull('fecha_envio')->exists()) {
                $enMarcha->comunicacionesFundae()->create([
                    'tipo' => 'MODIFICACION', 'fecha_limite' => $hoy->copy()->addDay()->toDateString(),
                    'detalle' => '[' . $hoy->format('d/m') . '] Sesión del ' . $hoy->copy()->addDays(2)->format('d/m/Y') . ' 09:00–14:00 → ' . $hoy->copy()->addDays(3)->format('d/m/Y') . ' 09:00–14:00',
                ]);
            }

            // 6. Justificantes, hojas de firmas y documentos del primer curso cerrado
            $primero = $terminados->first();
            if ($primero) {
                foreach ($primero->comunicacionesFundae()->whereNotNull('fecha_envio')->get() as $com) {
                    $com->update(['justificante' => $this->guardarPdf("cursos/{$primero->id}/fundae/{$com->tipo->value}.pdf", 'Justificante FUNDAE ' . $com->tipo->value), 'persona_id' => $coordinador]);
                }
                foreach ($primero->calendario()->get() as $s) {
                    $s->update(['firmas_documento' => $this->guardarPdf("cursos/{$primero->id}/firmas/{$s->fecha->format('Y-m-d')}.pdf", 'Hoja de firmas ' . $s->fecha->format('d/m/Y'))]);
                }
                foreach (DB::table('curso_docente')->where('curso_id', $primero->id)->pluck('persona_id')->unique() as $docente) {
                    DB::table('curso_documento')->insert([
                        'curso_id' => $primero->id, 'tipo' => 'CV_DOCENTE', 'nombre' => 'CV del docente', 'persona_id' => $docente, 'subido_por' => $coordinador,
                        'ruta' => $this->guardarPdf("cursos/{$primero->id}/expediente/cv-$docente.pdf", 'Curriculum del docente'), 'fecha_subida' => now(),
                    ]);
                }
                DB::table('curso_documento')->insert([
                    'curso_id' => $primero->id, 'tipo' => 'CUESTIONARIOS', 'nombre' => 'Cuestionarios de calidad escaneados', 'subido_por' => $coordinador,
                    'ruta' => $this->guardarPdf("cursos/{$primero->id}/expediente/cuestionarios.pdf", 'Cuestionarios de calidad'), 'fecha_subida' => now(),
                ]);
            }
        });

        $this->command?->info('Listo. Entra como coordinador (usuario "coordinador") y mira:');
        $this->command?->line('  · Inicio: tareas de FUNDAE, sesiones sin pasar lista, cursos por cerrar, diplomas y alumnos con datos sin rellenar.');
        $this->command?->line('  · Cursos: columna Estado y avisos «FUNDAE: N sin comunicar».');
        $this->command?->line('  · Dentro de un curso: pestañas FUNDAE, Asistencia, Cierre y diplomas y Expediente.');
    }

    // PDF mínimo de una página con un texto; devuelve la ruta
    private function guardarPdf(string $ruta, string $texto): string
    {
        $texto = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto . ' (documento de prueba)'));
        $contenido = "BT /F1 18 Tf 60 760 Td ($texto) Tj ET";
        $objetos = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length ' . strlen($contenido) . " >>\nstream\n$contenido\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $pdf = "%PDF-1.4\n";
        $pos = [];
        foreach ($objetos as $i => $o) {
            $pos[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n$o\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objetos) + 1) . "\n0000000000 65535 f \n";
        foreach ($pos as $p) {
            $pdf .= sprintf("%010d 00000 n \n", $p);
        }
        Storage::disk('local')->put($ruta, $pdf . 'trailer << /Size ' . (count($objetos) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF");

        return $ruta;
    }
}
