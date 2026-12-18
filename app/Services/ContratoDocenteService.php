<?php

namespace App\Services;

use App\Models\ContratoDocente;
use App\Models\CursoDocente;
use App\Models\CursoDocenteModificacion;
use App\Models\Persona;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Contratos de los docentes.
 *  · Un contrato (contrato_docente) por docente y empresa contratante: si da varios cursos para la misma
 *    empresa van todos en el mismo contrato mientras siga en vigor. Con otra empresa, o si el contrato ya
 *    terminó, se abre otro.
 *  · Cada curso del contrato es una fila de curso_docente, siempre con las horas vigentes.
 *  · Cada cambio de horas se guarda en curso_docente_modificacion (antes, después, desde cuándo, motivo y anexo).
 *  · Se pueden modificar todos los contratos menos los finalizados (todos sus cursos terminados).
 */
class ContratoDocenteService
{
    private const DISCO = 'local';
    private const TABLA = 'curso_docente_modificacion';
    private const TABLA_CONTRATOS = 'contrato_docente';

    public function __construct(
        private DisponibilidadDocenteService $disponibilidad,
        private LimitesImparticionService $limites,
    ) {}

    /* ------------------------------------------------------------------ */
    /*  Ficha del docente                                                  */
    /* ------------------------------------------------------------------ */

    /**
     * Contratos de la persona para la tarjeta "Contratos", del más reciente al más antiguo:
     * [{contrato, estado: [texto, clases], finalizado, horas, cursos: [{asignacion, cambios, horasIniciales, puedeModificar}]}]
     * Si algún curso no estaba en ningún contrato, se le asigna antes (asegurarContrato).
     */
    public function datosFicha(Persona $persona, Collection $asignaciones): array
    {
        if (! $this->hayTabla(self::TABLA_CONTRATOS)) {
            return [];
        }

        $modificaciones = $this->hayTabla(self::TABLA)
            ? CursoDocenteModificacion::whereIn('curso_docente_id', $asignaciones->pluck('id'))
                ->orderBy('fecha_efecto')->orderBy('id')->get()->groupBy('curso_docente_id')
            : collect();

        // Los cursos que aún no estén en ningún contrato se meten ahora, por orden de fecha
        $asignaciones->whereNull('contrato_docente_id')->sortBy('fecha_inicio')->each(fn ($a) => $this->asegurarContrato($a));

        $contratos = ContratoDocente::with('empresa')->where('persona_id', $persona->id)->get()->keyBy('id');

        return $asignaciones
            ->groupBy(fn ($a) => $a->contrato_docente_id ?: 0)
            ->map(function ($cursos, $contratoId) use ($contratos, $modificaciones) {
                $contrato = $contratos[$contratoId] ?? null;
                $contrato?->setRelation('cursos', $cursos->sortBy('fecha_inicio')->values());
                $finalizado = $cursos->every(fn ($a) => $a->fecha_fin->lt(today()));
                $cambios = $cursos->sum(fn ($a) => ($modificaciones[$a->id] ?? collect())->count());

                return [
                    'contrato'   => $contrato,
                    'empresa'    => $contrato?->empresa ?? $cursos->first()->empresa,
                    'finalizado' => $finalizado,
                    'estado'     => $this->estadoContrato($cursos, $cambios),
                    'horas'      => round((float) $cursos->sum('numero_horas'), 2),
                    'inicio'     => $cursos->min('fecha_inicio'),
                    'fin'        => $cursos->max('fecha_fin'),
                    'cursos'     => $cursos->sortBy('fecha_inicio')->map(function ($a) use ($modificaciones, $finalizado) {
                        $lista = $modificaciones[$a->id] ?? collect();

                        return [
                            'asignacion'     => $a,
                            'cambios'        => $lista->count(),
                            // Horas con las que se firmó (antes del primer cambio)
                            'horasIniciales' => $lista->isNotEmpty() ? (float) $lista->first()->numero_horas_antes : null,
                            // Contrato en vigor y curso sin terminar
                            'puedeModificar' => ! $finalizado && ! $a->fecha_fin->lt(today()),
                        ];
                    })->values()->all(),
                ];
            })
            ->sortByDesc(fn ($c) => $c['fin'])
            ->values()
            ->all();
    }

    /* ------------------------------------------------------------------ */
    /*  Asignar cursos a contratos                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Mete el curso en el contrato en vigor del docente con esa empresa o, si no tiene, en uno nuevo.
     * $referencia: fecha con la que se mira si un contrato sigue en vigor (por defecto hoy).
     */
    public function asignarContrato(CursoDocente $asignacion, ?Carbon $referencia = null): ?ContratoDocente
    {
        if (! $this->hayTabla(self::TABLA_CONTRATOS)) {
            return null;   // sin la tabla, el docente se guarda igual y ya se repartirá con ContratosDocentesSeeder
        }

        $referencia ??= today();

        // En vigor: alguno de sus cursos acaba en la fecha de referencia o después
        $contrato = ContratoDocente::where('persona_id', $asignacion->persona_id)
            ->where('empresa_id', $asignacion->empresa_id)
            ->whereHas('cursos', fn ($q) => $q->whereDate('fecha_fin', '>=', $referencia->toDateString()))
            ->orderByDesc('id')
            ->first();

        $contrato ??= ContratoDocente::create([
            'persona_id' => $asignacion->persona_id,
            'empresa_id' => $asignacion->empresa_id,
            'fecha_alta' => $referencia->toDateString(),
        ]);

        $asignacion->update(['contrato_docente_id' => $contrato->id]);
        $asignacion->setRelation('contrato', $contrato);

        return $contrato;
    }

    /**
     * Si el curso todavía no está en ningún contrato (datos de antes de los contratos, o creado por otra vía),
     * lo mete en el que le toca. Así nunca sale un anexo o un contrato "sin número".
     */
    public function asegurarContrato(CursoDocente $asignacion): void
    {
        if ($asignacion->contrato_docente_id || ! $this->hayTabla(self::TABLA_CONTRATOS)) {
            return;
        }

        // Con la fecha en que se habría asignado: el inicio del curso, o hoy si empieza más tarde
        $this->asignarContrato($asignacion, $asignacion->fecha_inicio->lt(today()) ? $asignacion->fecha_inicio->copy() : today());
    }

    /* ------------------------------------------------------------------ */
    /*  Documentos para imprimir                                           */
    /* ------------------------------------------------------------------ */

    /** Datos del contrato para imprimir: partes, cursos con su horario y retribución, y los cambios. */
    public function datosImprimir(ContratoDocente $contrato): array
    {
        $contrato->load(['persona', 'empresa', 'cursos.curso.formacion', 'cursos.curso.centro']);
        $ids = $contrato->cursos->pluck('id');

        $horarios = [];
        foreach ($contrato->cursos as $a) {
            $sesiones      = $this->disponibilidad->sesionesCurso($a->curso);
            $h             = $this->horarioActual($a, $sesiones);
            $horarios[$a->id] = $this->disponibilidad->textoHorario($h['dias'], $h['ini'], $h['fin']);
        }

        return [
            'contrato'       => $contrato,
            'persona'        => $contrato->persona,
            'empresa'        => $contrato->empresa,
            // Datos del contrato: los del primer curso (son los mismos en todos los de la misma empresa)
            'datos'          => $contrato->cursos->first(),
            'horarios'       => $horarios,
            'retribuciones'  => DB::table('tipo_retribucion')->whereIn('curso_docente_id', $ids)
                ->orderByDesc('fecha')->get()->groupBy('curso_docente_id')->map->first(),
            'modificaciones' => $this->hayTabla(self::TABLA)
                ? CursoDocenteModificacion::with('cursoDocente.curso.formacion')->whereIn('curso_docente_id', $ids)
                    ->orderBy('fecha_efecto')->orderBy('id')->get()
                : collect(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Pantalla de modificar                                              */
    /* ------------------------------------------------------------------ */

    public function datosModificar(CursoDocente $asignacion): array
    {
        $this->asegurarContrato($asignacion);
        $asignacion->loadMissing(['curso.formacion', 'persona', 'empresa', 'contrato']);
        $curso = $asignacion->curso;

        $sesionesCurso    = $this->disponibilidad->sesionesCurso($curso);
        $horarioActual    = $this->horarioActual($asignacion, $sesionesCurso);
        $sesionesActuales = $this->sesionesActuales($asignacion, $sesionesCurso, $horarioActual);
        $fechaEfecto      = max(today()->toDateString(), $asignacion->fecha_inicio->toDateString());
        $horasCurso       = $this->limites->horasTotales($curso);
        $otros            = $this->horasOtrosDocentes($asignacion);

        return [
            'asignacion'       => $asignacion,
            'persona'          => $asignacion->persona,
            'curso'            => $curso,
            'sesionesCurso'    => $sesionesCurso,
            'ocupadas'         => $this->disponibilidad->ocupadas($curso, [$asignacion->persona_id], $sesionesCurso)[$asignacion->persona_id] ?? [],
            'horarioActual'    => $horarioActual,
            'sesionesActuales' => $sesionesActuales,
            'fechaEfecto'      => $fechaEfecto,
            'impartidas'       => $this->horasAntesDe($sesionesActuales, $fechaEfecto),
            'horasCurso'       => $horasCurso,
            'horasOtros'       => $otros,
            'maximo'           => $horasCurso > 0 ? round($horasCurso - $otros, 2) : null,
            'historial'        => $this->hayTabla() ? $asignacion->modificaciones()->with('registradoPor')->get() : collect(),
            'hayTabla'         => $this->hayTabla(),
        ];
    }

    /**
     * Guarda un cambio de horas. $datos ya validados en el controlador:
     * fecha_efecto, fecha_fin, horas_presenciales, horas_virtuales, horario_dias, horario_inicio, horario_fin, motivo.
     *
     * @throws DomainException con el motivo si el cambio no es válido
     */
    public function modificar(CursoDocente $asignacion, array $datos, ?UploadedFile $anexo, int $registradoPor): CursoDocenteModificacion
    {
        if (! $this->hayTabla()) {
            throw new DomainException('Falta la tabla del historial: ejecuta database/sql/2026_12_04_contratos_docentes.sql en la base de datos.');
        }

        $this->asegurarContrato($asignacion);
        $asignacion->loadMissing('curso');
        $curso = $asignacion->curso;

        if ($asignacion->fecha_fin->lt(today())) {
            throw new DomainException('Este curso ya ha terminado: sus horas no se pueden modificar.');
        }
        if ($asignacion->contrato_docente_id && $asignacion->contrato?->fechaFin()?->lt(today())) {
            throw new DomainException('El contrato está finalizado: no se puede modificar.');
        }

        $efecto   = Carbon::parse($datos['fecha_efecto'])->toDateString();
        $finNuevo = Carbon::parse($datos['fecha_fin'])->toDateString();
        $inicio   = $asignacion->fecha_inicio->toDateString();

        if ($finNuevo < $inicio) {
            throw new DomainException('La fecha de fin no puede ser anterior al inicio del contrato (' . $asignacion->fecha_inicio->format('d/m/Y') . ').');
        }
        if ($curso?->fecha_fin && $finNuevo > Carbon::parse($curso->fecha_fin)->toDateString()) {
            throw new DomainException('El contrato no puede acabar después que el curso (' . Carbon::parse($curso->fecha_fin)->format('d/m/Y') . ').');
        }
        if ($efecto < $inicio || $efecto > $finNuevo) {
            throw new DomainException('La fecha desde la que se aplica el cambio tiene que estar dentro del contrato.');
        }

        $presenciales = round((float) ($datos['horas_presenciales'] ?? 0), 2);
        $virtuales    = round((float) ($datos['horas_virtuales'] ?? 0), 2);
        $nuevas       = round($presenciales + $virtuales, 2);
        $actuales     = round((float) $asignacion->numero_horas, 2);

        if ($nuevas <= 0) {
            throw new DomainException('El contrato tiene que tener alguna hora.');
        }

        $sesionesCurso = $this->disponibilidad->sesionesCurso($curso);
        $horarioAntes  = $this->horarioActual($asignacion, $sesionesCurso);
        $dias          = $this->disponibilidad->diasDesdeTexto($datos['horario_dias']);
        $ini           = $datos['horario_inicio'];
        $fin           = $datos['horario_fin'];

        $mismoHorario = $dias === $horarioAntes['dias'] && $ini === $horarioAntes['ini'] && $fin === $horarioAntes['fin'];
        if ($nuevas === $actuales && $finNuevo === $asignacion->fecha_fin->toDateString() && $mismoHorario) {
            throw new DomainException('No has cambiado nada: las horas, la fecha de fin y el horario son los mismos.');
        }

        // No puede quedarse con menos horas de las que ya ha dado
        $impartidas = $this->horasAntesDe($this->sesionesActuales($asignacion, $sesionesCurso, $horarioAntes), $efecto);
        if ($nuevas < $impartidas) {
            throw new DomainException('No puede bajar de ' . $this->horas($impartidas) . ' h: son las horas que ya habrá impartido antes del '
                . Carbon::parse($efecto)->format('d/m/Y') . '.');
        }

        // Entre todos los docentes no pueden pasarse de las horas del curso
        $horasCurso = $this->limites->horasTotales($curso);
        $otros      = $this->horasOtrosDocentes($asignacion);
        if ($horasCurso > 0 && $nuevas + $otros > $horasCurso) {
            throw new DomainException('Se pasa del curso: tiene ' . $this->horas($horasCurso) . ' h y entre todos los docentes sumarían '
                . $this->horas($nuevas + $otros) . ' h (los demás ya tienen ' . $this->horas($otros) . ' h).');
        }

        // El horario nuevo, desde la fecha de efecto, no puede pisarse con sus otros cursos
        $choques = $this->disponibilidad->choquesDe($curso, (int) $asignacion->persona_id, $dias, $ini, $fin, $efecto, $finNuevo);
        if ($choques !== []) {
            throw new DomainException('Con ese horario ya tiene clase en otro curso: ' . $this->disponibilidad->textoChoques($choques) . '.');
        }

        $guardar = function (?string $ruta) use ($asignacion, $datos, $efecto, $finNuevo, $presenciales, $virtuales, $nuevas, $actuales, $horarioAntes, $dias, $ini, $fin, $registradoPor) {
            return DB::transaction(function () use ($asignacion, $datos, $efecto, $finNuevo, $presenciales, $virtuales, $nuevas, $actuales, $horarioAntes, $dias, $ini, $fin, $registradoPor, $ruta) {
                $modificacion = CursoDocenteModificacion::create([
                    'curso_docente_id'           => $asignacion->id,
                    'fecha_efecto'               => $efecto,
                    'numero_horas_antes'         => $actuales,
                    'numero_horas_despues'       => $nuevas,
                    // Si no estaban rellenas: todo presencial y 0 virtuales (igual que propone la pantalla)
                    'horas_presenciales_antes'   => $asignacion->horas_presenciales ?? round($actuales - (float) ($asignacion->horas_virtuales ?? 0), 2),
                    'horas_presenciales_despues' => $presenciales,
                    'horas_virtuales_antes'      => $asignacion->horas_virtuales ?? 0,
                    'horas_virtuales_despues'    => $virtuales,
                    'fecha_fin_antes'            => $asignacion->fecha_fin->toDateString(),
                    'fecha_fin_despues'          => $finNuevo,
                    'horario_antes'              => $this->disponibilidad->textoHorario($horarioAntes['dias'], $horarioAntes['ini'], $horarioAntes['fin']),
                    'horario_despues'            => $this->disponibilidad->textoHorario($dias, $ini, $fin),
                    'motivo'                     => trim($datos['motivo']),
                    'documento'                  => $ruta,
                    'registrado_por'             => $registradoPor,
                    'registrado_en'              => now(),
                ]);

                $asignacion->update([
                    'numero_horas'       => $nuevas,
                    'horas_presenciales' => $presenciales,
                    'horas_virtuales'    => $virtuales,
                    'fecha_fin'          => $finNuevo,
                ]);

                // docente_calendario no tiene fechas: se sustituye por el horario nuevo.
                // Las sesiones fecha a fecha dejan de valer: a partir de ahora manda el horario semanal.
                if (Schema::hasTable('docente_sesion')) {
                    DB::table('docente_sesion')->where('curso_docente_id', $asignacion->id)->delete();
                }
                DB::table('docente_calendario')->where('curso_docente_id', $asignacion->id)->delete();
                DB::table('docente_calendario')->insert($this->disponibilidad->filasCalendario($asignacion->id, $dias, $ini, $fin));

                return $modificacion;
            });
        };

        if (! $anexo) {
            return $guardar(null);
        }

        // Si falla la base de datos, se borra el archivo subido
        $ruta = $anexo->store("docentes/{$asignacion->persona_id}/contratos", self::DISCO);
        try {
            return $guardar($ruta);
        } catch (Throwable $e) {
            Storage::disk(self::DISCO)->delete($ruta);
            throw $e;
        }
    }

    public function descargarAnexo(CursoDocenteModificacion $modificacion)
    {
        abort_unless($modificacion->documento && Storage::disk(self::DISCO)->exists($modificacion->documento), 404);

        $extension = pathinfo($modificacion->documento, PATHINFO_EXTENSION);

        return Storage::disk(self::DISCO)->response(
            $modificacion->documento,
            'anexo-contrato-' . $modificacion->fecha_efecto->format('Y-m-d') . ($extension ? ".{$extension}" : '')
        );
    }

    /* ------------------------------------------------------------------ */
    /*  Cálculo                                                            */
    /* ------------------------------------------------------------------ */

    /** Horario semanal vigente: el de docente_calendario o, si no tiene, el del curso. {dias, ini, fin} */
    public function horarioActual(CursoDocente $asignacion, array $sesionesCurso): array
    {
        $filas = DB::table('docente_calendario')->where('curso_docente_id', $asignacion->id)
            ->get(['dia_semana', 'hora_inicio', 'hora_fin']);

        if ($filas->isEmpty()) {
            return $this->disponibilidad->horarioPropuesto(
                $this->disponibilidad->entreFechas($sesionesCurso, $asignacion->fecha_inicio->toDateString(), $asignacion->fecha_fin->toDateString())
            );
        }

        return [
            'dias' => $this->disponibilidad->diasDesdeTexto($filas->pluck('dia_semana')->implode(',')),
            'ini'  => substr((string) $filas->min('hora_inicio'), 0, 5),
            'fin'  => substr((string) $filas->max('hora_fin'), 0, 5),
        ];
    }

    /** Sesiones que da con el horario vigente, dentro de las fechas del contrato. [{fecha, dow, ini, fin}] */
    public function sesionesActuales(CursoDocente $asignacion, array $sesionesCurso, array $horario): array
    {
        return $this->disponibilidad->sesionesDocente(
            $this->disponibilidad->entreFechas($sesionesCurso, $asignacion->fecha_inicio->toDateString(), $asignacion->fecha_fin->toDateString()),
            $horario['dias'],
            $horario['ini'],
            $horario['fin'],
        );
    }

    /** Horas de las sesiones anteriores a una fecha "Y-m-d" (sin incluirla). */
    public function horasAntesDe(array $sesiones, string $fecha): float
    {
        return $this->disponibilidad->horasDeSesiones(array_filter($sesiones, fn ($s) => $s['fecha'] < $fecha));
    }

    /** Horas que tienen los demás docentes del mismo curso. */
    public function horasOtrosDocentes(CursoDocente $asignacion): float
    {
        return round((float) CursoDocente::where('curso_id', $asignacion->curso_id)
            ->where('id', '!=', $asignacion->id)
            ->sum('numero_horas'), 2);
    }

    /** [texto, clases de Tailwind] del contrato según sus cursos */
    private function estadoContrato(Collection $cursos, int $cambios): array
    {
        $hoy = today();

        return match (true) {
            $cursos->every(fn ($a) => $a->fecha_fin->lt($hoy))    => ['Finalizado', 'border-stone-200 bg-stone-100 text-slate-600'],
            $cambios > 0                                          => ['Modificado · ' . $cambios . ($cambios === 1 ? ' cambio' : ' cambios'), 'border-amber-200 bg-amber-50 text-amber-900'],
            $cursos->every(fn ($a) => $a->fecha_inicio->gt($hoy)) => ['Próximo', 'border-sky-200 bg-sky-50 text-sky-800'],
            default                                               => ['En vigor', 'border-emerald-200 bg-emerald-50 text-emerald-800'],
        };
    }

    private function hayTabla(string $tabla = self::TABLA): bool
    {
        static $hay = [];

        return $hay[$tabla] ??= Schema::hasTable($tabla);
    }

    private function horas(float $h): string
    {
        return rtrim(rtrim(number_format($h, 2, ',', '.'), '0'), ',');
    }
}
