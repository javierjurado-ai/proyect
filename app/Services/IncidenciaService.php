<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\ArticuloSerie;
use App\Models\Empresa;
use App\Models\Enums\EstadoSerie;
use App\Models\Enums\LOPD;
use App\Models\Enums\TipoIncidencia;
use App\Models\Enums\TipoMantenimiento;
use App\Models\Enums\TipoMovimiento;
use App\Models\Formacion;
use App\Models\Incidencia;
use App\Models\MovimientoAlmacen;
use App\Models\PeticionesLogistica;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Incidencias al devolver el material de un pedido de curso.
 *
 * - PERDIDO: no vuelve. La unidad con nº de serie pasa a BAJA y la cantidad se suma a
 *   peticion_producto.cantidad_perdida, así deja de contar como material fuera.
 * - DAÑADO / INCOMPLETO: vuelve con la devolución.
 *     · con "baja": sale del inventario con un movimiento BAJA desde el almacén.
 *     · sin "baja": la unidad con nº de serie queda EN_REPARACION hasta que se resuelve;
 *       sin nº de serie vuelve al stock y la incidencia queda solo como registro.
 * - El cargo (opcional) se cobra a una empresa cliente del curso y se factura aparte del
 *   alquiler: un daño no es un coste bonificable por FUNDAE.
 */
class IncidenciaService
{
    public function __construct(
        private AlmacenService $almacenService,
        private MantenimientoService $mantenimientoService,
    ) {}

    public static function reglas(): array
    {
        return [
            'incidencias'                          => 'sometimes|array',
            'incidencias.*.peticion_producto_id'   => 'required|integer|exists:peticion_producto,id',
            'incidencias.*.tipo'                   => ['required', Rule::enum(TipoIncidencia::class)],
            'incidencias.*.cantidad'               => 'nullable|integer|min:1',
            'incidencias.*.articulo_serie_id'      => 'nullable|integer|exists:articulo_serie,id',
            'incidencias.*.baja'                   => 'nullable|boolean',
            'incidencias.*.descripcion'            => 'nullable|string|max:300',
            'incidencias.*.importe_cargo'          => 'nullable|numeric|min:0|max:99999999',
            'incidencias.*.empresa_id'             => 'nullable|integer|exists:empresa,id',
        ];
    }

    /**
     * Comprueba las incidencias antes de mover nada y las deja normalizadas
     * (una por unidad con nº de serie). Devuelve una colección de arrays.
     */
    public function normalizar(PeticionesLogistica $peticion, array $entrada): Collection
    {
        $productos = $peticion->peticionProductos->keyBy('id');
        $empresas = $peticion->curso?->empresas()->pluck('empresa.id')->unique()->values() ?? collect();
        $vistas = [];

        $normalizadas = collect($entrada)->values()->map(function ($inc, $i) use ($peticion, $productos, $empresas, &$vistas) {
            $campo = "incidencias.$i";
            $linea = $productos->get($inc['peticion_producto_id']);
            if (! $linea) {
                throw ValidationException::withMessages(["$campo.peticion_producto_id" => 'La línea no es de esta petición.']);
            }
            $articulo = $linea->articulo;
            if (! $articulo || $articulo->retornable !== LOPD::Si) {
                throw ValidationException::withMessages(["$campo.peticion_producto_id" => 'Solo hay incidencias en material que se devuelve.']);
            }

            $tipo = TipoIncidencia::from($inc['tipo']);
            $serieId = null;
            $cantidad = (int) ($inc['cantidad'] ?? 1);

            if ($articulo->controla_serie === LOPD::Si) {
                $unidad = ArticuloSerie::find($inc['articulo_serie_id'] ?? null);
                if (! $unidad || $unidad->articulo_id !== $articulo->id) {
                    throw ValidationException::withMessages(["$campo.articulo_serie_id" => "Indica qué unidad (nº de serie) de «{$articulo->nombre}»."]);
                }
                if ($unidad->estado !== EstadoSerie::Prestado || $unidad->curso_id !== $peticion->curso_id) {
                    throw ValidationException::withMessages(["$campo.articulo_serie_id" => "La unidad {$unidad->numero_serie} no está prestada a este curso."]);
                }
                if (isset($vistas[$unidad->id])) {
                    throw ValidationException::withMessages(["$campo.articulo_serie_id" => "La unidad {$unidad->numero_serie} está repetida."]);
                }
                $vistas[$unidad->id] = true;
                $serieId = $unidad->id;
                $cantidad = 1;
            } elseif (! empty($inc['articulo_serie_id'])) {
                throw ValidationException::withMessages(["$campo.articulo_serie_id" => "«{$articulo->nombre}» no lleva nº de serie."]);
            }

            // A quién se cobra
            $importe = round((float) ($inc['importe_cargo'] ?? 0), 2);
            $empresaId = ! empty($inc['empresa_id']) ? (int) $inc['empresa_id'] : null;
            if ($empresaId && ! $empresas->contains($empresaId)) {
                throw ValidationException::withMessages(["$campo.empresa_id" => 'Esa empresa no participa en el curso.']);
            }
            if ($importe > 0 && ! $empresaId) {
                if ($empresas->count() !== 1) {
                    throw ValidationException::withMessages(["$campo.empresa_id" => 'Indica a qué empresa se cobra el cargo.']);
                }
                $empresaId = $empresas->first();
            }

            return [
                'linea'       => $linea,
                'articulo'    => $articulo,
                'tipo'        => $tipo,
                'cantidad'    => $cantidad,
                'serie_id'    => $serieId,
                'baja'        => $tipo === TipoIncidencia::Perdido || filter_var($inc['baja'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'descripcion' => $inc['descripcion'] ?? null,
                'importe'     => $importe,
                'empresa_id'  => $empresaId,
                'campo'       => $campo,
            ];
        });

        // Lo perdido no puede superar lo que sigue fuera
        $normalizadas->where('tipo', TipoIncidencia::Perdido)->groupBy(fn ($n) => $n['linea']->id)
            ->each(function ($grupo) {
                $linea = $grupo->first()['linea'];
                if ($grupo->sum('cantidad') > $linea->pendiente_devolucion) {
                    throw ValidationException::withMessages([
                        $grupo->first()['campo'] . '.cantidad' => "De «{$linea->articulo->nombre}» solo quedan {$linea->pendiente_devolucion} fuera.",
                    ]);
                }
            });

        return $normalizadas;
    }

    // Unidades perdidas por línea: [peticion_producto_id => cantidad]
    public function perdidasPorLinea(Collection $normalizadas): array
    {
        return $normalizadas->where('tipo', TipoIncidencia::Perdido)
            ->groupBy(fn ($n) => $n['linea']->id)->map->sum('cantidad')->all();
    }

    // Ids de unidades con nº de serie por tipo: perdidas (no vuelven) y con daño (tienen que volver)
    public function unidades(Collection $normalizadas, bool $perdidas): array
    {
        return $normalizadas->filter(fn ($n) => $n['serie_id'] && (($n['tipo'] === TipoIncidencia::Perdido) === $perdidas))
            ->pluck('serie_id')->all();
    }

    /**
     * Crea las incidencias y aplica sus efectos. Va dentro de la transacción de la devolución.
     *
     * @param array $devueltoPorLinea [peticion_producto_id => cantidad devuelta ahora]
     */
    public function aplicar(PeticionesLogistica $peticion, Collection $normalizadas, ?MovimientoAlmacen $devolucion, array $devueltoPorLinea, ?int $almacenId): Collection
    {
        if ($normalizadas->isEmpty()) {
            return collect();
        }

        $devueltas = $devolucion ? $devolucion->lineas->pluck('articulo_serie_id')->filter()->all() : [];

        // Dañado / incompleto: tiene que estar entre lo que vuelve ahora
        $normalizadas->reject(fn ($n) => $n['tipo'] === TipoIncidencia::Perdido)->groupBy(fn ($n) => $n['linea']->id)
            ->each(function ($grupo, $lineaId) use ($devueltoPorLinea, $devueltas) {
                foreach ($grupo as $n) {
                    if ($n['serie_id'] && ! in_array($n['serie_id'], $devueltas, true)) {
                        throw ValidationException::withMessages([$n['campo'] . '.articulo_serie_id' => 'Esa unidad no está en lo que se devuelve ahora.']);
                    }
                }
                if ($grupo->sum('cantidad') > ($devueltoPorLinea[$lineaId] ?? 0)) {
                    throw ValidationException::withMessages([
                        $grupo->first()['campo'] . '.cantidad' => 'Hay más material con incidencia que el que se devuelve de «' . $grupo->first()['articulo']->nombre . '».',
                    ]);
                }
            });
        // Perdido: no puede volver a la vez
        foreach ($normalizadas->where('tipo', TipoIncidencia::Perdido) as $n) {
            if ($n['serie_id'] && in_array($n['serie_id'], $devueltas, true)) {
                throw ValidationException::withMessages([$n['campo'] . '.articulo_serie_id' => 'Una unidad perdida no puede estar en la devolución.']);
            }
        }

        $personaId = Auth::user()->persona_id;
        $lineasBaja = [];

        $creadas = $normalizadas->map(function ($n) use ($peticion, $devolucion, $personaId, &$lineasBaja) {
            $enReparacion = false;

            if ($n['tipo'] === TipoIncidencia::Perdido) {
                if ($n['serie_id']) {
                    ArticuloSerie::whereKey($n['serie_id'])->update(['estado' => EstadoSerie::Baja->value, 'curso_id' => null, 'almacen_id' => null]);
                }
                $n['linea']->increment('cantidad_perdida', $n['cantidad']);
            } elseif ($n['baja']) {
                $lineasBaja[] = array_filter([
                    'articulo_id'       => $n['articulo']->id,
                    'articulo_serie_id' => $n['serie_id'],
                    'cantidad'          => $n['cantidad'],
                ]);
            } elseif ($n['serie_id']) {
                $enReparacion = true; // se abre su parte de mantenimiento al crear la incidencia
            }

            $incidencia = Incidencia::create([
                'peticiones_logistica_id' => $peticion->id,
                'peticion_producto_id'    => $n['linea']->id,
                'movimiento_almacen_id'   => $devolucion?->id,
                'articulo_id'             => $n['articulo']->id,
                'articulo_serie_id'       => $n['serie_id'],
                'cantidad'                => $n['cantidad'],
                'tipo'                    => $n['tipo'],
                'baja'                    => $n['baja'],
                'descripcion'             => $n['descripcion'],
                'importe_cargo'           => $n['importe'],
                'empresa_id'              => $n['empresa_id'],
                'fecha'                   => now(),
                'persona_id'              => $personaId,
                'resuelta_at'             => $enReparacion ? null : now(),
                'resuelta_por'            => $enReparacion ? null : $personaId,
            ]);

            if ($enReparacion) {
                $this->mantenimientoService->abrir(ArticuloSerie::find($n['serie_id']), [
                    'tipo'        => TipoMantenimiento::Reparacion->value,
                    'descripcion' => mb_substr($n['tipo']->texto() . ' al devolver' . ($n['descripcion'] ? ': ' . $n['descripcion'] : ''), 0, 300),
                ], $incidencia->id);
            }

            return $incidencia;
        });

        // Lo que vuelve inservible sale del inventario
        if ($lineasBaja) {
            $this->almacenService->registrarMovimiento([
                'tipo'                    => TipoMovimiento::Baja,
                'almacen_origen_id'       => $almacenId,
                'curso_id'                => $peticion->curso_id,
                'peticiones_logistica_id' => $peticion->id,
                'persona_id'              => $personaId,
                'observaciones'           => 'Baja por incidencia en la devolución del pedido #' . $peticion->id,
            ], $lineasBaja);
        }

        return $creadas;
    }

    // La unidad en reparación vuelve a estar disponible
    public function resolver(Incidencia $incidencia): void
    {
        if (! $incidencia->estaAbierta()) {
            return;
        }

        // Con unidad en reparación: se termina su mantenimiento (que también cierra la incidencia)
        $unidad = $incidencia->articulo_serie_id ? ArticuloSerie::find($incidencia->articulo_serie_id) : null;
        if ($unidad && $unidad->estado === EstadoSerie::EnReparacion) {
            $this->mantenimientoService->terminar($unidad, ['resultado' => 'Reparada (marcado desde la incidencia)']);
        }

        $incidencia->refresh();
        if ($incidencia->estaAbierta()) {
            $incidencia->update(['resuelta_at' => now(), 'resuelta_por' => Auth::user()->persona_id]);
        }
    }

    // ¿Está facturado el cargo?
    public function cargoFacturado(Incidencia $incidencia): bool
    {
        return $incidencia->lineasFactura()->exists();
    }

    /* ------------------------------------------------------------------ */
    /*  Listado (vista incidencias.indice)                                  */
    /* ------------------------------------------------------------------ */

    // Datos de la vista ($filtro ya validado: reparacion|cargos|todas). Como mucho 200 incidencias.
    // $filtros (opcional) sale de filtrosDe(); las pestañas y el listado usan los mismos filtros.
    public function datosindice(string $filtro, array $filtros = []): array
    {
        $f = $filtros + ['fDesde' => '', 'fHasta' => '', 'materialTexto' => '', 'formacionNombre' => '', 'empresaNombre' => '', 'tipo' => ''];

        $base = fn () => Incidencia::query()
            ->when($f['fDesde'] !== '', fn ($q) => $q->whereDate('fecha', '>=', $f['fDesde']))
            ->when($f['fHasta'] !== '', fn ($q) => $q->whereDate('fecha', '<=', $f['fHasta']))
            // Material: nombre del artículo o número de serie de la unidad
            ->when($f['materialTexto'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('articulo', fn ($a) => $a->where('nombre', 'like', "%{$f['materialTexto']}%"))
                ->orWhereHas('unidad', fn ($u) => $u->where('numero_serie', 'like', "%{$f['materialTexto']}%"))))
            ->when($f['formacionNombre'] !== '', fn ($q) => $q->whereHas('peticionLogistica.curso.formacion', fn ($x) => $x->where('nombre', 'like', "%{$f['formacionNombre']}%")))
            ->when($f['empresaNombre'] !== '', fn ($q) => $q->whereHas('empresa', fn ($e) => $e->where('nombre', 'like', "%{$f['empresaNombre']}%")))
            ->when($f['tipo'] !== '', fn ($q) => $q->where('tipo', $f['tipo']));

        $incidencias = $base()
            ->with(['articulo', 'unidad', 'empresa', 'persona', 'peticionLogistica.curso.formacion', 'lineasFactura.factura.serie'])
            ->when($filtro === 'reparacion', fn ($q) => $q->whereNull('resuelta_at'))
            ->when($filtro === 'cargos', fn ($q) => $this->cargosSinFacturar($q))
            ->orderByDesc('fecha')->orderByDesc('id')
            ->paginate(Paginacion::POR_PAGINA)
            ->withQueryString();

        $pestanas = [
            'reparacion' => ['En reparación', $base()->whereNull('resuelta_at')->count()],
            'cargos'     => ['Cargos sin facturar', $this->cargosSinFacturar($base())->count()],
            'todas'      => ['Todas', $base()->count()],
        ];

        // Opciones de los desplegables: solo lo que aparece en alguna incidencia
        $formacionesFiltro = Formacion::whereHas('cursos.peticionesLogistica.incidencias')->orderBy('nombre')->pluck('nombre');
        $empresasFiltro    = Empresa::whereIn('id', Incidencia::whereNotNull('empresa_id')->select('empresa_id'))->orderBy('nombre')->pluck('nombre');
        $tiposFiltro       = TipoIncidencia::opciones();

        return array_merge(compact('incidencias', 'filtro', 'pestanas', 'formacionesFiltro', 'empresasFiltro', 'tiposFiltro'), $f);
    }

    // Filtros de la barra del listado, ya limpios (las fechas solo se aceptan en formato AAAA-MM-DD)
    public function filtrosDe(Request $request): array
    {
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';

        return [
            'fDesde'          => $fecha($request->query('fecha_desde')),
            'fHasta'          => $fecha($request->query('fecha_hasta')),
            'materialTexto'   => trim((string) $request->query('material', '')),
            'formacionNombre' => trim((string) $request->query('formacion_nombre', '')),
            'empresaNombre'   => trim((string) $request->query('empresa', '')),
            'tipo'            => TipoIncidencia::tryFrom((string) $request->query('tipo', ''))?->value ?? '',
        ];
    }

    // Incidencias con cargo que ninguna línea de factura cobra todavía
    private function cargosSinFacturar($q)
    {
        return $q->where('importe_cargo', '>', 0)->whereDoesntHave('lineasFactura');
    }
}
