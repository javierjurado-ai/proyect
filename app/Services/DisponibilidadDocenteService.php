<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\CursoDocente;
use App\Models\Enums\DiaSemana;
use App\Models\Enums\Turno;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Disponibilidad de los docentes al asignarlos a un curso.
 *
 * Compara las sesiones del curso (curso_calendario) con las sesiones de los otros cursos que la persona
 * ya imparte en esas fechas. Si una asignación tiene sesiones fecha a fecha (docente_sesion), cuentan esas
 * tal cual. Si no, y tiene horario semanal (docente_calendario), solo cuentan los días de ese horario y
 * dentro de sus horas; si no tiene ninguno, cuentan todas las sesiones del curso.
 *
 * Las horas van siempre como texto "HH:MM" (se comparan bien como cadenas).
 * Los días de la semana van como número ISO: 1 = lunes … 7 = domingo.
 */
class DisponibilidadDocenteService
{
    public const DIAS = [1 => 'LUNES', 2 => 'MARTES', 3 => 'MIERCOLES', 4 => 'JUEVES', 5 => 'VIERNES', 6 => 'SABADO', 7 => 'DOMINGO'];

    /* ------------------------------------------------------------------ */
    /*  Datos para la vista de "Agregar docentes"                          */
    /* ------------------------------------------------------------------ */

    /**
     * - sesionesCurso: [{fecha, dow, tramos: [[ini, fin], …]}]
     * - horarioCurso:  {dias: [dow…], ini, fin} → horario que se propone al docente
     * - ocupadas:      [persona_id => [{fecha, dow, ini, fin, curso}]] (solo quien tiene algo en esas fechas)
     * - estados:       [persona_id => {estado: libre|choca, texto, detalle}]
     */
    public function datosVista(Curso $curso, iterable $personaIds): array
    {
        $sesionesCurso = $this->sesionesCurso($curso);
        $horarioCurso  = $this->horarioPropuesto($sesionesCurso);
        $ocupadas      = $this->ocupadas($curso, $personaIds, $sesionesCurso);

        $sesionesDocente = $this->sesionesDocente($sesionesCurso, $horarioCurso['dias'], $horarioCurso['ini'], $horarioCurso['fin']);

        $estados = [];
        foreach ($ocupadas as $personaId => $lista) {
            $estados[$personaId] = $this->resumen($this->choques($sesionesDocente, $lista), $lista);
        }

        return compact('sesionesCurso', 'horarioCurso', 'ocupadas', 'estados');
    }

    /* ------------------------------------------------------------------ */
    /*  Comprobación al guardar                                            */
    /* ------------------------------------------------------------------ */

    /**
     * Choques del horario elegido para una persona en este curso.
     *
     * @param  int[]  $dias  días ISO elegidos
     * @return array [{fecha, dow, ini, fin, curso}]
     */
    public function choquesDe(Curso $curso, int $personaId, array $dias, string $ini, string $fin, ?string $desde = null, ?string $hasta = null): array
    {
        $sesionesCurso = $this->entreFechas($this->sesionesCurso($curso), $desde, $hasta);
        $ocupadas      = $this->ocupadas($curso, [$personaId], $sesionesCurso)[$personaId] ?? [];

        return $this->choques($this->sesionesDocente($sesionesCurso, $dias, $ini, $fin), $ocupadas);
    }

    /**
     * Choques de unas sesiones concretas del docente (fecha a fecha) con lo que ya da en otros cursos.
     *
     * @param  array  $sesiones  [{fecha, dow, ini, fin}] (lo que devuelve sesionesElegidas)
     * @return array [{fecha, dow, ini, fin, curso}]
     */
    public function choquesDeSesiones(Curso $curso, int $personaId, array $sesiones): array
    {
        $ocupadas = $this->ocupadas($curso, [$personaId])[$personaId] ?? [];

        return $this->choques($sesiones, $ocupadas);
    }

    /**
     * Sesiones que da el docente, elegidas fecha a fecha en "Agregar docentes".
     * Entrada (JSON o array): [{fecha: "Y-m-d", tramos: [["HH:MM", "HH:MM"], …]}, …]
     *
     * Cada fecha tiene que ser una sesión del curso dentro de las fechas del docente, y cada tramo tiene que
     * caber en el horario del curso ese día y no pisarse con el otro tramo. Si algo no cuadra, DomainException.
     *
     * @return array [{fecha, dow, ini, fin}] ordenadas
     */
    public function sesionesElegidas(Curso $curso, mixed $entrada, ?string $desde = null, ?string $hasta = null): array
    {
        $lista = is_string($entrada) ? json_decode($entrada, true) : $entrada;
        if (! is_array($lista)) {
            throw new DomainException('El horario fecha a fecha no es válido.');
        }

        $delCurso = collect($this->sesionesCurso($curso))->keyBy('fecha');
        $hora     = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $out      = [];

        foreach ($lista as $dia) {
            $fecha  = is_array($dia) ? (string) ($dia['fecha'] ?? '') : '';
            $tramos = is_array($dia['tramos'] ?? null) ? $dia['tramos'] : [];
            $sesion = $delCurso[$fecha] ?? null;
            $corta  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? Carbon::parse($fecha)->format('d/m') : $fecha;

            if (! $sesion) {
                throw new DomainException("El {$corta} no es un día de clase del curso.");
            }
            if (($desde && $fecha < $desde) || ($hasta && $fecha > $hasta)) {
                throw new DomainException("El {$corta} está fuera de las fechas del docente.");
            }
            if ($tramos === [] || count($tramos) > 2) {
                throw new DomainException("Revisa las horas del {$corta}.");
            }

            $delDia = [];
            foreach ($tramos as $t) {
                [$ini, $fin] = [is_array($t) ? (string) ($t[0] ?? '') : '', is_array($t) ? (string) ($t[1] ?? '') : ''];
                if (! preg_match($hora, $ini) || ! preg_match($hora, $fin) || $ini >= $fin) {
                    throw new DomainException("Revisa las horas del {$corta}: la de fin tiene que ser posterior a la de inicio.");
                }
                $cabe = collect($sesion['tramos'])->contains(fn ($c) => $c[0] <= $ini && $fin <= $c[1]);
                if (! $cabe) {
                    $horario = collect($sesion['tramos'])->map(fn ($c) => "{$c[0]}–{$c[1]}")->implode(' y ');
                    throw new DomainException("El {$corta} el curso es de {$horario}: el docente no puede dar clase fuera de ese horario.");
                }
                foreach ($delDia as $otro) {
                    if ($ini < $otro['fin'] && $otro['ini'] < $fin) {
                        throw new DomainException("Los dos tramos del {$corta} se pisan.");
                    }
                }
                $delDia[] = ['fecha' => $fecha, 'dow' => $sesion['dow'], 'ini' => $ini, 'fin' => $fin];
            }

            if (isset($out[$fecha])) {
                throw new DomainException("El {$corta} está repetido.");
            }
            $out[$fecha] = $delDia;
        }

        if ($out === []) {
            throw new DomainException('Marca al menos una sesión que dé el docente.');
        }

        ksort($out);

        return array_merge(...array_values($out));
    }

    /** Filas de docente_calendario (resumen por día de la semana) a partir de las sesiones fecha a fecha. */
    public function filasCalendarioDeSesiones(int $cursoDocenteId, array $sesiones): array
    {
        return collect($sesiones)->groupBy('dow')->sortKeys()->map(function ($delDia, $dow) use ($cursoDocenteId) {
            $ini = $delDia->min('ini');

            return [
                'curso_docente_id' => $cursoDocenteId,
                'dia_semana'       => DiaSemana::from(self::DIAS[$dow])->value,
                'turno'            => $this->turno($ini)->value,
                'hora_inicio'      => $ini . ':00',
                'hora_fin'         => $delDia->max('fin') . ':00',
            ];
        })->values()->all();
    }

    /** Solo las sesiones entre dos fechas "Y-m-d" (incluidas). Sin fecha, sin límite por ese lado. */
    public function entreFechas(array $sesiones, ?string $desde, ?string $hasta): array
    {
        return array_values(array_filter($sesiones, fn ($s) =>
            ($desde === null || $s['fecha'] >= $desde) && ($hasta === null || $s['fecha'] <= $hasta)));
    }

    /** Horas que suman unas sesiones [{ini, fin}]. */
    public function horasDeSesiones(array $sesiones): float
    {
        $minutos = 0;
        foreach ($sesiones as $s) {
            $minutos += $this->minutos($s['fin']) - $this->minutos($s['ini']);
        }

        return round($minutos / 60, 2);
    }

    /** "L, X, V · 09:00–14:00" */
    public function textoHorario(array $dias, string $ini, string $fin): string
    {
        return $dias === [] ? 'Sin días' : implode(', ', array_map(fn ($d) => $this->inicial($d), $dias)) . " · {$ini}–{$fin}";
    }

    /** Horas que suma ese horario en el curso. */
    public function horasDe(Curso $curso, array $dias, string $ini, string $fin): float
    {
        return $this->horasDeSesiones($this->sesionesDocente($this->sesionesCurso($curso), $dias, $ini, $fin));
    }

    /** "LUNES,MIERCOLES" → [1, 3]. Ignora lo que no sea un día válido. */
    public function diasDesdeTexto(string $texto): array
    {
        $porNombre = array_flip(self::DIAS);

        return collect(explode(',', $texto))
            ->map(fn ($d) => $porNombre[strtoupper(trim($d))] ?? null)
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Turno que se guarda en docente_calendario. Solo MAÑANA o TARDE: en la BD el turno partido se llama
     * MIXTO y el enum Turno lo llama PARTIDO, así que (igual que en CursoSeeder) se usa el del primer tramo.
     */
    public function turno(string $ini): Turno
    {
        return $ini < '14:00' ? Turno::Manana : Turno::Tarde;
    }

    /** Filas de docente_calendario (una por día) para ese horario. */
    public function filasCalendario(int $cursoDocenteId, array $dias, string $ini, string $fin): array
    {
        return array_map(fn ($dow) => [
            'curso_docente_id' => $cursoDocenteId,
            'dia_semana'       => DiaSemana::from(self::DIAS[$dow])->value,
            'turno'            => $this->turno($ini)->value,
            'hora_inicio'      => $ini . ':00',
            'hora_fin'         => $fin . ':00',
        ], $dias);
    }

    /** Texto para el mensaje de error: "lunes 21/12 con Prevención de riesgos (09:00–14:00), …". */
    public function textoChoques(array $choques, int $maximo = 4): string
    {
        $partes = array_map(fn ($c) => sprintf(
            '%s %s con %s (%s–%s)',
            mb_strtolower($this->nombreDia($c['dow'])),
            Carbon::parse($c['fecha'])->format('d/m'),
            $c['curso'],
            $c['ini'],
            $c['fin'],
        ), array_slice($choques, 0, $maximo));

        $resto = count($choques) - count($partes);

        return implode(', ', $partes) . ($resto > 0 ? " y {$resto} sesión" . ($resto > 1 ? 'es' : '') . ' más' : '');
    }

    /* ------------------------------------------------------------------ */
    /*  Cálculo                                                            */
    /* ------------------------------------------------------------------ */

    /** Sesiones del curso ordenadas por fecha. */
    public function sesionesCurso(Curso $curso): array
    {
        return DB::table('curso_calendario')
            ->where('curso_id', $curso->id)
            ->orderBy('fecha')
            ->get(['fecha', 'hora_inicio1', 'hora_fin1', 'hora_inicio2', 'hora_fin2'])
            ->map(fn ($s) => $this->sesion($s))
            ->filter(fn ($s) => $s['tramos'] !== [])
            ->values()
            ->all();
    }

    /** Horario que se propone: los días en que hay clase y de la primera hora a la última. */
    public function horarioPropuesto(array $sesionesCurso): array
    {
        if ($sesionesCurso === []) {
            return ['dias' => [], 'ini' => '09:00', 'fin' => '14:00'];
        }

        $tramos = collect($sesionesCurso)->flatMap(fn ($s) => $s['tramos']);

        return [
            'dias' => collect($sesionesCurso)->pluck('dow')->unique()->sort()->values()->all(),
            'ini'  => $tramos->min(fn ($t) => $t[0]),
            'fin'  => $tramos->max(fn ($t) => $t[1]),
        ];
    }

    /**
     * Sesiones que tiene cada persona en OTROS cursos durante las fechas de este.
     *
     * @return array [persona_id => [{fecha, dow, ini, fin, curso}]]
     */
    public function ocupadas(Curso $curso, iterable $personaIds, ?array $sesionesCurso = null): array
    {
        $sesionesCurso ??= $this->sesionesCurso($curso);
        $ids = collect($personaIds)->map(fn ($id) => (int) $id)->unique()->values();

        if ($sesionesCurso === [] || $ids->isEmpty()) {
            return [];
        }

        $desde = $sesionesCurso[0]['fecha'];
        $hasta = end($sesionesCurso)['fecha'];

        $asignaciones = CursoDocente::with('curso.formacion')
            ->whereIn('persona_id', $ids)
            ->where('curso_id', '!=', $curso->id)
            ->whereDate('fecha_inicio', '<=', $hasta)
            ->whereDate('fecha_fin', '>=', $desde)
            ->get();

        if ($asignaciones->isEmpty()) {
            return [];
        }

        // Sesiones fecha a fecha (docente_sesion): si una asignación las tiene, son exactas y mandan sobre el horario semanal
        $exactas = [];
        if (Schema::hasTable('docente_sesion')) {
            foreach (DB::table('docente_sesion')->whereIn('curso_docente_id', $asignaciones->pluck('id'))
                ->whereBetween('fecha', [$desde, $hasta])->orderBy('fecha')->orderBy('hora_inicio')
                ->get(['curso_docente_id', 'fecha', 'hora_inicio', 'hora_fin']) as $fila) {
                $exactas[$fila->curso_docente_id][] = $fila;
            }
        }

        // Horario semanal de cada asignación: [curso_docente_id => [dow => [[ini, fin], …]]]
        $horarios = [];
        foreach (DB::table('docente_calendario')->whereIn('curso_docente_id', $asignaciones->pluck('id'))
            ->get(['curso_docente_id', 'dia_semana', 'hora_inicio', 'hora_fin']) as $fila) {
            $dow = array_search(strtoupper((string) $fila->dia_semana), self::DIAS, true);
            if ($dow && $fila->hora_inicio && $fila->hora_fin) {
                $horarios[$fila->curso_docente_id][$dow][] = [substr($fila->hora_inicio, 0, 5), substr($fila->hora_fin, 0, 5)];
            }
        }

        // Sesiones de esos cursos en el periodo: [curso_id => [sesión…]]
        $sesionesPorCurso = DB::table('curso_calendario')
            ->whereIn('curso_id', $asignaciones->pluck('curso_id')->unique())
            ->whereBetween('fecha', [$desde, $hasta])
            ->orderBy('fecha')
            ->get(['curso_id', 'fecha', 'hora_inicio1', 'hora_fin1', 'hora_inicio2', 'hora_fin2'])
            ->groupBy('curso_id');

        $ocupadas = [];
        foreach ($asignaciones as $a) {
            $nombre  = $a->curso?->formacion?->nombre ?? 'Curso ' . $a->curso?->codigo_accion . '/' . $a->curso?->codigo_grupo;
            $inicioA = $a->fecha_inicio?->toDateString() ?? $desde;
            $finA    = $a->fecha_fin?->toDateString() ?? $hasta;
            $semana  = $horarios[$a->id] ?? null;

            if (isset($exactas[$a->id])) {
                foreach ($exactas[$a->id] as $fila) {
                    $fecha = Carbon::parse($fila->fecha);
                    $ini   = substr($fila->hora_inicio, 0, 5);
                    $fin   = substr($fila->hora_fin, 0, 5);
                    if ($ini < $fin) {
                        $ocupadas[$a->persona_id][] = ['fecha' => $fecha->toDateString(), 'dow' => $fecha->isoWeekday(), 'ini' => $ini, 'fin' => $fin, 'curso' => $nombre];
                    }
                }
                continue;
            }

            foreach ($sesionesPorCurso[$a->curso_id] ?? [] as $fila) {
                $s = $this->sesion($fila);
                if ($s['fecha'] < $inicioA || $s['fecha'] > $finA) {
                    continue;
                }

                // Con horario semanal: solo sus días y dentro de sus horas
                $limites = $semana === null ? [null] : ($semana[$s['dow']] ?? []);
                foreach ($limites as $limite) {
                    foreach ($s['tramos'] as [$ini, $fin]) {
                        if ($limite) {
                            [$ini, $fin] = [max($ini, $limite[0]), min($fin, $limite[1])];
                        }
                        if ($ini < $fin) {
                            $ocupadas[$a->persona_id][] = ['fecha' => $s['fecha'], 'dow' => $s['dow'], 'ini' => $ini, 'fin' => $fin, 'curso' => $nombre];
                        }
                    }
                }
            }
        }

        return $ocupadas;
    }

    /**
     * Sesiones que daría el docente: las del curso que caen en sus días, recortadas a sus horas.
     *
     * @return array [{fecha, dow, ini, fin}]
     */
    public function sesionesDocente(array $sesionesCurso, array $dias, string $ini, string $fin): array
    {
        $out = [];
        foreach ($sesionesCurso as $s) {
            if (! in_array($s['dow'], $dias, true)) {
                continue;
            }
            foreach ($s['tramos'] as [$a, $b]) {
                [$a, $b] = [max($a, $ini), min($b, $fin)];
                if ($a < $b) {
                    $out[] = ['fecha' => $s['fecha'], 'dow' => $s['dow'], 'ini' => $a, 'fin' => $b];
                }
            }
        }

        return $out;
    }

    /** Sesiones ocupadas que se pisan con las del docente (mismo día y horas que se solapan). */
    public function choques(array $sesionesDocente, array $ocupadas): array
    {
        $porFecha = collect($ocupadas)->groupBy('fecha');
        $choques  = [];

        foreach ($sesionesDocente as $s) {
            foreach ($porFecha[$s['fecha']] ?? [] as $o) {
                if ($s['ini'] < $o['fin'] && $o['ini'] < $s['fin']) {
                    $choques[$o['fecha'] . $o['ini'] . $o['curso']] = $o;
                }
            }
        }

        return array_values($choques);
    }

    /** Estado para la etiqueta de la lista. */
    public function resumen(array $choques, array $ocupadas): array
    {
        $cursos = collect($ocupadas)->pluck('curso')->unique()->values();

        if ($choques === []) {
            return ['estado' => 'libre', 'texto' => 'Libre', 'detalle' => 'También da: ' . $cursos->implode(', ')];
        }

        $sesiones = collect($choques)->pluck('fecha')->unique()->count();
        $dias     = collect($choques)->pluck('dow')->unique()->sort()->map(fn ($d) => $this->inicial($d))->implode(', ');

        return [
            'estado'  => 'choca',
            'texto'   => "Choca {$sesiones} " . ($sesiones === 1 ? 'sesión' : 'sesiones') . " ({$dias})",
            'detalle' => 'Coincide con: ' . collect($choques)->pluck('curso')->unique()->implode(', '),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    private function sesion(object $fila): array
    {
        $fecha  = Carbon::parse($fila->fecha);
        $tramos = [];
        foreach ([['hora_inicio1', 'hora_fin1'], ['hora_inicio2', 'hora_fin2']] as [$i, $f]) {
            if ($fila->$i && $fila->$f && substr($fila->$i, 0, 5) < substr($fila->$f, 0, 5)) {
                $tramos[] = [substr($fila->$i, 0, 5), substr($fila->$f, 0, 5)];
            }
        }

        return ['fecha' => $fecha->toDateString(), 'dow' => $fecha->isoWeekday(), 'tramos' => $tramos];
    }

    private function minutos(string $hora): int
    {
        [$h, $m] = array_map('intval', explode(':', $hora));

        return $h * 60 + $m;
    }

    private function nombreDia(int $dow): string
    {
        return ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'][$dow];
    }

    private function inicial(int $dow): string
    {
        return ['', 'L', 'M', 'X', 'J', 'V', 'S', 'D'][$dow];
    }
}
