<?php

namespace Database\Seeders;

use App\Models\CursoDocente;
use App\Services\ContratoDocenteService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contratos de los docentes. Necesita database/sql/2026_12_04_contratos_docentes.sql.
 *
 *  1. Mete cada curso que aún no tenga contrato en el contrato en vigor del docente con esa empresa,
 *     o en uno nuevo (la misma regla que al agregar un docente). Se mira en orden de fecha y con la
 *     fecha en que se habría asignado (el inicio del curso, o hoy si empieza más tarde).
 *     Sirve también para repartir en contratos los cursos que ya hubiera en una base de datos real.
 *  2. Si no hay ningún cambio de horas todavía, crea dos para ver el historial:
 *     · Rosa Delgado (1001/2): ampliación de 10 h antes de empezar.
 *     · un curso en marcha de otro docente: reducción de 6 h desde hoy.
 *
 * Se puede ejecutar varias veces: php artisan db:seed --class=ContratosDocentesSeeder
 */
class ContratosDocentesSeeder extends Seeder
{
    public function run(ContratoDocenteService $contratos): void
    {
        if (! Schema::hasTable('contrato_docente') || ! Schema::hasColumn('curso_docente', 'contrato_docente_id')) {
            $this->command?->warn('Faltan las tablas de contratos: ejecuta database/sql/2026_12_04_contratos_docentes.sql. Se salta ContratosDocentesSeeder.');

            return;
        }

        $hoy = today();
        $asignados = 0;

        CursoDocente::whereNull('contrato_docente_id')
            ->orderBy('fecha_inicio')->orderBy('id')
            ->get()
            ->each(function (CursoDocente $a) use ($contratos, $hoy, &$asignados) {
                $contratos->asignarContrato($a, $a->fecha_inicio->lt($hoy) ? $a->fecha_inicio->copy() : $hoy->copy());
                $asignados++;
            });

        $this->command?->info("Contratos: {$asignados} cursos repartidos en " . DB::table('contrato_docente')->count() . ' contratos.');

        if (Schema::hasTable('curso_docente_modificacion') && DB::table('curso_docente_modificacion')->doesntExist()) {
            $this->modificacionesDeEjemplo();
        }
    }

    private function modificacionesDeEjemplo(): void
    {
        $hoy = today();

        // Ampliación antes de empezar: Rosa Delgado en 1001/2 (D1 en PersonaSeeder)
        $rosa = CursoDocente::query()
            ->join('curso', 'curso.id', '=', 'curso_docente.curso_id')
            ->join('persona', 'persona.id', '=', 'curso_docente.persona_id')
            ->where('curso.codigo_accion', 1001)->where('curso.codigo_grupo', 2)
            ->where('persona.nombre', 'Rosa')
            ->select('curso_docente.*')
            ->first();
        if ($rosa) {
            $this->modificacion($rosa, -10, $rosa->fecha_inicio, 'Ampliación: se añade un módulo práctico de primeros auxilios.');
        }

        // Reducción desde hoy en un curso en marcha de otra persona
        $enMarcha = CursoDocente::whereDate('fecha_inicio', '<', $hoy)->whereDate('fecha_fin', '>', $hoy)
            ->when($rosa, fn ($q) => $q->where('persona_id', '!=', $rosa->persona_id))
            ->orderBy('id')
            ->first();
        if ($enMarcha) {
            $this->modificacion($enMarcha, 6, $hoy, 'Reducción: se reparten las horas del último módulo con otro docente.');
        }
    }

    /**
     * Guarda un cambio YA HECHO: el curso queda con sus horas actuales y el historial dice que antes
     * tenía $diferenciaAntes horas más (negativo: menos).
     */
    private function modificacion(CursoDocente $a, float $diferenciaAntes, Carbon $efecto, string $motivo): void
    {
        $despues = (float) $a->numero_horas;
        $antes   = max(1, $despues + $diferenciaAntes);
        $horario = $this->horarioTexto($a->id);

        DB::table('curso_docente_modificacion')->insert([
            'curso_docente_id'           => $a->id,
            'fecha_efecto'               => $efecto->toDateString(),
            'numero_horas_antes'         => $antes,
            'numero_horas_despues'       => $despues,
            'horas_presenciales_antes'   => $a->horas_presenciales === null ? null : max(0, (float) $a->horas_presenciales + $diferenciaAntes),
            'horas_presenciales_despues' => $a->horas_presenciales,
            'horas_virtuales_antes'      => $a->horas_virtuales,
            'horas_virtuales_despues'    => $a->horas_virtuales,
            'fecha_fin_antes'            => $a->fecha_fin->toDateString(),
            'fecha_fin_despues'          => $a->fecha_fin->toDateString(),
            'horario_antes'              => $horario,
            'horario_despues'            => $horario,
            'motivo'                     => $motivo,
            'documento'                  => null,
            'registrado_por'             => null,
            'registrado_en'              => $efecto->copy()->min(today())->setTime(10, 0),
        ]);
    }

    private function horarioTexto(int $cursoDocenteId): ?string
    {
        $filas = DB::table('docente_calendario')->where('curso_docente_id', $cursoDocenteId)->get();
        if ($filas->isEmpty()) {
            return null;
        }

        $iniciales = ['LUNES' => 'L', 'MARTES' => 'M', 'MIERCOLES' => 'X', 'JUEVES' => 'J', 'VIERNES' => 'V', 'SABADO' => 'S', 'DOMINGO' => 'D'];
        $dias = collect($iniciales)->keys()->filter(fn ($d) => $filas->contains('dia_semana', $d))->map(fn ($d) => $iniciales[$d])->implode(', ');

        return $dias . ' · ' . substr((string) $filas->min('hora_inicio'), 0, 5) . '–' . substr((string) $filas->max('hora_fin'), 0, 5);
    }
}
