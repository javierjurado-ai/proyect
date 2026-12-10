<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\CursoAsistencia;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asistencia de los alumnos. Para bonificar, cada participante tiene que haber hecho
 * al menos el 75 % de la acción formativa: en presencial con las firmas de cada sesión
 * y en teleformación con el 75 % de las actividades y una conexión del 75 % de las horas
 * en línea (las dos cosas). En mixta, cada parte tiene que llegar al 75 % por separado.
 */
class AsistenciaService
{
    public const MINIMO = 75;

    /**
     * Situación del curso:
     *  - sesiones: calendario ordenado, con horas y si ya se pasó lista
     *  - alumnos: [curso_alumno_id => [alumno, horas, porcentaje_presencial, porcentaje, llega]]
     *  - sin_lista: sesiones ya pasadas sin asistencia registrada
     */
    public function resumen(Curso $curso): array
    {
        $sesiones = $curso->calendario()->orderBy('fecha')->get();
        $alumnos = CursoAlumno::with('persona')->where('curso_id', $curso->id)->get()
            ->sortBy(fn ($a) => mb_strtolower(($a->persona?->primer_apellido ?? '') . ' ' . ($a->persona?->segundo_apellido ?? '') . ' ' . ($a->persona?->nombre ?? '')))
            ->values();
        $registros = CursoAsistencia::whereIn('curso_calendario_id', $sesiones->pluck('id'))->get();
        $conLista = $registros->pluck('curso_calendario_id')->unique();
        $horasSesion = $sesiones->mapWithKeys(fn ($s) => [$s->id => $s->horas()]);

        $modalidad = $curso->modalidad?->value ?? 'PRESENCIAL';
        $horasTele = $modalidad === 'PRESENCIAL' ? 0 : (float) $curso->horas_teleformacion;
        // Horas presenciales: las del calendario (si no hay, las del curso)
        $horasPres = $modalidad === 'TELEFORMACION' ? 0 : ((float) $horasSesion->sum() ?: (float) $curso->horas_presenciales);
        $total = $horasPres + $horasTele;

        // Horas presenciales ya impartidas (sesiones hasta hoy) y las que quedan
        $pasadas = (float) $sesiones->filter(fn ($x) => $x->fecha->lte(today()))->sum(fn ($x) => $horasSesion[$x->id]);
        $quedan = max(0, $horasPres - $pasadas);

        $porAlumno = $registros->groupBy('curso_alumno_id');
        $filas = $alumnos->mapWithKeys(function ($a) use ($porAlumno, $horasSesion, $horasPres, $horasTele, $total, $pasadas, $quedan) {
            $hechas = (float) ($porAlumno[$a->id] ?? collect())
                ->where('asiste', true)
                ->sum(fn ($r) => $r->horas !== null ? min((float) $r->horas, $horasSesion[$r->curso_calendario_id] ?? 0) : ($horasSesion[$r->curso_calendario_id] ?? 0));

            // Parte en línea: FUNDAE pide el 75 % de las actividades Y una conexión del 75 % de las horas de teleformación
            $tele = $this->teleformacion($a, $horasTele);
            $horasEnLinea = $horasTele * $tele['cumplido'] / 100;
            $pct = $total > 0 ? round(100 * ($hechas + $horasEnLinea) / $total, 1) : 0;

            // En mixta cada parte tiene que llegar por separado al 75 %
            $presencial = $horasPres > 0 ? round(100 * $hechas / $horasPres, 1) : null;
            $presencialOk = $presencial === null || $presencial >= self::MINIMO;
            $llega = $presencialOk && $tele['ok'];

            // Sobre lo impartido hasta hoy (lo que importa mientras el curso está en marcha)
            $impartido = $pasadas + $horasTele;
            $hastaHoy = $impartido > 0 ? round(100 * ($hechas + $horasEnLinea) / $impartido, 1) : null;
            // Lo máximo que puede alcanzar si asiste a todo lo que queda (y completa la parte en línea)
            $maximo = $total > 0 ? round(100 * ($hechas + $quedan + $horasTele) / $total, 1) : 0;
            $maximoPresencial = $horasPres > 0 ? 100 * ($hechas + $quedan) / $horasPres : 100;

            return [$a->id => [
                'alumno'        => $a,
                'horas'         => round($hechas, 2),
                'presencial'    => $presencial,
                'presencial_ok' => $presencialOk,
                'tele'          => $tele,
                'porcentaje'    => $pct,
                'hasta_hoy'     => $hastaHoy,
                'maximo'        => min(100, $maximo),
                'llega'         => $llega,
                // ok: va bien · riesgo: va por debajo pero aún puede llegar · imposible: ya no llega
                'situacion'     => $llega || ($hastaHoy !== null && $hastaHoy >= self::MINIMO && $presencialOk) ? 'ok'
                    : ($maximoPresencial >= self::MINIMO && $maximo >= self::MINIMO ? 'riesgo' : 'imposible'),
            ]];
        });

        return [
            'sesiones'    => $sesiones,
            'horasSesion' => $horasSesion,
            'conLista'    => $conLista,
            'alumnos'     => $filas,
            'horasPres'   => $horasPres,
            'horasTele'   => $horasTele,
            'total'       => $total,
            'pasadas'     => $pasadas,
            // En teleformación no se pasa lista (las sesiones del calendario son orientativas)
            'sin_lista'   => $modalidad === 'TELEFORMACION' ? collect()
                : $sesiones->filter(fn ($s) => $s->fecha->lte(today()) && ! $conLista->contains($s->id))->values(),
            'registros'   => $registros->groupBy('curso_calendario_id')->map(fn ($g) => $g->keyBy('curso_alumno_id')),
        ];
    }

    /**
     * Parte en línea de un alumno (teleformación o la parte en línea de la mixta):
     *  - actividades: % de actividades hechas (plataforma) · conexion: horas conectado
     *  - conexion_minima: horas que necesita (75 % de las horas en línea)
     *  - cumplido: % de la parte en línea que se le reconoce (el menor de los dos)
     *  - ok: llega a las dos condiciones (sin parte en línea, siempre) · sin_dato: falta alguno de los dos
     */
    public function teleformacion(CursoAlumno $a, float $horasTele): array
    {
        if ($horasTele <= 0) {
            return ['actividades' => null, 'conexion' => null, 'conexion_minima' => 0, 'conexion_pct' => null, 'cumplido' => 0, 'ok' => true, 'sin_dato' => false];
        }

        $act = $a->porcentaje_actividades !== null ? (float) $a->porcentaje_actividades : null;
        $con = $a->horas_conexion !== null ? (float) $a->horas_conexion : null;
        $minima = round($horasTele * self::MINIMO / 100, 2);
        $conPct = $con !== null ? min(100, round(100 * $con / $horasTele, 1)) : null;

        return [
            'actividades'     => $act,
            'conexion'        => $con,
            'conexion_minima' => $minima,
            'conexion_pct'    => $conPct,
            'cumplido'        => $act !== null && $conPct !== null ? min($act, $conPct) : 0,
            'ok'              => $act !== null && $con !== null && $act >= self::MINIMO && $con >= $minima,
            'sin_dato'        => $act === null || $con === null,
        ];
    }

    // Guarda la lista de una sesión: $datos = [curso_alumno_id => ['asiste' => 0/1, 'horas' => ?, 'observaciones' => ?]]
    public function guardarSesion(Curso $curso, int $sesionId, array $datos): int
    {
        $validos = CursoAlumno::where('curso_id', $curso->id)->pluck('id')->all();
        $n = 0;
        foreach ($validos as $alumnoId) {
            $d = $datos[$alumnoId] ?? [];
            CursoAsistencia::updateOrCreate(
                ['curso_calendario_id' => $sesionId, 'curso_alumno_id' => $alumnoId],
                [
                    'asiste'        => ! empty($d['asiste']),
                    'horas'         => ! empty($d['asiste']) && isset($d['horas']) && $d['horas'] !== '' ? (float) $d['horas'] : null,
                    'observaciones' => isset($d['observaciones']) ? mb_substr((string) $d['observaciones'], 0, 200) ?: null : null,
                ]
            );
            $n++;
        }

        return $n;
    }

    // Cursos con sesiones pasadas sin pasar lista: [curso_id => nº de sesiones]
    public function sesionesSinLista(Collection $cursoIds): Collection
    {
        return DB::table('curso_calendario as c')
            ->whereIn('c.curso_id', $cursoIds)
            // En teleformación no se pasa lista
            ->whereNotIn('c.curso_id', DB::table('curso')->where('modalidad', 'TELEFORMACION')->select('id'))
            ->whereDate('c.fecha', '<=', today())
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('curso_asistencia as a')->whereColumn('a.curso_calendario_id', 'c.id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('curso_alumno as ca')->whereColumn('ca.curso_id', 'c.curso_id'))
            ->groupBy('c.curso_id')->selectRaw('c.curso_id, COUNT(*) n')->pluck('n', 'c.curso_id');
    }
}
