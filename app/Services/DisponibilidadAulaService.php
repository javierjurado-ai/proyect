<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\CursoCalendario;
use App\Models\Enums\Modalidad;
use DomainException;

/**
 * Comprueba que el aula de un curso no esté ocupada por otro curso del mismo centro
 * el mismo día y en horas que se solapan (09:00–14:00 y 14:00–16:00 no chocan).
 *
 * Se compara con las sesiones reales del calendario (curso_calendario), así que un curso de
 * lunes, miércoles y viernes puede convivir con otro de martes y jueves aunque sus fechas se crucen.
 */
class DisponibilidadAulaService
{
    /**
     * Lanza DomainException si alguna sesión del curso choca con las de otro curso.
     * Hay que llamarlo cuando el calendario del curso ya está guardado (dentro de la transacción).
     * Se compara con todos los cursos, sean del coordinador que sea. Los cancelados no cuentan.
     */
    public function comprobarLibre(Curso $curso): void
    {
        $aula = trim((string) $curso->aula);

        // Teleformación no usa aula; sin aula o sin centro no hay nada que comprobar
        if ($aula === '' || ! $curso->centro_id || $curso->modalidad?->value === Modalidad::Teleformacion->value) {
            return;
        }

        // Los días de teleformación de un curso mixto no ocupan el aula
        $propias = $curso->calendario()->get()->reject(fn ($s) => $s->esTeleformacion($curso))->values();

        if ($propias->isEmpty()) {
            return;
        }

        // Sesiones de otros cursos, en el mismo centro y aula, en los días de este curso
        $otras = CursoCalendario::query()
            ->join('curso', 'curso.id', '=', 'curso_calendario.curso_id')
            ->where('curso.id', '!=', $curso->id)
            ->where('curso.centro_id', $curso->centro_id)
            ->where('curso.aula', $aula)
            ->whereNull('curso.cancelado_at')
            ->where(fn ($q) => $q->whereNull('curso_calendario.modalidad')->orWhere('curso_calendario.modalidad', '!=', 'TELEFORMACION'))
            ->whereIn('curso_calendario.fecha', $propias->map(fn ($s) => $s->fecha->toDateString())->all())
            ->select('curso_calendario.*', 'curso.codigo_accion', 'curso.codigo_grupo')
            ->get()
            ->groupBy(fn ($o) => $o->fecha->toDateString());

        $choques = [];

        foreach ($propias as $sesion) {
            foreach ($otras[$sesion->fecha->toDateString()] ?? [] as $otra) {
                if ($this->seSolapan($this->tramos($sesion), $this->tramos($otra))) {
                    $choques[] = $otra;
                }
            }
        }

        if (! $choques) {
            return;
        }

        $curso->loadMissing('centro');

        $primero = $choques[0];
        $mas = count($choques) - 1;

        throw new DomainException(
            'El aula «' . $aula . '»'
            . ($curso->centro ? ' del centro «' . $curso->centro->nombre . '»' : '')
            . ' ya está ocupada por el curso ' . $primero->codigo_accion . '/' . $primero->codigo_grupo
            . ' el ' . $primero->fecha->format('d/m/Y') . ' (' . $primero->horario() . ')'
            . ($mas > 0 ? ' y en ' . $mas . ($mas === 1 ? ' sesión más' : ' sesiones más') : '')
            . '. Elige otra aula u otro horario.'
        );
    }

    // Tramos de la sesión en minutos desde medianoche: [[inicio, fin], ...] (uno, o dos si es turno partido)
    private function tramos(CursoCalendario $sesion): array
    {
        $tramos = [];

        foreach ([[$sesion->hora_inicio1, $sesion->hora_fin1], [$sesion->hora_inicio2, $sesion->hora_fin2]] as [$inicio, $fin]) {
            if ($inicio && $fin) {
                $tramos[] = [$this->minutos($inicio), $this->minutos($fin)];
            }
        }

        return $tramos;
    }

    // "09:30" o "09:30:00" → 570
    private function minutos(string $hora): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($hora, 0, 5)));

        return $h * 60 + $m;
    }

    // Hay choque si algún tramo de uno empieza antes de que acabe uno del otro, y viceversa
    private function seSolapan(array $a, array $b): bool
    {
        foreach ($a as [$inicioA, $finA]) {
            foreach ($b as [$inicioB, $finB]) {
                if ($inicioA < $finB && $inicioB < $finA) {
                    return true;
                }
            }
        }

        return false;
    }
}