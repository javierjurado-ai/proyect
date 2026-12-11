<?php

namespace App\Http\Controllers;

use App\Support\Paginacion;
use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\ArticuloSerie;
use App\Models\Empresa;
use App\Models\Enums\EstadoSerie;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoMantenimiento;
use App\Models\Mantenimiento;
use App\Models\MovimientoAlmacenLinea;
use App\Services\MantenimientoService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Routing\Controller;
// Mantenimiento de equipos con nº de serie e historial de cada unidad
class MantenimientoController extends Controller
{
    use DatosUsuario;

    public function __construct(private MantenimientoService $mantenimiento) {}

    // ?filtro=curso|revision|historial
    public function indice(Request $request)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $filtro = in_array($request->query('filtro'), ['curso', 'revision', 'historial'], true) ? $request->query('filtro') : 'curso';

        $enCurso = ArticuloSerie::with(['articulo', 'almacen', 'mantenimientos' => fn ($q) => $q->whereNull('fecha_fin')->with('proveedor')])
            ->where('estado', EstadoSerie::EnReparacion->value)->orderBy('numero_serie')->get()
            ->map(function ($u) {
                $u->parte = $u->mantenimientos->sortByDesc('id')->first();

                return $u;
            })
            ->sortBy(fn ($u) => $u->parte?->fecha_prevista?->timestamp ?? PHP_INT_MAX)->values();

        $revisiones = $this->mantenimiento->revisionesPendientes(7);

        // Filtros de la barra (fecha_desde, fecha_hasta, equipo, articulo, almacen_id, tipo, proveedor_id)
        $filtros    = $this->mantenimiento->filtrosDe($request);
        $enCurso    = $this->mantenimiento->filtrarEnCurso($enCurso, $filtros);
        $revisiones = $this->mantenimiento->filtrarRevisiones($revisiones, $filtros);

        $historial = $filtro === 'historial'
            ? $this->mantenimiento->consultaHistorial($filtros)->with(['unidad.articulo', 'proveedor', 'cerradoPor'])
                ->orderByDesc('fecha_fin')->orderByDesc('id')->paginate(Paginacion::POR_PAGINA)->withQueryString()
            : collect();

        $pestanas = [
            'curso'     => ['En mantenimiento', $enCurso->count()],
            'revision'  => ['Revisión pendiente', $revisiones->count()],
            'historial' => ['Historial', $this->mantenimiento->consultaHistorial($filtros)->count()],
        ];

        // Se pagina después de contar las pestañas (los contadores son del total)
        $enCurso    = Paginacion::coleccion($enCurso);
        $revisiones = Paginacion::coleccion($revisiones);

        $proveedores = $this->proveedores();
        $tipos = TipoMantenimiento::opciones();

        // La vista recibe cada filtro y cada lista de opciones como variable propia ($equipo, $articulosFiltro...)
        return view('mantenimiento.indice', array_merge(
            compact('rol', 'nombre', 'filtro', 'pestanas', 'enCurso', 'revisiones', 'historial', 'proveedores', 'tipos'),
            $filtros,
            $this->mantenimiento->opcionesFiltro()
        ));
    }

    // Historial de una unidad: salidas, devoluciones, incidencias y mantenimientos
    public function unidad($id)
    {
        [$rol, $nombre] = $this->rolYNombre();

        $unidad = ArticuloSerie::with(['articulo', 'almacen', 'curso.formacion'])->findOrFail($id);

        $movimientos = MovimientoAlmacenLinea::with(['movimiento.curso.formacion', 'movimiento.almacenOrigen', 'movimiento.almacenDestino', 'movimiento.persona'])
            ->where('articulo_serie_id', $unidad->id)->get()->pluck('movimiento')->filter()->unique('id');
        $incidencias = $unidad->incidencias()->with('peticionLogistica.curso.formacion')->get();
        $mantenimientos = $unidad->mantenimientos()->with(['proveedor', 'persona', 'cerradoPor'])->get();

        // Línea de tiempo: lo más reciente arriba
        $historia = collect()
            ->merge($movimientos->map(fn ($m) => ['fecha' => $m->fecha, 'clase' => 'movimiento', 'dato' => $m]))
            ->merge($incidencias->map(fn ($i) => ['fecha' => $i->fecha, 'clase' => 'incidencia', 'dato' => $i]))
            ->merge($mantenimientos->map(fn ($m) => ['fecha' => $m->fecha_inicio, 'clase' => 'mantenimiento', 'dato' => $m]))
            ->sortByDesc(fn ($h) => $h['fecha']?->timestamp ?? 0)->values();

        $parte = $mantenimientos->whereNull('fecha_fin')->sortByDesc('id')->first();
        $proximaRevision = $this->mantenimiento->proximaRevision($unidad);
        $costeTotal = (float) $mantenimientos->sum('coste');
        $proveedores = $this->proveedores();
        $tipos = TipoMantenimiento::opciones();

        return view('mantenimiento.unidad', compact(
            'rol', 'nombre', 'unidad', 'historia', 'parte', 'proximaRevision', 'costeTotal', 'proveedores', 'tipos'
        ) + ['vecesFuera' => $movimientos->where('tipo.value', 'SALIDA_CURSO')->count()]);
    }

    public function abrir(Request $request, $id)
    {
        $unidad = ArticuloSerie::findOrFail($id);
        $datos = $request->validate([
            'tipo'           => ['required', Rule::enum(TipoMantenimiento::class)],
            'descripcion'    => 'nullable|string|max:300',
            'fecha_prevista' => 'nullable|date|after_or_equal:today',
            'proveedor_id'   => 'nullable|integer|exists:empresa,id',
        ], ['fecha_prevista.after_or_equal' => 'La fecha prevista no puede ser pasada.']);

        $this->mantenimiento->abrir($unidad, $datos);

        return back()->with('exito', "{$unidad->numero_serie} en mantenimiento: no se podrá servir hasta que lo termines.");
    }

    public function terminar(Request $request, $id)
    {
        $unidad = ArticuloSerie::findOrFail($id);
        $datos = $request->validate([
            'resultado'    => 'nullable|string|max:300',
            'coste'        => 'nullable|numeric|min:0|max:99999999',
            'proveedor_id' => 'nullable|integer|exists:empresa,id',
        ]);

        $this->mantenimiento->terminar($unidad, $datos);

        return back()->with('exito', "{$unidad->numero_serie} vuelve a estar disponible.");
    }

    public function revisar(Request $request, $id)
    {
        $unidad = ArticuloSerie::findOrFail($id);
        $datos = $request->validate(['resultado' => 'nullable|string|max:300']);

        $this->mantenimiento->registrarRevision($unidad, $datos['resultado'] ?? null);

        return back()->with('exito', "Revisión de {$unidad->numero_serie} registrada.");
    }

    private function proveedores()
    {
        return Empresa::conRol(RolEmpresa::Proveedor)->orderBy('nombre')->pluck('nombre', 'id');
    }
}
