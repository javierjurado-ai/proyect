<?php

namespace Tests\Concerns;

use App\Models\Curso;
use App\Models\Empresa;
use Illuminate\Support\Facades\DB;

/**
 * Crea empresas, cursos, alumnos y sesiones a medida para un test.
 * Todo va dentro de la transacción del test: al acabar desaparece y la BD queda igual.
 */
trait CreaDatosDePrueba
{
    /** Empresa cliente nueva con la plantilla indicada (null = sin dato) */
    protected function empresaDePrueba(?int $trabajadores = 20): Empresa
    {
        $id = DB::table('empresa')->insertGetId([
            'cif'                => 'T' . random_int(10000000, 99999999),
            'nombre'             => 'Empresa de prueba ' . uniqid(),
            'total_trabajadores' => $trabajadores,
        ]);

        return Empresa::findOrFail($id);
    }

    /**
     * Curso nuevo. Por defecto: presencial, nivel básico, 10 h, empieza dentro de 30 días.
     * $datos sobrescribe cualquier columna (modalidad, horas_presenciales, fecha_inicio...).
     */
    protected function cursoDePrueba(array $datos = []): Curso
    {
        $inicio = today()->addDays(30);

        $id = DB::table('curso')->insertGetId($datos + [
            'codigo_accion'       => '9999',
            'codigo_grupo'        => 'T' . uniqid(),
            'fecha_inicio'        => $inicio->toDateString(),
            'fecha_fin'           => $inicio->copy()->addDays(5)->toDateString(),
            'hora_inicio'         => '09:00:00',
            'hora_final'          => '14:00:00',
            'turno'               => 'MAÑANA',
            'tecnico_comunidad'   => 'Prueba',
            'objetivos'           => 'Prueba',
            'contenido'           => 'Prueba',
            'modalidad'           => 'PRESENCIAL',
            'nivel_formacion'     => 0,
            'horas_presenciales'  => 10,
            'horas_teleformacion' => null,
            'formacion_id'        => DB::table('formacion')->min('id'),
            'empresa_id'          => DB::table('empresa')->min('id'),
        ]);

        return Curso::findOrFail($id);
    }

    /** Matricula $n alumnos de la empresa en el curso (personas que ya existen en la BD) */
    protected function alumnosDePrueba(Curso $curso, Empresa $empresa, int $n, array $datos = []): void
    {
        $personas = DB::table('persona')->orderBy('id')->limit($n)->pluck('id');
        $this->assertCount($n, $personas, "Hacen falta al menos $n personas en la BD para este test");

        foreach ($personas as $personaId) {
            DB::table('curso_alumno')->insert($datos + [
                'jornada_laboral'                       => 'SI',
                'certificado_afectado_terrorismo'       => 'NO',
                'certificado_afectado_violencia_genero' => 'NO',
                'certificado_discapacidad'              => 'NO',
                'nivel_estudio'                         => 'ESO_EGB',
                'categoria_profesional'                 => 'TECNICO',
                'erte'                                  => 'NO',
                'fijo_discontinuo'                      => 'NO',
                'diploma'                               => 'NO',
                'curso_id'                              => $curso->id,
                'persona_id'                            => $personaId,
                'empresa_id'                            => $empresa->id,
            ]);
        }
    }

    /** Sesión del calendario del curso */
    protected function sesionDePrueba(Curso $curso, string $fecha, string $desde, string $hasta): void
    {
        DB::table('curso_calendario')->insert([
            'curso_id' => $curso->id, 'fecha' => $fecha, 'hora_inicio1' => $desde, 'hora_fin1' => $hasta,
        ]);
    }

    /** Crédito FUNDAE de la empresa para un año */
    protected function creditoDePrueba(Empresa $empresa, int $anio, float $total, float $consumido = 0, ?float $plantilla = null): void
    {
        DB::table('credito_formativo')->insert([
            'año'               => $anio,
            'importe_total'     => $total,
            'importe_consumido' => $consumido,
            'plantilla_media'   => $plantilla ?? $empresa->total_trabajadores,
            'empresa_id'        => $empresa->id,
            'persona_id'        => DB::table('persona')->min('id'),
        ]);
    }
}
