<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\CursoDocente;
use App\Models\Enums\Modalidad;
use DomainException;
use Illuminate\Support\Carbon;


class LimitesImparticionService
{
    public function duracionMinima(): float
    {
        return (float) config('fundae.duracion_minima', 2);
    }

    public function horasDiaMaximas(): float
    {
        return (float) config('fundae.horas_dia_maximas', 8);
    }

    // Horas totales de la acción según su modalidad
    public function horasTotales(Curso $curso): float
    {
        $modalidad = $curso->modalidad?->value ?? Modalidad::Presencial->value;
        $presenciales = $modalidad === Modalidad::Teleformacion->value ? 0.0 : (float) $curso->horas_presenciales;
        $tele = $modalidad === Modalidad::Presencial->value ? 0.0 : (float) $curso->horas_teleformacion;

        return round($presenciales + $tele, 2);
    }

    // Una sola jornada: empieza y acaba el mismo día (entonces no hay máximo de horas diarias)
    public function unaSolaJornada(Curso $curso): bool
    {
        return $curso->fecha_inicio && $curso->fecha_fin
            && Carbon::parse($curso->fecha_inicio)->isSameDay(Carbon::parse($curso->fecha_fin));
    }

    /**
     * Máximo de participantes del grupo y en qué se basa.
     * ['maximo' => int, 'tutores' => int|null, 'texto' => '30 por grupo' | '80 por tutor × 2 tutores']
     */
    public function plazas(Curso $curso): array
    {
        if (($curso->modalidad?->value ?? Modalidad::Presencial->value) === Modalidad::Teleformacion->value) {
            $porTutor = (int) config('fundae.participantes_por_tutor', 80);
            $tutores = CursoDocente::where('curso_id', $curso->id)->distinct()->count('persona_id');
            $n = max(1, $tutores);

            return [
                'maximo'  => $porTutor * $n,
                'tutores' => $tutores,
                'texto'   => "$porTutor por tutor" . ($tutores > 1 ? " × $tutores tutores" : ($tutores === 0 ? ' (aún sin tutor)' : '')),
            ];
        }

        $max = (int) config('fundae.participantes_presencial', 30);

        return ['maximo' => $max, 'tutores' => null, 'texto' => "$max por grupo"];
    }

    /* ------------------------------------------------------------------ */
    /*  Comprobaciones que impiden guardar                                 */
    /* ------------------------------------------------------------------ */

    public function comprobarDuracion(Curso $curso): void
    {
        $horas = $this->horasTotales($curso);
        if ($horas < $this->duracionMinima()) {
            throw new DomainException('La acción dura ' . $this->horas($horas) . ': FUNDAE no admite acciones de menos de '
                . $this->horas($this->duracionMinima()) . '.');
        }
    }

    // Todas las sesiones del calendario (tras crear, editar o generar días)
    public function comprobarCalendario(Curso $curso): void
    {
        if ($this->unaSolaJornada($curso)) {
            return;
        }

        $largas = $curso->calendario()->orderBy('fecha')->get()
            ->filter(fn ($s) => $s->horas() > $this->horasDiaMaximas() + 0.001);

        if ($largas->isNotEmpty()) {
            $primera = $largas->first();
            $mas = $largas->count() > 1 ? ' (y ' . ($largas->count() - 1) . ' ' . ($largas->count() === 2 ? 'sesión más' : 'sesiones más') . ')' : '';

            throw new DomainException('La sesión del ' . $primera->fecha->format('d/m/Y') . ' tiene ' . $this->horas($primera->horas())
                . $mas . ': FUNDAE admite ' . $this->horas($this->horasDiaMaximas()) . ' al día como máximo, salvo que toda la acción sea una sola jornada.');
        }
    }

    // Antes de matricular: $nuevos = alumnos que se van a añadir (sin contar los que ya estaban)
    public function comprobarPlazas(Curso $curso, int $nuevos): void
    {
        if ($nuevos <= 0) {
            return;
        }

        $actuales = CursoAlumno::where('curso_id', $curso->id)->count();
        $plazas = $this->plazas($curso);

        if ($actuales + $nuevos > $plazas['maximo']) {
            $libres = max(0, $plazas['maximo'] - $actuales);
            throw new DomainException('El grupo tendría ' . ($actuales + $nuevos) . ' participantes y FUNDAE admite ' . $plazas['texto']
                . ' (máximo ' . $plazas['maximo'] . '). ' . ($libres > 0 ? "Quedan $libres plazas." : 'No quedan plazas.')
                . ($plazas['tutores'] !== null ? ' Con otro tutor caben más.' : ''));
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Informe (sin lanzar)                                               */
    /* ------------------------------------------------------------------ */

    // Lista de incumplimientos del curso tal como está ahora (vacía si cumple todo)
    public function problemas(Curso $curso): array
    {
        $problemas = [];

        $horas = $this->horasTotales($curso);
        if ($horas < $this->duracionMinima()) {
            $problemas[] = 'Dura ' . $this->horas($horas) . ' (mínimo ' . $this->horas($this->duracionMinima()) . ').';
        }

        if (! $this->unaSolaJornada($curso)) {
            $largas = $curso->calendario()->get()->filter(fn ($s) => $s->horas() > $this->horasDiaMaximas() + 0.001);
            if ($largas->isNotEmpty()) {
                $problemas[] = $largas->count() . ' ' . ($largas->count() === 1 ? 'sesión' : 'sesiones') . ' de más de '
                    . $this->horas($this->horasDiaMaximas()) . ' (' . $largas->map(fn ($s) => $s->fecha->format('d/m'))->implode(', ') . ').';
            }
        }

        $alumnos = CursoAlumno::where('curso_id', $curso->id)->count();
        $plazas = $this->plazas($curso);
        if ($alumnos > $plazas['maximo']) {
            $problemas[] = "$alumnos participantes (máximo {$plazas['texto']}).";
        }

        return $problemas;
    }

    private function horas(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',') . ' h';
    }
}
