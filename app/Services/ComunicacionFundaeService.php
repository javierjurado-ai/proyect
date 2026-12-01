<?php

namespace App\Services;

use App\Models\ComunicacionFundae;
use App\Models\Curso;
use App\Models\Enums\Tipo;
use Illuminate\Support\Carbon;

/**
 * Comunicaciones del grupo a FUNDAE. Se generan solas con lo que pasa en el curso:
 *  - al crearlo: inicio (como mínimo 2 días naturales antes del comienzo);
 *  - al cambiar fechas, horario, aula o sesiones: si el inicio ya se comunicó, una modificación;
 *    si no, solo se mueve la fecha límite del inicio;
 *  - al cancelarlo: cancelación (o se borran las pendientes si no se había comunicado nada);
 *  - al cerrar el grupo: finalización (la bonificación se aplica como tarde en el recibo de diciembre).
 * El coordinador las hace en la aplicación de FUNDAE y aquí las marca como enviadas con su justificante.
 */
class ComunicacionFundaeService
{
    // Campos del curso que hay que comunicar si cambian
    public const CAMPOS = ['fecha_inicio', 'fecha_fin', 'hora_inicio', 'hora_final', 'aula', 'centro_id', 'modalidad'];

    public function alCrear(Curso $curso): void
    {
        if (! $curso->fecha_inicio || $curso->comunicacionesFundae()->where('tipo', Tipo::Inicio->value)->exists()) {
            return;
        }

        $curso->comunicacionesFundae()->create([
            'tipo'         => Tipo::Inicio,
            'fecha_limite' => $this->limiteInicio($curso),
        ]);
    }

    /**
     * Tras guardar el curso. $antes: valores de self::CAMPOS antes del cambio.
     */
    public function alCambiarCurso(Curso $curso, array $antes): void
    {
        $cambios = [];
        $fecha = fn ($v) => $v ? Carbon::parse($v)->format('d/m/Y') : '—';
        $hora = fn ($v) => $v ? substr((string) $v, 0, 5) : '—';
        $valor = fn ($v) => $v instanceof \BackedEnum ? $v->value : $v;

        $antesInicio = $antes['fecha_inicio'] ?? null;
        $antesFin = $antes['fecha_fin'] ?? null;
        if ($fecha($antesInicio) !== $fecha($curso->fecha_inicio) || $fecha($antesFin) !== $fecha($curso->fecha_fin)) {
            $cambios[] = 'Fechas: ' . $fecha($antesInicio) . '–' . $fecha($antesFin) . ' → ' . $fecha($curso->fecha_inicio) . '–' . $fecha($curso->fecha_fin);
        }
        if ($hora($antes['hora_inicio'] ?? null) !== $hora($curso->hora_inicio) || $hora($antes['hora_final'] ?? null) !== $hora($curso->hora_final)) {
            $cambios[] = 'Horario: ' . $hora($antes['hora_inicio'] ?? null) . '–' . $hora($antes['hora_final'] ?? null) . ' → ' . $hora($curso->hora_inicio) . '–' . $hora($curso->hora_final);
        }
        if ((string) ($antes['aula'] ?? '') !== (string) $curso->aula || (string) ($antes['centro_id'] ?? '') !== (string) $curso->centro_id) {
            $cambios[] = 'Lugar: ' . ($antes['aula'] ?: '—') . ' → ' . ($curso->aula ?: '—');
        }
        if ((string) $valor($antes['modalidad'] ?? '') !== (string) $valor($curso->modalidad)) {
            $cambios[] = 'Modalidad: ' . $valor($antes['modalidad'] ?? '—') . ' → ' . $valor($curso->modalidad);
        }

        if ($cambios) {
            $afectada = collect([$antesInicio, $curso->fecha_inicio])->filter()->map(fn ($f) => Carbon::parse($f))->min();
            $this->registrarCambio($curso, $cambios, $afectada);
        }
    }

    // Cambios en una sesión del calendario: texto del cambio y fecha de la sesión
    public function alCambiarSesion(Curso $curso, string $cambio, $fechaSesion): void
    {
        $this->registrarCambio($curso, [$cambio], $fechaSesion ? Carbon::parse($fechaSesion) : null);
    }

    public function alCancelar(Curso $curso, ?string $motivo): void
    {
        $inicioEnviado = $curso->comunicacionesFundae()->where('tipo', Tipo::Inicio->value)->whereNotNull('fecha_envio')->exists();

        // Lo pendiente ya no se comunica
        $curso->comunicacionesFundae()->whereNull('fecha_envio')->delete();

        if ($inicioEnviado) {
            $curso->comunicacionesFundae()->create([
                'tipo'         => Tipo::Cancelacion,
                'fecha_limite' => max(today(), $curso->fecha_inicio?->copy()->subDay() ?? today()),
                'detalle'      => $motivo ? 'Motivo: ' . $motivo : null,
            ]);
        }
    }

    public function alCerrar(Curso $curso, int $finalizados, int $matriculados): void
    {
        if ($curso->comunicacionesFundae()->where('tipo', Tipo::Finalizacion->value)->exists()) {
            return;
        }

        $curso->comunicacionesFundae()->create([
            'tipo'         => Tipo::Finalizacion,
            // Se puede bonificar hasta el recibo de liquidación de diciembre del ejercicio
            'fecha_limite' => ($curso->fecha_fin ?? today())->copy()->endOfYear()->toDateString(),
            'detalle'      => "$finalizados de $matriculados participantes finalizan (75 % o más de asistencia).",
        ]);
    }

    // Al reabrir un grupo cerrado: la finalización pendiente desaparece
    public function alReabrir(Curso $curso): void
    {
        $curso->comunicacionesFundae()->where('tipo', Tipo::Finalizacion->value)->whereNull('fecha_envio')->delete();
    }

    private function registrarCambio(Curso $curso, array $cambios, ?Carbon $afectada): void
    {
        if ($curso->cancelado_at || $curso->cerrado_at) {
            return;
        }

        $inicio = $curso->comunicacionesFundae()->where('tipo', Tipo::Inicio->value)->first();
        if (! $inicio) {
            $this->alCrear($curso);

            return;
        }

        // El inicio aún no se ha comunicado: basta con comunicarlo ya con los datos nuevos
        if (! $inicio->enviada()) {
            $inicio->update(['fecha_limite' => $this->limiteInicio($curso)]);

            return;
        }

        // Comunicado: hay que comunicar la modificación antes de la fecha afectada
        $limite = max(today(), ($afectada ?? today())->copy()->subDay());
        $pendiente = $curso->comunicacionesFundae()->where('tipo', Tipo::Modificacion->value)->whereNull('fecha_envio')->first();
        $hoy = today()->format('d/m');
        $texto = collect($cambios)->map(fn ($c) => "[$hoy] $c")->implode("\n");

        if ($pendiente) {
            $pendiente->update([
                'detalle'      => mb_substr(trim($pendiente->detalle . "\n" . $texto), -500),
                'fecha_limite' => min($pendiente->fecha_limite ?? $limite, $limite),
            ]);
        } else {
            $curso->comunicacionesFundae()->create(['tipo' => Tipo::Modificacion, 'fecha_limite' => $limite, 'detalle' => mb_substr($texto, 0, 500)]);
        }
    }

    private function limiteInicio(Curso $curso): string
    {
        return $curso->fecha_inicio->copy()->subDays((int) config('fundae.dias_comunicar_inicio', 2))->toDateString();
    }
}
