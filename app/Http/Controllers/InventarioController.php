<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Almacen;
use App\Models\Articulo;
use App\Models\ArticuloSerie;
use App\Models\Enums\EstadoSerie;
use App\Models\Enums\LOPD;
use App\Models\Enums\TipoMovimiento;
use App\Models\Incidencia;
use App\Models\Stock;
use App\Services\AlmacenService;
use App\Services\MantenimientoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ajustes, bajas y recuentos de un almacén.
 *
 * - Ajuste +: aparece material que no constaba (con nº de serie: alta de números nuevos
 *   o recuperar una unidad dada de baja, p. ej. un equipo perdido que aparece).
 * - Ajuste −: corrección porque no estaba (con nº de serie, la unidad pasa a BAJA).
 * - Baja: existe pero ya no sirve.
 * - Recuento: se cuenta todo el almacén y se generan los ajustes de las diferencias.
 * Las unidades que salen así cierran sus incidencias y mantenimientos en curso.
 */
class InventarioController extends Controller
{
    use DatosUsuario;

    public const MOTIVOS = [
        'sumar'  => ['Encontrado', 'Error de recuento', 'Donación o regalo', 'Otro'],
        'restar' => ['No se encuentra', 'Error de recuento', 'Robo', 'Otro'],
        'baja'   => ['Roto sin arreglo', 'Obsoleto', 'Caducado', 'Otro'],
    ];

    public function __construct(
        private AlmacenService $almacenService,
        private MantenimientoService $mantenimientoService,
    ) {}

    /* =========================================================
     *  AJUSTE O BAJA DE UN ARTÍCULO
     * ========================================================= */

    // ?articulo_id=
    public function formularioAjuste(Request $request, $almacenId)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $almacen = Almacen::findOrFail($almacenId);

        $articulos = Articulo::where('activo', true)->orderBy('nombre')->get();
        $articulo = $articulos->firstWhere('id', (int) $request->query('articulo_id'));

        $enAlmacen = 0;
        $unidades = collect();
        $deBaja = collect();
        if ($articulo) {
            $enAlmacen = (int) Stock::where('almacen_id', $almacen->id)->where('articulo_id', $articulo->id)->value('cantidad');
            if ($articulo->controla_serie === LOPD::Si) {
                $unidades = ArticuloSerie::where('articulo_id', $articulo->id)->where('almacen_id', $almacen->id)
                    ->whereIn('estado', [EstadoSerie::Disponible->value, EstadoSerie::EnReparacion->value])->orderBy('numero_serie')->get();
                $deBaja = ArticuloSerie::where('articulo_id', $articulo->id)->where('estado', EstadoSerie::Baja->value)->orderBy('numero_serie')->get();
            }
        }

        return view('inventario.ajuste', compact('rol', 'nombre', 'almacen', 'articulos', 'articulo', 'enAlmacen', 'unidades', 'deBaja') + [
            'motivos' => self::MOTIVOS,
        ]);
    }

    public function guardarAjuste(Request $request, $almacenId)
    {
        $almacen = Almacen::findOrFail($almacenId);

        $datos = $request->validate([
            'articulo_id'     => 'required|integer|exists:articulo,id',
            'operacion'       => 'required|in:sumar,restar,baja',
            'motivo'          => 'required|string|max:40',
            'observaciones'   => 'nullable|string|max:140',
            'cantidad'        => 'nullable|integer|min:1|max:100000',
            'serie_ids'       => 'nullable|array',
            'serie_ids.*'     => 'integer|exists:articulo_serie,id',
            'recuperar_ids'   => 'nullable|array',
            'recuperar_ids.*' => 'integer|exists:articulo_serie,id',
            'numeros_serie'   => 'nullable|string|max:2000',
        ], [
            'motivo.required' => 'Indica el motivo.',
            'cantidad.min'    => 'La cantidad tiene que ser al menos 1.',
        ]);

        $articulo = Articulo::findOrFail($datos['articulo_id']);
        $operacion = $datos['operacion'];
        if (! in_array($datos['motivo'], self::MOTIVOS[$operacion], true)) {
            throw ValidationException::withMessages(['motivo' => 'El motivo no corresponde a la operación.']);
        }

        $lineas = $articulo->controla_serie === LOPD::Si
            ? $this->lineasConSerie($articulo, $almacen, $operacion, $datos)
            : [['articulo_id' => $articulo->id, 'cantidad' => (int) ($datos['cantidad']
                ?? throw ValidationException::withMessages(['cantidad' => 'Indica la cantidad.']))]];

        $tipo = $operacion === 'baja' ? TipoMovimiento::Baja : TipoMovimiento::Ajuste;
        $observaciones = 'Motivo: ' . $datos['motivo'] . (! empty($datos['observaciones']) ? ' · ' . $datos['observaciones'] : '');

        DB::transaction(function () use ($almacen, $tipo, $operacion, $lineas, $observaciones) {
            $this->almacenService->registrarMovimiento([
                'tipo'               => $tipo,
                'almacen_origen_id'  => $operacion === 'sumar' ? null : $almacen->id,
                'almacen_destino_id' => $operacion === 'sumar' ? $almacen->id : null,
                'persona_id'         => Auth::user()->persona_id,
                'observaciones'      => $observaciones,
            ], $lineas);

            if ($operacion !== 'sumar') {
                $this->cerrarIncidencias(array_filter(array_column($lineas, 'articulo_serie_id')));
            }
        });

        $unidades = array_sum(array_column($lineas, 'cantidad'));
        $texto = ['sumar' => 'Añadidas', 'restar' => 'Restadas', 'baja' => 'Dadas de baja'][$operacion];

        return redirect()->route('almacen.index', ['almacen_id' => $almacen->id])
            ->with('exito', "$texto $unidades " . ($unidades === 1 ? 'unidad' : 'unidades') . " de «{$articulo->nombre}».");
    }

    // Líneas del movimiento para un artículo con nº de serie
    private function lineasConSerie(Articulo $articulo, Almacen $almacen, string $operacion, array $datos): array
    {
        $lineas = [];

        if ($operacion === 'sumar') {
            // Números nuevos (uno por línea o separados por comas)
            $nuevos = collect(preg_split('/[\s,;]+/', (string) ($datos['numeros_serie'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))
                ->map(fn ($ns) => mb_strtoupper(trim($ns)))->unique()->values();
            foreach ($nuevos as $ns) {
                if (mb_strlen($ns) > 60) {
                    throw ValidationException::withMessages(['numeros_serie' => "El nº de serie $ns es demasiado largo."]);
                }
                $lineas[] = ['articulo_id' => $articulo->id, 'cantidad' => 1, 'numero_serie' => $ns];
            }
            // Unidades dadas de baja que vuelven
            foreach (ArticuloSerie::whereIn('id', $datos['recuperar_ids'] ?? [])->get() as $u) {
                if ($u->articulo_id !== $articulo->id || $u->estado !== EstadoSerie::Baja) {
                    throw ValidationException::withMessages(['recuperar_ids' => "La unidad {$u->numero_serie} no está dada de baja."]);
                }
                $lineas[] = ['articulo_id' => $articulo->id, 'cantidad' => 1, 'articulo_serie_id' => $u->id];
            }
            if (! $lineas) {
                throw ValidationException::withMessages(['numeros_serie' => 'Escribe los nº de serie nuevos o marca las unidades que han aparecido.']);
            }

            return $lineas;
        }

        foreach (ArticuloSerie::whereIn('id', $datos['serie_ids'] ?? [])->get() as $u) {
            if ($u->articulo_id !== $articulo->id || $u->almacen_id !== $almacen->id
                || ! in_array($u->estado, [EstadoSerie::Disponible, EstadoSerie::EnReparacion], true)) {
                throw ValidationException::withMessages(['serie_ids' => "La unidad {$u->numero_serie} no está en este almacén."]);
            }
            $lineas[] = ['articulo_id' => $articulo->id, 'cantidad' => 1, 'articulo_serie_id' => $u->id];
        }
        if (! $lineas) {
            throw ValidationException::withMessages(['serie_ids' => 'Marca las unidades.']);
        }

        return $lineas;
    }

    /* =========================================================
     *  RECUENTO DE UN ALMACÉN
     * ========================================================= */

    public function formularioRecuento($almacenId)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $almacen = Almacen::findOrFail($almacenId);

        [$sinSerie, $conSerie] = $this->contenido($almacen);

        return view('inventario.recuento', compact('rol', 'nombre', 'almacen', 'sinSerie', 'conSerie'));
    }

    public function guardarRecuento(Request $request, $almacenId)
    {
        $almacen = Almacen::findOrFail($almacenId);

        $datos = $request->validate([
            'contado'       => 'nullable|array',
            'contado.*'     => 'nullable|integer|min:0|max:1000000',
            'sistema'       => 'nullable|array',
            'sistema.*'     => 'nullable|integer|min:0',
            'unidades'      => 'nullable|array',   // ids de unidades que se esperaban
            'unidades.*'    => 'integer',
            'estan'         => 'nullable|array',   // ids de unidades encontradas
            'estan.*'       => 'integer',
            'observaciones' => 'nullable|string|max:120',
        ], ['contado.*.min' => 'Lo contado no puede ser negativo.', 'contado.*.integer' => 'Escribe un número entero.']);

        $resultado = DB::transaction(function () use ($almacen, $datos) {
            [$sinSerie, $conSerie] = $this->contenido($almacen, true);
            $mas = [];
            $menos = [];

            // Sin nº de serie: contado − lo que hay
            foreach ($datos['contado'] ?? [] as $articuloId => $contado) {
                if ($contado === null || $contado === '') {
                    continue; // sin contar: no se toca
                }
                $actual = (int) ($sinSerie->firstWhere('articulo.id', (int) $articuloId)['cantidad'] ?? 0);
                $visto = (int) ($datos['sistema'][$articuloId] ?? $actual);
                if ($visto !== $actual) {
                    $nombre = Articulo::find($articuloId)?->nombre;
                    throw ValidationException::withMessages(['contado' => "El stock de «{$nombre}» ha cambiado mientras contabas (había $visto y ahora $actual). Vuelve a abrir el recuento."]);
                }
                $diferencia = (int) $contado - $actual;
                if ($diferencia > 0) {
                    $mas[] = ['articulo_id' => (int) $articuloId, 'cantidad' => $diferencia];
                } elseif ($diferencia < 0) {
                    $menos[] = ['articulo_id' => (int) $articuloId, 'cantidad' => -$diferencia];
                }
            }

            // Con nº de serie: las esperadas que no se han marcado no están
            $esperadas = collect($datos['unidades'] ?? [])->map(fn ($id) => (int) $id);
            $estan = collect($datos['estan'] ?? [])->map(fn ($id) => (int) $id);
            $ahora = $conSerie->flatMap(fn ($g) => $g['unidades'])->keyBy('id');
            foreach ($esperadas->diff($estan) as $id) {
                $u = $ahora->get($id);
                if (! $u) {
                    throw ValidationException::withMessages(['estan' => 'Alguna unidad ha cambiado de sitio mientras contabas. Vuelve a abrir el recuento.']);
                }
                $menos[] = ['articulo_id' => $u->articulo_id, 'cantidad' => 1, 'articulo_serie_id' => $u->id];
            }

            $obs = 'Recuento del ' . now()->format('d/m/Y') . (! empty($datos['observaciones']) ? ' · ' . $datos['observaciones'] : '');
            $cabecera = ['tipo' => TipoMovimiento::Ajuste, 'persona_id' => Auth::user()->persona_id, 'referencia' => 'RECUENTO', 'observaciones' => $obs];

            if ($mas) {
                $this->almacenService->registrarMovimiento($cabecera + ['almacen_destino_id' => $almacen->id], $mas);
            }
            if ($menos) {
                $this->almacenService->registrarMovimiento($cabecera + ['almacen_origen_id' => $almacen->id], $menos);
                $this->cerrarIncidencias(array_filter(array_column($menos, 'articulo_serie_id')));
            }

            return [array_sum(array_column($mas, 'cantidad')), array_sum(array_column($menos, 'cantidad'))];
        });

        [$sobran, $faltan] = $resultado;
        $mensaje = ($sobran || $faltan)
            ? "Recuento guardado: $sobran " . ($sobran === 1 ? 'unidad añadida' : 'unidades añadidas') . " y $faltan " . ($faltan === 1 ? 'restada' : 'restadas') . '.'
            : 'Recuento guardado: todo cuadra, no hay diferencias.';

        return redirect()->route('almacen.index', ['almacen_id' => $almacen->id])->with('exito', $mensaje);
    }

    /**
     * Lo que dice el sistema que hay en el almacén.
     * [sinSerie: [['articulo', 'cantidad']], conSerie: [['articulo', 'unidades' => Collection<ArticuloSerie>]]]
     */
    private function contenido(Almacen $almacen, bool $bloquear = false): array
    {
        $stock = Stock::with('articulo')->where('almacen_id', $almacen->id)
            ->when($bloquear, fn ($q) => $q->lockForUpdate())->get()->keyBy('articulo_id');

        $sinSerie = Articulo::where('activo', true)->where('controla_serie', LOPD::No->value)->orderBy('nombre')->get()
            ->map(fn ($a) => ['articulo' => $a, 'cantidad' => (int) ($stock->get($a->id)?->cantidad ?? 0)])
            ->filter(fn ($f) => $f['cantidad'] > 0 || $f['articulo']->activo)
            ->values();

        $conSerie = ArticuloSerie::with('articulo')->where('almacen_id', $almacen->id)
            ->whereIn('estado', [EstadoSerie::Disponible->value, EstadoSerie::EnReparacion->value])
            ->when($bloquear, fn ($q) => $q->lockForUpdate())
            ->orderBy('numero_serie')->get()
            ->groupBy('articulo_id')
            ->map(fn ($g) => ['articulo' => $g->first()->articulo, 'unidades' => $g])
            ->sortBy(fn ($g) => $g['articulo']->nombre)->values();

        return [$sinSerie, $conSerie];
    }

    // Unidades que salen del inventario: sus incidencias "en reparación" quedan cerradas
    private function cerrarIncidencias(array $serieIds): void
    {
        if (! $serieIds) {
            return;
        }

        Incidencia::whereIn('articulo_serie_id', $serieIds)->whereNull('resuelta_at')
            ->update(['resuelta_at' => now(), 'resuelta_por' => Auth::user()->persona_id]);
        $this->mantenimientoService->cerrar($serieIds, 'Dado de baja');
    }
}
