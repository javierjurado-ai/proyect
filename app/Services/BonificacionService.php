<?php

namespace App\Services;

use App\Models\Coste;
use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\Empresa;
use App\Models\Enums\Modalidad;
use App\Models\Enums\NivelFormacion;


class BonificacionService
{
    private const INDIRECTOS_MAX = 10.0;

    public function __construct(private ComercialService $comercial) {}

   
    public function calcular(Curso $curso, Empresa $empresa, Coste|array $costes, bool $soloFinalizados = false): array
    {
        $d = (float) $this->valor($costes, 'directos');
        $i = (float) $this->valor($costes, 'indirectos');
        $o = (float) $this->valor($costes, 'organizacion');
        $s = (float) $this->valor($costes, 'salariales');
        $coste = round($d + $i + $o, 2);

        $trabajadores = $this->comercial->plantilla($empresa, ($curso->fecha_inicio ?? today())->year);
        $orgMax = $this->comercial->organizacionMaximaPct($trabajadores);
        [$iDecl, $oDecl] = $this->declarable($d, $i, $o, $orgMax);
        $declarable = round($d + $iDecl + $oDecl, 2);

        $alumnos = $this->alumnos($curso, $empresa, $soloFinalizados);
        $maximo = $this->maximoModulos($curso, $alumnos);

        $cofPct = $this->comercial->cofinanciacionPct($trabajadores);
        $tope = $cofPct !== null ? round(($declarable + $s) * (100 - $cofPct) / 100, 2) : null;

        
        $anio = ($curso->fecha_inicio ?? today())->year;
        $credito = $this->comercial->credito($empresa, $anio);
        $credito['disponible'] = round($credito['disponible'] + $this->imputadoPorEsteCurso($curso, $empresa), 2);

      
        $bonificable = $declarable;
        $limitado = [];
        if ($declarable < $coste - 0.005) {
            $limitado[] = 'limites';
        }
        if ($maximo < $bonificable) {
            $bonificable = $maximo;
            $limitado[] = 'modulos';
        }
        if ($tope !== null && $tope < $bonificable) {
            $bonificable = $tope;
            $limitado[] = 'cofinanciacion';
        }
        if ($credito['registrado'] && max(0, $credito['disponible']) < $bonificable) {
            $bonificable = max(0, $credito['disponible']);
            $limitado[] = 'credito';
        }
        $bonificable = round(max(0, $bonificable), 2);

        $errores = [];
        $avisos = [];
        $excesoI = round($i - $iDecl, 2);
        $excesoO = round($o - $oDecl, 2);

        $pasaI = $coste > 0 && $i > $coste * self::INDIRECTOS_MAX / 100 + 0.005;
        $pasaO = $coste > 0 && $o > $coste * $orgMax / 100 + 0.005;
        if ($pasaI) {
            $errores[] = 'Los costes indirectos superan el ' . $this->pct(self::INDIRECTOS_MAX) . ' del coste.';
        }
        if ($pasaO) {
            $errores[] = 'Los costes de organización superan el ' . $this->pct($orgMax) . ' que permite la plantilla de la empresa.';
        }
        if ($pasaI || $pasaO || $excesoI > 0 || $excesoO > 0) {
            $errores[] = 'Lo máximo que se puede declarar con estos directos: ' . $this->euros($iDecl) . ' de indirectos y '
                . $this->euros($oDecl) . ' de organización (' . $this->euros($excesoI + $excesoO) . ' quedan a cargo de la empresa).';
        }
        if ($coste > 0 && $alumnos === 0) {
            $avisos[] = $soloFinalizados ? 'Ningún alumno de la empresa ha finalizado: no hay nada que bonificar.' : 'La empresa no tiene alumnos en el curso: el máximo por módulos es 0.';
        } elseif (in_array('modulos', $limitado, true)) {
            $avisos[] = 'El coste supera el máximo por módulos (' . $this->euros($maximo) . ' con ' . $alumnos . ' ' . ($alumnos === 1 ? 'alumno' : 'alumnos') . ').';
        }
        if ($cofPct === null) {
            $avisos[] = 'La empresa no tiene indicado el número de trabajadores: no se puede comprobar la cofinanciación ni el límite de organización.';
        } elseif (in_array('cofinanciacion', $limitado, true)) {
            $avisos[] = 'La empresa tiene que aportar al menos el ' . $this->pct($cofPct) . ' del coste total: se bonifican como mucho ' . $this->euros($tope) . '.';
        }
        if (! $credito['registrado']) {
            $avisos[] = "La empresa no tiene crédito registrado en $anio: no se puede comprobar si le llega.";
        } elseif (in_array('credito', $limitado, true)) {
            $avisos[] = 'El crédito disponible (' . $this->euros(max(0, $credito['disponible'])) . ') no cubre todo lo bonificable.';
        }

        $total = $coste + $s;

        return [
            'coste'               => $coste,
            'salariales'          => round($s, 2),
            'declarable'          => ['directos' => round($d, 2), 'indirectos' => $iDecl, 'organizacion' => $oDecl, 'total' => $declarable],
            'exceso'              => ['indirectos' => max(0, $excesoI), 'organizacion' => max(0, $excesoO)],
            'organizacion_max'    => $orgMax,
            'alumnos'             => $alumnos,
            'maximo_modulos'      => $maximo,
            'cofinanciacion'      => $cofPct,
            'tope_cofinanciacion' => $tope,
            'credito'             => $credito,
            'anio'                => $anio,
            'bonificable'         => $bonificable,
            'a_cargo_empresa'     => round(max(0, $coste - $bonificable), 2),
            'aportacion_pct'      => $total > 0 ? round(100 * ($total - $bonificable) / $total, 1) : null,
            'limitado_por'        => $limitado,
            'errores'             => $errores,
            'avisos'              => $avisos,
        ];
    }

    // Todas las empresas del curso: [empresa_id => cálculo]
    public function calcularCurso(Curso $curso, bool $soloFinalizados = false): array
    {
        $resultado = [];
        foreach (Coste::with('empresa')->where('curso_id', $curso->id)->get() as $coste) {
            if ($coste->empresa) {
                $resultado[$coste->empresa_id] = $this->calcular($curso, $coste->empresa, $coste, $soloFinalizados);
            }
        }

        return $resultado;
    }

    // Al cerrar el grupo: fija en coste.bonificacion lo que se aplicará en los seguros sociales
    public function fijarAlCerrar(Curso $curso): void
    {
        foreach (Coste::with('empresa')->where('curso_id', $curso->id)->get() as $coste) {
            $calculo = $coste->empresa ? $this->calcular($curso, $coste->empresa, $coste, true) : null;
            $coste->update(['bonificacion' => $calculo['bonificable'] ?? 0]);
        }
    }

    // Al reabrir: la bonificación vuelve a ser una estimación
    public function borrarAlReabrir(Curso $curso): void
    {
        Coste::where('curso_id', $curso->id)->update(['bonificacion' => null]);
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Indirectos y organización que se pueden declarar: cada uno como mucho su % del coste
     * declarado, y ese coste baja a su vez al recortarlos. Se repite hasta que no cambia
     * (converge enseguida; el resultado es el máximo que cumple los dos límites a la vez).
     */
    private function declarable(float $d, float $i, float $o, float $orgMax): array
    {
        $iDecl = $i;
        $oDecl = $o;
        for ($n = 0; $n < 100; $n++) {
            $total = $d + $iDecl + $oDecl;
            $iNuevo = min($i, $total * self::INDIRECTOS_MAX / 100);
            $oNuevo = min($o, $total * $orgMax / 100);
            if (abs($iNuevo - $iDecl) < 0.0001 && abs($oNuevo - $oDecl) < 0.0001) {
                break;
            }
            $iDecl = $iNuevo;
            $oDecl = $oNuevo;
        }

        // Redondeo hacia abajo al céntimo para no pasarse del límite por redondeo
        return [floor($iDecl * 100) / 100, floor($oDecl * 100) / 100];
    }

    // Lo que este curso ya cuenta en el crédito de la empresa (igual que ComercialService::credito)
    private function imputadoPorEsteCurso(Curso $curso, Empresa $empresa): float
    {
        if ($curso->cancelado_at) {
            return 0.0;
        }
        $coste = Coste::where('curso_id', $curso->id)->where('empresa_id', $empresa->id)->first();

        return $coste ? (float) ($coste->bonificacion ?? $coste->coste_formacion) : 0.0;
    }

    private function alumnos(Curso $curso, Empresa $empresa, bool $soloFinalizados): int
    {
        return CursoAlumno::where('curso_id', $curso->id)->where('empresa_id', $empresa->id)
            ->when($soloFinalizados, fn ($q) => $q->where('finalizado', 'SI'))
            ->count();
    }

    private function maximoModulos(Curso $curso, int $alumnos): float
    {
        $modalidad = $curso->modalidad?->value ?? Modalidad::Presencial->value;
        $nivel = (int) $curso->nivel_formacion === 1 ? NivelFormacion::Superior->value : NivelFormacion::Basico->value;
        $presenciales = $modalidad === Modalidad::Teleformacion->value ? 0.0 : (float) $curso->horas_presenciales;
        $tele = $modalidad === Modalidad::Presencial->value ? 0.0 : (float) $curso->horas_teleformacion;

        $porAlumno = $presenciales * $this->comercial->modulo(Modalidad::Presencial->value, $nivel)
            + $tele * $this->comercial->modulo(Modalidad::Teleformacion->value, $nivel);

        return round($alumnos * $porAlumno, 2);
    }

    private function valor(Coste|array $costes, string $campo): float
    {
        return (float) (is_array($costes) ? ($costes[$campo] ?? 0) : $costes->$campo);
    }

    private function euros(float $n): string
    {
        return number_format($n, 2, ',', '.') . ' €';
    }

    private function pct(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',') . ' %';
    }
}
