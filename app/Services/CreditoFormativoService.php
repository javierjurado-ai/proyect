<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\Coste;
use App\Models\CreditoFormativo;
use App\Models\Empresa;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoRol;
use App\Models\Persona;
use App\Models\Rol;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Listado, alta, edición y baja de los créditos formativos.
 *
 * Si la BD impide borrar (claves foráneas), eliminar() deja pasar la QueryException.
 */
class CreditoFormativoService
{
    // Estados del filtro: [valor => texto de la etiqueta de la tabla]
    private const ESTADOS_FILTRO = ['agotado' => 'Agotado', 'casi_agotado' => 'Casi agotado', 'en_uso' => 'En uso', 'sin_usar' => 'Sin usar'];

    public function __construct(private ComercialService $comercialService) {}

    /* ------------------------------------------------------------------ */
    /*  Listado y formularios                                              */
    /* ------------------------------------------------------------------ */

    // Datos de la vista credito.indice
    // $filtros (opcional) sale de filtrosDe(); solo afectan a la tabla "Crédito por empresa"
    public function datosindice(int $anio, array $filtros = [], ?int $personaId = null): array
    {
        $f = $filtros + ['empresaNombre' => '', 'cif' => '', 'estado' => '', 'libre' => '', 'conAvisos' => false];

        $anioActual    = today()->year;
        $coordinadorId = $this->coordinadorParaFiltrar($personaId);

        $creditos = CreditoFormativo::with('empresa')
            ->where('año', $anio)
            ->when($coordinadorId !== null, fn($q) => $q->where('persona_id', $coordinadorId))
            ->get();
        $imputado = $this->imputadoEnCursos($anio);

        // Una fila por crédito, ordenadas por lo que le queda a cada empresa (oportunidades arriba)
        // Estimado = crédito − lo ya gastado (o imputado en cursos) − presupuestos aceptados sin curso todavía
        $filas = $creditos
            ->map(function (CreditoFormativo $c) use ($imputado, $anio) {
                $fila = $this->fila($c, $imputado);
                $est = $c->empresa ? $this->comercialService->credito($c->empresa, $anio) : null;
                $fila->comprometido = $est['comprometido'] ?? 0;
                $fila->estimado = max(0, $est['disponible'] ?? $fila->disponible);
                // Si comparte crédito con un grupo de empresas, su libre sale del grupo (con su propio tope)
                $fila->grupo = $est['grupo'] ?? null;

                return $fila;
            })
            ->sortByDesc('estimado')
            ->values();

        // Clientes activos que todavía no tienen crédito registrado ese año
        $empresasSinCredito = Empresa::conRol(RolEmpresa::Cliente)
            ->where('activo', true)
            ->whereNotIn('id', CreditoFormativo::where('año', $anio)->pluck('empresa_id'))
            ->orderBy('nombre')
            ->get();

        // Años para el selector: los que tienen créditos + el actual y el siguiente
        $anios = CreditoFormativo::query()->distinct()->pluck('año')
            ->map(fn($a) => (int) $a)
            ->merge([$anioActual, $anioActual + 1, $anio])
            ->unique()->sortDesc()->values();

        // El crédito caduca el 31 de diciembre
        $diasParaCaducar = $anio === $anioActual
            ? (int) today()->diffInDays(Carbon::create($anio, 12, 31)->startOfDay())
            : null;

        $resumen = [
            'total'      => $filas->sum('total'),
            'consumido'  => $filas->sum('consumido'),
            'disponible' => $filas->sum('disponible'),
            // Las empresas de un grupo comparten el libre: se cuenta una vez por grupo
            'estimado'   => $filas->whereNull('grupo')->sum('estimado')
                + $filas->whereNotNull('grupo')->unique(fn($x) => $x->grupo['id'])->sum(fn($x) => max(0, $x->grupo['disponible'])),
        ];
        $resumen['porcentaje'] = $resumen['total'] > 0 ? round(100 * $resumen['consumido'] / $resumen['total']) : 0;

        // El resumen de arriba es del año entero: se calcula antes de filtrar la tabla
        $numEmpresas    = $filas->count();
        $empresasFiltro = $filas->map(fn($x) => $x->empresa?->nombre)->filter()->unique()->sort()->values();
        $estadosFiltro  = self::ESTADOS_FILTRO;

        $contiene = fn($texto, $buscado) => $buscado === '' || mb_stripos((string) $texto, $buscado) !== false;
        $filas = $filas->filter(fn($x) => $contiene($x->empresa?->nombre, $f['empresaNombre'])
            && $contiene($x->empresa?->cif, $f['cif'])
            // El estado se compara con el mismo texto que muestra la etiqueta de la tabla
            && ($f['estado'] === '' || $x->estado[0] === self::ESTADOS_FILTRO[$f['estado']])
            && ($f['libre'] === '' || ($f['libre'] === 'si' ? $x->estimado > 0 : $x->estimado <= 0))
            && (! $f['conAvisos'] || $x->aviso !== null))->values();
        $filas = Paginacion::coleccion($filas);

        return array_merge(
            compact('anio', 'anioActual', 'anios', 'filas', 'empresasSinCredito', 'diasParaCaducar', 'resumen', 'numEmpresas', 'empresasFiltro', 'estadosFiltro'),
            $f
        );
    }
    private function coordinadorParaFiltrar(?int $personaId): ?int
    {
        return match (Rol::principal($personaId)) {
            // El coordinador ve los suyos
            TipoRol::Coordinador->value => $personaId,
            // El comercial ve los del coordinador que tiene su id en persona_id; si no hay, ninguno
            TipoRol::Comercial->value   => Persona::conRol('Coordinador')
                ->where('persona_id', $personaId)
                ->value('id') ?? 0,
            // Administrador y demás: todos
            default                     => null,
        };
    }
    // Filtros de la barra (el año ya lo recibe datosindice), ya limpios
    public function filtrosDe(Request $request): array
    {
        return [
            'empresaNombre' => trim((string) $request->query('empresa', '')),
            'cif'           => trim((string) $request->query('cif', '')),
            'estado'        => array_key_exists((string) $request->query('estado'), self::ESTADOS_FILTRO) ? (string) $request->query('estado') : '',
            'libre'         => in_array($request->query('libre'), ['si', 'no'], true) ? $request->query('libre') : '',
            'conAvisos'     => $request->boolean('avisos'),
        ];
    }

    // Datos del formulario de edición, con lo imputado en cursos de ese año como referencia
    public function datosEdicion(CreditoFormativo $credito): array
    {
        $credito->load('empresa');
        $fila = $this->fila($credito, $this->imputadoEnCursos((int) $credito->año, $credito->empresa_id));

        return [
            'credito'      => $credito,
            'fila'         => $fila,
            'empresas'     => $this->opcionesEmpresas($credito->empresa, (int) $credito->año),
            'autorrelleno' => $this->autorrelleno([$credito->empresa_id], (int) $credito->año),
        ];
    }

    /**
     * Datos que el formulario rellena solo al elegir la empresa (siguen siendo editables):
     * [empresa_id => ['trabajadores' => int|null, 'nueva_creacion' => bool, 'en_cursos' => float]]
     *  - trabajadores: los de la empresa, para la plantilla media;
     *  - nueva_creacion: la empresa se creó ese año (si tiene fecha de creación);
     *  - en_cursos: lo que ya imputan sus cursos de ese año, para el importe consumido.
     */
    public function autorrelleno(array $empresaIds, int $anio): array
    {
        if (! $empresaIds) {
            return [];
        }

        $empresas = Empresa::whereIn('id', $empresaIds)->get(['id', 'total_trabajadores', 'fecha_creacion']);
        $imputado = $this->imputadoEnCursos($anio);

        return $empresas->mapWithKeys(fn(Empresa $e) => [$e->id => [
            'trabajadores'   => $e->total_trabajadores,
            'nueva_creacion' => $e->esDeNuevaCreacion($anio),
            'en_cursos'      => round((float) ($imputado[$e->id]->importe_cursos ?? 0), 2),
        ]])->all();
    }

    // Empresas cliente activas para el desplegable (y la del crédito, aunque ya no lo sea)
    public function opcionesEmpresas(?Empresa $incluir = null, ?int $anio = null): array
    {
        $anio ??= now()->year;

        $empresas = Empresa::conRol(RolEmpresa::Cliente)
            ->where('activo', true)
            ->whereDoesntHave('creditosFormativos', fn($q) => $q->where('año', $anio))
            ->orderBy('nombre')
            ->get();

        // Al editar, la empresa del crédito tiene ya crédito, así que se añade a mano
        if ($incluir && ! $empresas->contains('id', $incluir->id)) {
            $empresas->push($incluir);
        }

        return $empresas->mapWithKeys(fn($e) => [$e->id => $e->nombre . ' (' . $e->cif . ')'])->all();
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    public function crear(array $datos, int $coordinadorId): CreditoFormativo
    {
        // El coordinador que registra el crédito es el usuario conectado
        $datos['persona_id'] = $coordinadorId;

        return CreditoFormativo::create($this->conImportes($datos));
    }

    public function actualizar(CreditoFormativo $credito, array $datos): void
    {
        $credito->update($this->conImportes($datos));
    }

    /**
     * Crédito calculado con las reglas de config/fundae.php. Null si faltan datos.
     * $datos: cuota_fp_anterior, plantilla_media, nueva_creacion (SI/NO), nuevas_incorporaciones, empresa_id.
     * Si no se indica la plantilla media se usa el total de trabajadores de la empresa.
     *
     * - Nueva creación: trabajadores nuevos × 65 €.
     * - De 1 a 5 trabajadores: 420 € fijos (en lugar de porcentaje).
     * - Resto: cuota de FP del año anterior × % de la plantilla, más 65 € por trabajador de un centro nuevo.
     * - Nunca menos de 420 €.
     */
    public function calcularImporte(array $datos): ?float
    {
        $c = config('fundae.credito');
        $incorporaciones = (int) ($datos['nuevas_incorporaciones'] ?? 0);
        $extra = $incorporaciones * (float) $c['por_incorporacion'];

        if (($datos['nueva_creacion'] ?? 'NO') === 'SI') {
            return round(max((float) $c['minimo'], $extra), 2);
        }

        $plantilla = $this->plantilla($datos);
        $cuota = isset($datos['cuota_fp_anterior']) && $datos['cuota_fp_anterior'] !== '' ? (float) $datos['cuota_fp_anterior'] : null;

        if ($plantilla !== null && $plantilla <= $c['hasta_fijo']) {
            return round((float) $c['minimo'] + $extra, 2);
        }
        if ($cuota === null || $plantilla === null) {
            return null;
        }

        $pct = 0.0;
        foreach ($c['porcentajes'] as $hasta => $p) {
            if ($plantilla <= $hasta) {
                $pct = (float) $p;
                break;
            }
        }

        return round(max((float) $c['minimo'], $cuota * $pct / 100) + $extra, 2);
    }

    // Plantilla para los tramos: la media indicada o, si no, el total de trabajadores de la empresa
    private function plantilla(array $datos): ?int
    {
        if (isset($datos['plantilla_media']) && $datos['plantilla_media'] !== '') {
            return (int) round((float) $datos['plantilla_media']);
        }
        $total = ! empty($datos['empresa_id']) ? Empresa::whereKey($datos['empresa_id'])->value('total_trabajadores') : null;

        return $total !== null ? (int) $total : null;
    }

    // Añade importe_calculado e importe_total (el de FUNDAE si se ha indicado; si no, el calculado)
    private function conImportes(array $datos): array
    {
        $datos['importe_calculado'] = $this->calcularImporte($datos);
        $fundae = $datos['credito_fundae'] ?? null;
        $datos['credito_fundae'] = $fundae === '' ? null : $fundae;
        $datos['importe_total'] = $datos['credito_fundae'] ?? $datos['importe_calculado'] ?? 0;

        return $datos;
    }

    public function eliminar(CreditoFormativo $credito): void
    {
        $credito->delete();
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Lo que consumen del crédito los cursos que empiezan ese año, por empresa:
    // lo bonificado si el grupo está cerrado (coste.bonificacion) y, si no, el coste de la formación
    // como estimación. Los salariales no consumen crédito (son aportación de la empresa).
    // OJO: el alias no puede ser "total" porque Coste tiene un accessor getTotalAttribute que lo taparía.
    private function imputadoEnCursos(int $anio, ?int $empresaId = null): Collection
    {
        return Coste::query()
            ->join('curso', 'curso.id', '=', 'coste.curso_id')
            ->whereYear('curso.fecha_inicio', $anio)
            ->whereNull('curso.cancelado_at')
            ->when($empresaId, fn($q) => $q->where('coste.empresa_id', $empresaId))
            ->groupBy('coste.empresa_id')
            ->selectRaw('coste.empresa_id,
                SUM(COALESCE(coste.bonificacion, coste.directos + coste.indirectos + coste.organizacion)) AS importe_cursos,
                COUNT(*) AS cursos')
            ->get()
            ->keyBy('empresa_id');
    }

    // Datos ya calculados de un crédito para la tabla y el formulario
    private function fila(CreditoFormativo $c, Collection $imputado): object
    {
        $total      = (float) $c->importe_total;
        $consumido  = (float) $c->importe_consumido;
        $porcentaje = $total > 0 ? round(100 * $consumido / $total) : 0;
        $enCursos   = (float) ($imputado[$c->empresa_id]->importe_cursos ?? 0);

        $estado = match (true) {
            $total > 0 && $consumido >= $total => ['Agotado', 'rojo'],
            $porcentaje >= 80                  => ['Casi agotado', 'ambar'],
            $consumido <= 0                    => ['Sin usar', 'azul'],
            default                            => ['En uso', 'verde'],
        };

        // Crédito de FUNDAE frente al calculado
        $fundae = $c->credito_fundae !== null ? (float) $c->credito_fundae : null;
        $calculado = $c->importe_calculado !== null ? (float) $c->importe_calculado : null;
        $margen = (float) config('fundae.credito.aviso_diferencia', 5) / 100;
        $noCuadra = $fundae !== null && $calculado !== null && abs($fundae - $calculado) > max(0.005, $calculado * $margen);

        // Avisos cuando lo guardado no cuadra con los costes de los cursos o con el cálculo
        $aviso = match (true) {
            $enCursos > $total + 0.005                => 'Los cursos (' . $this->euros($enCursos) . ') superan el crédito',
            abs($enCursos - $consumido) > 0.005       => 'En cursos hay ' . $this->euros($enCursos) . ' imputados',
            $noCuadra                                 => 'El crédito de FUNDAE (' . $this->euros($fundae) . ') no cuadra con el calculado (' . $this->euros($calculado) . '): revisa la cuota y la plantilla',
            $fundae === null && $total > 0            => 'Crédito calculado, sin confirmar con FUNDAE',
            default                                   => null,
        };

        return (object) [
            'credito'    => $c,
            'empresa'    => $c->empresa,
            'total'      => $total,
            'consumido'  => $consumido,
            'disponible' => max(0, $total - $consumido),
            'porcentaje' => $porcentaje,
            'enCursos'   => $enCursos,
            'numCursos'  => (int) ($imputado[$c->empresa_id]->cursos ?? 0),
            'estado'     => $estado,
            'aviso'      => $aviso,
        ];
    }

    private function euros(float $n): string
    {
        return number_format($n, 2, ',', '.') . ' €';
    }
}
