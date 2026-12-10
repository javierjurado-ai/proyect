<?php

namespace App\Services;

use App\Models\Coste;
use App\Models\CreditoFormativo;
use App\Models\Curso;
use App\Models\Empresa;
use App\Models\GrupoMercantil;
use App\Models\Enums\EstadoPresupuesto;
use App\Models\Enums\Modalidad;
use App\Models\Enums\NivelFormacion;
use App\Models\GrupoEmpresa;
use App\Models\Presupuesto;

/**
 * Cálculos comerciales de la formación bonificada (parámetros en config/fundae.php).
 *
 * - Máximo bonificable por módulos: alumnos × horas × módulo (presencial / teleformación, básico / superior).
 * - Cofinanciación privada mínima y límite de costes de organización según la plantilla.
 * - Crédito disponible estimado de la empresa: total − max(consumido, imputado en cursos) − comprometido
 *   (presupuestos aceptados que aún no son curso).
 * Son estimaciones para vender: el dato bueno es el de la aplicación de FUNDAE.
 */
class ComercialService
{
    public function modulo(string $modalidad, ?string $nivel): float
    {
        $nivel = $nivel ?: NivelFormacion::Basico->value;

        return (float) (config("fundae.modulos.$modalidad.$nivel") ?? 0);
    }

    // Máximo bonificable por módulos económicos
    public function maximoModulos(int $alumnos, float $horas, ?string $modalidad, ?string $nivel, float $horasTele = 0): float
    {
        $modalidad = $modalidad ?: Modalidad::Presencial->value;
        if ($modalidad === Modalidad::Mixta->value) {
            $tele = min($horas, max(0, $horasTele));
            $porAlumno = ($horas - $tele) * $this->modulo('PRESENCIAL', $nivel) + $tele * $this->modulo('TELEFORMACION', $nivel);
        } else {
            $porAlumno = $horas * $this->modulo($modalidad, $nivel);
        }

        return round($alumnos * $porAlumno, 2);
    }

    // Porcentaje por tramos de plantilla de config/fundae.php
    private function tramo(string $clave, ?int $trabajadores): ?float
    {
        if ($trabajadores === null) {
            return null;
        }
        foreach (config("fundae.$clave") as $hasta => $pct) {
            if ($trabajadores <= $hasta) {
                return (float) $pct;
            }
        }

        return null;
    }

    /**
     * Plantilla de la empresa para los tramos de cofinanciación y organización: la plantilla media
     * del crédito de ese año (dato de FUNDAE) y, si no está, el total de trabajadores de la empresa.
     */
    public function plantilla(Empresa $empresa, int $anio): ?int
    {
        $media = CreditoFormativo::where('empresa_id', $empresa->id)->where('año', $anio)->value('plantilla_media');

        return $media !== null ? (int) round((float) $media) : $empresa->total_trabajadores;
    }

    public function cofinanciacionPct(?int $trabajadores): ?float
    {
        return $this->tramo('cofinanciacion', $trabajadores);
    }

    public function organizacionMaximaPct(?int $trabajadores): float
    {
        return $this->tramo('organizacion_maxima', $trabajadores) ?? 10.0;
    }

    // Reparto propuesto del total en directos / indirectos / organización
    public function desglosePorDefecto(float $total, ?int $trabajadores = null): array
    {
        $ind = round($total * config('fundae.reparto_por_defecto.indirectos') / 100, 2);
        $org = round($total * min(config('fundae.reparto_por_defecto.organizacion'), $this->organizacionMaximaPct($trabajadores)) / 100, 2);

        return ['directos' => round($total - $ind - $org, 2), 'indirectos' => $ind, 'organizacion' => $org];
    }

    /**
     * Crédito de formación de una empresa en un año.
     * Devuelve: registrado, total, consumido, en_cursos, comprometido, disponible y, si comparte crédito
     * con un grupo de empresas, 'grupo' con el detalle (si no, null).
     *
     * Grupo de empresas: cada una puede gastar el crédito del conjunto (suma de todos menos lo que han
     * gastado todas), pero nunca más del 100 % de lo que ella cotiza por formación profesional.
     * Como cotización se usa la cuota de FP de su crédito (la del año anterior) si está anotada.
     */
    public function credito(Empresa $empresa, int $anio, ?int $excluirPresupuesto = null): array
    {
        $propio = $this->creditoPropio($empresa->id, $anio, $excluirPresupuesto);
        $propio['grupo'] = null;

        $grupo = $empresa->grupo_mercantil_id ? GrupoMercantil::with('empresas')->find($empresa->grupo_mercantil_id) : null;
        if (! $grupo || $grupo->empresas->count() < 2) {
            return $propio;
        }

        $miembros = $grupo->empresas->map(fn (Empresa $e) => ['empresa' => $e] + ($e->id === $empresa->id
            ? $propio
            : $this->creditoPropio($e->id, $anio, $excluirPresupuesto)));

        $total = $miembros->sum('total');
        $usado = $miembros->sum(fn ($m) => max($m['consumido'], $m['en_cursos']) + $m['comprometido']);
        $disponibleGrupo = round($total - $usado, 2);

        // Tope propio: lo que cotiza por FP menos lo que ya ha gastado ella
        $cuota = $propio['cuota_fp'];
        $usadoPropio = max($propio['consumido'], $propio['en_cursos']) + $propio['comprometido'];
        $limitePropio = $cuota !== null ? round($cuota - $usadoPropio, 2) : null;

        $disponible = $limitePropio !== null ? min($disponibleGrupo, $limitePropio) : $disponibleGrupo;

        return array_merge($propio, [
            'registrado' => $miembros->contains('registrado', true),
            'disponible' => round($disponible, 2),
            'grupo'      => [
                'id'             => $grupo->id,
                'nombre'         => $grupo->nombre,
                'empresas'       => $miembros->map(fn ($m) => [
                    'id'         => $m['empresa']->id,
                    'nombre'     => $m['empresa']->nombre,
                    'registrado' => $m['registrado'],
                    'total'      => $m['total'],
                    'usado'      => round(max($m['consumido'], $m['en_cursos']) + $m['comprometido'], 2),
                ])->values()->all(),
                'total'          => round($total, 2),
                'disponible'     => $disponibleGrupo,
                'cuota_fp'       => $cuota,
                'limite_propio'  => $limitePropio,
                // Qué le pone el tope a esta empresa: lo que queda en el grupo o su propia cotización
                'limitado_por'   => $limitePropio !== null && $limitePropio < $disponibleGrupo ? 'cotizacion' : 'grupo',
                'sin_registrar'  => $miembros->reject(fn ($m) => $m['registrado'])->map(fn ($m) => $m['empresa']->nombre)->values()->all(),
            ],
        ]);
    }

    // Crédito de una sola empresa, sin tener en cuenta su grupo
    private function creditoPropio(int $empresaId, int $anio, ?int $excluirPresupuesto = null): array
    {
        $credito = CreditoFormativo::where('empresa_id', $empresaId)->where('año', $anio)->first();

        $enCursos = (float) Coste::join('curso', 'curso.id', '=', 'coste.curso_id')
            ->where('coste.empresa_id', $empresaId)->whereYear('curso.fecha_inicio', $anio)
            ->whereNull('curso.cancelado_at')
            ->sum(\DB::raw('COALESCE(coste.bonificacion, coste.directos + coste.indirectos + coste.organizacion)'));

        $comprometido = (float) Presupuesto::where('empresa_id', $empresaId)
            ->where('estado_presupuesto', EstadoPresupuesto::Aceptado->value)
            ->whereRaw('COALESCE(fecha_inicio_prevista, fecha_bonificado) BETWEEN ? AND ?', ["$anio-01-01", "$anio-12-31"])
            ->whereNotIn('id', Curso::whereNotNull('presupuesto_id')->select('presupuesto_id'))
            ->when($excluirPresupuesto, fn ($q) => $q->where('id', '!=', $excluirPresupuesto))
            ->sum('importe_bonificado');

        $total = (float) ($credito?->importe_total ?? 0);
        $consumido = (float) ($credito?->importe_consumido ?? 0);

        return [
            'registrado'   => $credito !== null,
            'total'        => $total,
            'consumido'    => $consumido,
            'en_cursos'    => round($enCursos, 2),
            'comprometido' => round($comprometido, 2),
            'disponible'   => round($total - max($consumido, $enCursos) - $comprometido, 2),
            'cuota_fp'     => $credito?->cuota_fp_anterior !== null ? (float) $credito->cuota_fp_anterior : null,
        ];
    }

    /**
     * Todo lo que el presupuesto le cuenta al comercial y al cliente.
     */
    public function calcular(Presupuesto $p): array
    {
        $empresa = $p->empresa;
        $importe = (float) $p->importe_bonificado;
        $anio = ($p->fecha_inicio_prevista ?? $p->fecha_bonificado ?? today())->year;
        $trabajadores = $empresa ? $this->plantilla($empresa, $anio) : null;

        $maximo = $this->maximoModulos((int) $p->numero_alumnos, (float) $p->horas_totales, $p->modalidad?->value, $p->nivel?->value, (float) $p->horas_teleformacion);
        $credito = $empresa ? $this->credito($empresa, $anio, $p->id) : null;
        $cofPct = $this->cofinanciacionPct($trabajadores);

        $bonificable = min($importe, $maximo);
        if ($credito && $credito['registrado']) {
            $bonificable = min($bonificable, max(0, $credito['disponible']));
        }
        $bonificable = round(max(0, $bonificable), 2);

        $orgMax = $this->organizacionMaximaPct($trabajadores);
        $avisos = [];
        if ($importe > $maximo && $maximo > 0) {
            $avisos[] = 'El importe supera el máximo por módulos: ' . $this->euros($importe - $maximo) . ' no serían bonificables.';
        }
        if ($credito && ! $credito['registrado']) {
            $avisos[] = "La empresa no tiene crédito registrado en $anio: no se puede comprobar si le llega.";
        } elseif ($credito && $credito['disponible'] < min($importe, $maximo)) {
            $avisos[] = 'El crédito disponible estimado (' . $this->euros(max(0, $credito['disponible'])) . ') no cubre todo lo bonificable.';
        }
        if ($importe > 0 && (float) $p->coste_organizacion > $importe * $orgMax / 100 + 0.01) {
            $avisos[] = "Los costes de organización superan el $orgMax % del total que permite la plantilla de la empresa.";
        }
        if ($importe > 0 && (float) $p->coste_indirectos > $importe * 0.10 + 0.01) {
            $avisos[] = 'Los costes indirectos superan el 10 % del coste total.';
        }
        if ($empresa && ! $empresa->tieneEncomienda()) {
            $avisos[] = 'La empresa no tiene firmado el contrato de encomienda.';
        }

        return [
            'modulo'           => $p->modalidad === Modalidad::Mixta ? null : $this->modulo($p->modalidad?->value ?? 'PRESENCIAL', $p->nivel?->value),
            'maximo'           => $maximo,
            'credito'          => $credito,
            'anio'             => $anio,
            'bonificable'      => $bonificable,
            'a_cargo_empresa'  => round(max(0, $importe - $bonificable), 2),
            'cofinanciacion'   => $cofPct,
            'cofinanciacion_importe' => $cofPct !== null ? round($importe * $cofPct / 100, 2) : null,
            'organizacion_max' => $orgMax,
            'avisos'           => $avisos,
        ];
    }

    // Al crear o cambiar el curso desde un presupuesto: su empresa entra en el curso con el precio pactado
    public function vincularPresupuesto(Curso $curso, ?Presupuesto $presupuesto = null): void
    {
        $presupuesto ??= $curso->presupuesto_id ? Presupuesto::find($curso->presupuesto_id) : null;
        if (! $presupuesto?->empresa_id) {
            return;
        }

        GrupoEmpresa::firstOrCreate(['curso_id' => $curso->id, 'empresa_id' => $presupuesto->empresa_id]);

        $desglose = $presupuesto->coste_directos !== null
            ? ['directos' => (float) $presupuesto->coste_directos, 'indirectos' => (float) $presupuesto->coste_indirectos, 'organizacion' => (float) $presupuesto->coste_organizacion]
            : $this->desglosePorDefecto((float) $presupuesto->importe_bonificado, $presupuesto->empresa
                ? $this->plantilla($presupuesto->empresa, ($presupuesto->fecha_inicio_prevista ?? $presupuesto->fecha_bonificado ?? today())->year)
                : null);

        $coste = Coste::firstOrNew(['curso_id' => $curso->id, 'empresa_id' => $presupuesto->empresa_id]);
        // No pisa un precio ya puesto a mano
        if (! $coste->exists || (float) $coste->directos + (float) $coste->indirectos + (float) $coste->organizacion == 0) {
            $coste->fill($desglose + ['salariales' => $coste->salariales ?? 0])->save();
        }
    }

    private function euros(float $n): string
    {
        return number_format($n, 2, ',', '.') . ' €';
    }
}
