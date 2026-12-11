<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\Almacen;
use App\Models\Articulo;
use App\Models\ArticuloSerie;
use App\Models\Empresa;
use App\Models\Enums\AlquilerPor;
use App\Models\Enums\EstadoSerie;
use App\Models\Enums\LOPD;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoArticulo;
use App\Models\Enums\UnidadArticulo;
use App\Models\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Alta, edición, baja, listado y ficha del catálogo de artículos
 * (lo que hay en cada almacén va aparte, en AlmacenGestionService).
 *
 * Las reglas de negocio que impiden una acción se lanzan como DomainException.
 * Si la BD lo impide (claves foráneas), eliminar() deja pasar la QueryException.
 */
class ArticuloGestionService
{
    public function __construct(private MantenimientoService $mantenimientoService) {}

    /* ------------------------------------------------------------------ */
    /*  Listado y ficha                                                    */
    /* ------------------------------------------------------------------ */

    // Datos de la vista articulo.indice (menos rol y nombre)
    // $filtros (opcional) sale de filtrosDe(): proveedor, almacén con stock, nº de serie y situación del stock
    public function datosindice(string $buscar, string $tipo, string $estado, array $filtros = []): array
    {
        $f = $filtros + ['proveedorNombre' => '', 'almacenId' => null, 'serie' => '', 'situacionStock' => ''];

        // Unidades prestadas a cursos por artículo (las que tienen nº de serie)
        $prestadas = ArticuloSerie::where('estado', EstadoSerie::Prestado->value)
            ->selectRaw('articulo_id, COUNT(*) as n')->groupBy('articulo_id')->pluck('n', 'articulo_id');

        $articulos = Articulo::withSum('stock as stock_total', 'cantidad')
            ->when($buscar !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('nombre', 'like', "%{$buscar}%")
                ->orWhere('codigo', 'like', "%{$buscar}%")))
            ->when($tipo !== '', fn ($q) => $q->where('tipo', $tipo))
            ->when($estado === 'activos', fn ($q) => $q->where('activo', true))
            ->when($estado === 'inactivos', fn ($q) => $q->where('activo', false))
            ->when($f['proveedorNombre'] !== '', fn ($q) => $q->whereHas('proveedorHabitual', fn ($p) => $p->where('nombre', 'like', "%{$f['proveedorNombre']}%")))
            // Almacén: artículos que tienen stock en ese almacén
            ->when($f['almacenId'], fn ($q) => $q->whereHas('stock', fn ($st) => $st->where('almacen_id', $f['almacenId'])->where('cantidad', '>', 0)))
            ->when($f['serie'] !== '', fn ($q) => $q->where('controla_serie', $f['serie']))
            ->orderBy('nombre')->get()
            ->map(fn (Articulo $a) => [
                'articulo'   => $a,
                'total'      => (int) $a->stock_total,
                'prestados'  => (int) ($prestadas[$a->id] ?? 0),
                'bajoMinimo' => $a->activo && $this->bajoMinimo($a),
            ])
            // Situación del stock: se calcula con los mismos datos que muestra la tabla
            ->filter(fn ($fila) => match ($f['situacionStock']) {
                'bajo_minimo' => $fila['bajoMinimo'],
                'sin_stock'   => $fila['total'] <= 0,
                'prestados'   => $fila['prestados'] > 0,
                default       => true,
            })
            ->values();
        $articulos = Paginacion::coleccion($articulos);

        // Equipos prestados agrupados por curso
        $prestadosPorCurso = ArticuloSerie::with(['articulo', 'curso.formacion'])
            ->where('estado', EstadoSerie::Prestado->value)->orderBy('numero_serie')->get()->groupBy('curso_id');

        // El resumen es de todo el catálogo activo, no solo de lo filtrado
        $activos = Articulo::where('activo', true)->withSum('stock as stock_total', 'cantidad')->get();
        $resumen = [
            'activos'    => $activos->count(),
            'conSerie'   => $activos->filter(fn (Articulo $a) => $a->controla_serie === LOPD::Si)->count(),
            'prestados'  => (int) $prestadas->sum(),
            'bajoMinimo' => $activos->filter(fn (Articulo $a) => $this->bajoMinimo($a))->count(),
        ];

        $tipos = $this->opciones(TipoArticulo::class);

        // Opciones de los desplegables
        $proveedoresFiltro = Empresa::whereIn('id', Articulo::whereNotNull('proveedor_habitual_id')->select('proveedor_habitual_id'))
            ->orderBy('nombre')->pluck('nombre');
        $almacenesFiltro = Almacen::orderBy('nombre')->pluck('nombre', 'id');

        return array_merge(
            compact('articulos', 'prestadosPorCurso', 'resumen', 'tipos', 'buscar', 'tipo', 'estado', 'proveedoresFiltro', 'almacenesFiltro'),
            $f
        );
    }

    // Filtros nuevos de la barra (buscar, tipo y estado ya los recibe datosindice), ya limpios
    public function filtrosDe(Request $request): array
    {
        return [
            'proveedorNombre' => trim((string) $request->query('proveedor', '')),
            'almacenId'       => $request->integer('almacen_id') ?: null,
            'serie'           => in_array($request->query('serie'), ['SI', 'NO'], true) ? $request->query('serie') : '',
            'situacionStock'  => in_array($request->query('stock'), ['bajo_minimo', 'sin_stock', 'prestados'], true) ? $request->query('stock') : '',
        ];
    }

    // Datos de la vista articulo.visualizar (menos rol y nombre)
    public function datosFicha(Articulo $articulo): array
    {
        $articulo->load(['proveedorHabitual', 'stock.almacen']);

        $stockPorAlmacen = $articulo->stock->where('cantidad', '>', 0)
            ->sortBy(fn (Stock $s) => $s->almacen?->nombre)->values();

        $unidades = $articulo->unidades()->with(['almacen', 'curso.formacion'])->orderBy('numero_serie')->get();

        // Revisión periódica de cada unidad
        $unidades->each(fn (ArticuloSerie $u) => $u->proxima_revision =
            $articulo->revision_dias && in_array($u->estado, [EstadoSerie::Disponible, EstadoSerie::EnReparacion], true)
                ? $this->mantenimientoService->proximaRevision($u, $articulo)
                : null);

        return compact('articulo', 'stockPorAlmacen', 'unidades');
    }

    // Desplegables del formulario de artículo
    public function desplegables(): array
    {
        return [
            'tipos'       => $this->opciones(TipoArticulo::class),
            'unidades'    => $this->opciones(UnidadArticulo::class),
            'siNo'        => ['SI' => 'Sí', 'NO' => 'No'],
            'alquilerPor' => collect(AlquilerPor::cases())->mapWithKeys(fn ($c) => [$c->value => ucfirst($c->texto())])->all(),
            'proveedores' => Empresa::conRol(RolEmpresa::Proveedor)->orderBy('nombre')->pluck('nombre', 'id'),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    public function crear(array $datos): Articulo
    {
        return Articulo::create($datos);
    }

    // Lanza DomainException si se cambia el control por nº de serie y ya hay stock o unidades
    public function actualizar(Articulo $articulo, array $datos): void
    {
        if ($datos['controla_serie'] !== $articulo->controla_serie->value && $this->tieneMovimiento($articulo)) {
            throw new \DomainException('No se puede cambiar: el artículo ya tiene stock o unidades con nº de serie.');
        }

        $articulo->update($datos);
    }

    // Lanza DomainException si tiene stock (y QueryException si la BD lo impide:
    // movimientos, unidades o peticiones asociados)
    public function eliminar(Articulo $articulo): void
    {
        if ($this->tieneStock($articulo)) {
            throw new \DomainException("No se puede eliminar «{$articulo->nombre}»: tiene stock.");
        }

        DB::transaction(function () use ($articulo) {
            Stock::where('articulo_id', $articulo->id)->delete(); // filas a 0
            $articulo->delete();
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    private function tieneStock(Articulo $articulo): bool
    {
        return $articulo->stock()->where('cantidad', '>', 0)->exists();
    }

    private function tieneMovimiento(Articulo $articulo): bool
    {
        return $articulo->unidades()->exists() || $this->tieneStock($articulo);
    }

    // Necesita el artículo cargado con la suma 'stock_total'
    private function bajoMinimo(Articulo $articulo): bool
    {
        return $articulo->stock_minimo > 0 && (int) $articulo->stock_total < $articulo->stock_minimo;
    }

    // [VALOR => 'Valor'] para los desplegables ('MATERIAL_DIDACTICO' => 'Material didactico')
    private function opciones(string $enum): array
    {
        return collect($enum::cases())
            ->mapWithKeys(fn ($c) => [$c->value => ucfirst(strtolower(str_replace('_', ' ', $c->value)))])
            ->all();
    }
}