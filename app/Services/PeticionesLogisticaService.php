<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\Almacen;
use App\Models\Articulo;
use App\Models\ArticuloSerie;
use App\Models\Centro;
use App\Models\Curso;
use App\Models\Enums\Estado;
use App\Models\Enums\EstadoLogistica;
use App\Models\Enums\EstadoSerie;
use App\Models\Enums\LOPD;
use App\Models\Enums\TipoMovimiento;
use App\Models\Enums\TipoRegistro;
use App\Models\Formacion;
use App\Models\Persona;
use App\Models\PeticionesLogistica;
use App\Models\PeticionesLogisticaPersonaRegistro;
use App\Models\Rol;
use App\Models\Stock;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pedidos de material de los cursos y traspasos entre almacenes: servir, devolver
 * (con incidencias), cambios en pedidos pendientes y datos de las vistas de logística.
 *
 * Errores:
 * - DomainException con el status HTTP como código (409 estado no válido, 422 datos no válidos)
 * - ValidationException para errores de las líneas (se enseñan junto al campo)
 * - ModelNotFoundException (findOrFail) cuando no existe la petición o la línea
 */
class PeticionesLogisticaService
{
    private const PENDIENTES = ['PENDIENTE', 'EN_PROCESO'];

    // Estados del filtro de traspasos: [valor => texto]
    private const ESTADOS_TRASPASO = ['PENDIENTE' => 'Pendiente', 'EN_PROCESO' => 'Enviado en parte', 'COMPLETADA' => 'Recibido', 'CANCELADA' => 'Cancelada'];

    public function __construct(
        private AlmacenService $almacenService,
        private AlquilerService $alquilerService,
        private IncidenciaService $incidenciaService,
        private DisponibilidadService $disponibilidad,
    ) {}

    /* ------------------------------------------------------------------ */
    /*  Inicio de logística                                                */
    /* ------------------------------------------------------------------ */

    // ['rol', 'nombre', 'primerNombre'] de quien entra; null si no tiene rol o no existe su persona
    public function usuario(?int $personaId): ?array
    {
        $rol     = $personaId ? Rol::principal($personaId) : null;
        $persona = $personaId ? Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId) : null;

        if (! $rol || ! $persona) {
            return null;
        }

        return [
            'rol'          => $rol,
            'nombre'       => collect([$persona->nombre, $persona->primer_apellido, $persona->segundo_apellido])->filter()->implode(' '),
            'primerNombre' => $persona->nombre,
        ];
    }

    // Datos del panel logistica.indice (peticiones pendientes, las 5 primeras con detalle)
    public function datosindice(?int $coordinadorId = null): array
    {
        $esCoordinador = $coordinadorId !== null;
        $suyo = fn($c) => $c->where('persona_id', $coordinadorId);

        $todas = PeticionesLogistica::with('curso.formacion')
            ->when(
                $esCoordinador,
                fn($q) => $q->whereHas('curso.contactos', $suyo)->orderByDesc('fecha'),
                fn($q) => $q->where('estado', Estado::Pendiente)->orderBy('fecha'),
            )
            ->get();

        $esUrgente  = fn($p) => $p->estado === Estado::Pendiente && $p->fecha && $p->fecha->lte(now()->addDays(2));
        $pendientes = $todas->where('estado', Estado::Pendiente);

        $peticiones = $todas->take($esCoordinador ? 20 : 5)->map(fn($p) => [
            'id'       => $p->id,
            'curso_id' => $p->curso_id,
            'etiqueta' => $esUrgente($p) ? 'Urgente' : ucfirst(strtolower($p->estado?->value ?? 'sin estado')),
            'color'    => $esUrgente($p) ? 'rojo' : 'gris',
            'titulo'   => 'Petición #' . $p->id,
            'detalle'  => ($p->curso ? $p->curso->codigo_accion . '/' . $p->curso->codigo_grupo . ' · ' . ($p->curso->formacion?->nombre ?? '') . ' · ' : '')
                . 'Para el ' . $p->fecha?->format('d/m/Y'),
        ])->all();

        $datos = [
            'porServir'             => $pendientes->count(),
            'urgentes'              => $pendientes->filter($esUrgente)->count(),
            'peticiones'            => $peticiones,
            'materialFuera'         => 0,
            'devolucionesAtrasadas' => 0,
            'traspasosPorEnviar'    => 0,
            'bajoMinimo'            => collect(),
            'totalPeticiones'       => $todas->count(),
            'misCursos'             => collect(),
        ];

        if ($esCoordinador) {
            $cursos = Curso::whereHas('contactos', $suyo)
                ->with('formacion')
                ->withCount('peticionesLogistica')
                ->orderByDesc('fecha_inicio')
                ->get();

            $datos['misCursos'] = $cursos->map(fn($c) => [
                'id'          => $c->id,
                'titulo'      => $c->codigo_accion . '/' . $c->codigo_grupo . ' · ' . ($c->formacion?->nombre ?? 'Curso'),
                'estado'      => $c->estado()->texto(),
                'color'       => $c->estado()->color(),
                'peticiones'  => $c->peticiones_logistica_count,
            ]);

            // Equipos con nº de serie que sus cursos tienen prestados ahora
            $datos['materialFuera'] = \App\Models\ArticuloSerie::whereIn('curso_id', $cursos->pluck('id'))->count();
        }

        return $datos;
    }

    /* ------------------------------------------------------------------ */
    /*  Servir y devolver material                                         */
    /* ------------------------------------------------------------------ */

    // Sirve el material: SALIDA_CURSO (o TRASPASO) desde el almacén de la petición.
    // Sin "lineas" sirve todo lo pendiente; las unidades con nº de serie se cogen del almacén
    // salvo que se indiquen en articulo_serie_ids. Devuelve la petición actualizada.
    public function servir($id, array $datos, int $personaId): PeticionesLogistica
    {
        $peticion = PeticionesLogistica::with('peticionProductos.articulo')->findOrFail($id);

        if ($peticion->estado === null) {
            throw new DomainException('El coordinador todavía no ha enviado este pedido', 409);
        }
        if (in_array($peticion->estado, [EstadoLogistica::Cancelada, EstadoLogistica::Completada, EstadoLogistica::Devuelta], true)) {
            throw new DomainException('La petición está ' . strtolower($peticion->estado->value), 409);
        }
        if (! $peticion->almacen_id || (! $peticion->curso_id && ! $peticion->esTraspaso())) {
            throw new DomainException('La petición necesita almacén y un curso (o un almacén de destino) para servirse', 422);
        }

        $peticion = DB::transaction(function () use ($peticion, $datos, $personaId) {
            [$lineasMov, $porLinea] = $this->prepararLineas(
                $peticion,
                $datos['lineas'] ?? null,
                fn($p) => $p->cantidad - $p->cantidad_servida,
                fn($articulo, $cantidad) => ArticuloSerie::where('articulo_id', $articulo->id)
                    ->where('almacen_id', $peticion->almacen_id)
                    ->where('estado', EstadoSerie::Disponible->value)
                    ->orderBy('id')->limit($cantidad)->pluck('id')->all(),
                'servir'
            );

            // Traspaso: el material pasa del almacén de origen al de destino en un solo paso
            $this->almacenService->registrarMovimiento([
                'tipo'                    => $peticion->esTraspaso() ? TipoMovimiento::Traspaso : TipoMovimiento::SalidaCurso,
                'almacen_origen_id'       => $peticion->almacen_id,
                'almacen_destino_id'      => $peticion->almacen_destino_id,
                'curso_id'                => $peticion->esTraspaso() ? null : $peticion->curso_id,
                'peticiones_logistica_id' => $peticion->id,
                'persona_id'              => $personaId,
                'referencia'              => $datos['seguimiento'] ?? null,
                'observaciones'           => $datos['observaciones'] ?? null,
            ], $lineasMov);

            foreach ($porLinea as $productoId => $cantidad) {
                $peticion->peticionProductos()->whereKey($productoId)->increment('cantidad_servida', $cantidad);
            }

            $pendiente = $peticion->peticionProductos()->whereColumn('cantidad_servida', '<', 'cantidad')->exists();
            $peticion->fill(array_filter([
                'transportista' => $datos['transportista'] ?? null,
                'seguimiento'   => $datos['seguimiento'] ?? null,
            ]));
            // Cada envío suma su coste (un pedido se puede servir en varias veces)
            if (! empty($datos['coste_envio'])) {
                $peticion->coste_envio = round((float) $peticion->coste_envio + (float) $datos['coste_envio'], 2);
            }
            // Un traspaso servido del todo queda COMPLETADO (no se devuelve)
            $peticion->estado = $pendiente
                ? EstadoLogistica::EnProceso
                : ($peticion->esTraspaso() ? EstadoLogistica::Completada : EstadoLogistica::Entregada);
            $peticion->save();

            // Fija el precio y el importe del alquiler de lo que ha salido
            $this->alquilerService->guardar($peticion->fresh('peticionProductos.articulo', 'curso'));

            PeticionesLogisticaPersonaRegistro::create([
                'tipo_registro'           => TipoRegistro::Servido,
                'fecha'                   => now()->toDateString(),
                'tiempo'                  => now()->format('H:i:s'),
                'peticiones_logistica_id' => $peticion->id,
                'persona_id'              => $personaId,
            ]);

            return $peticion;
        });

        return $peticion->fresh(['peticionProductos.articulo', 'movimientos']);
    }

    // Devuelve el material retornable: DEVOLUCION_CURSO al almacén indicado (o al de la petición).
    // Sin "lineas" devuelve todo lo pendiente menos lo que se declare perdido.
    // $sinDevolucion: solo se declaran pérdidas, no vuelve nada.
    // Devuelve ['peticion' => ..., 'incidencias' => incidencias creadas]
    public function devolver($id, array $datos, bool $sinDevolucion, int $personaId): array
    {
        $peticion = PeticionesLogistica::with('peticionProductos.articulo', 'curso')->findOrFail($id);

        if ($peticion->esTraspaso()) {
            throw new DomainException('Un traspaso entre almacenes no se devuelve: haz otro traspaso en sentido contrario', 422);
        }

        $almacenId = $datos['almacen_id'] ?? $peticion->almacen_id;
        if (! $almacenId) {
            throw new DomainException('Indica el almacén al que vuelve el material', 422);
        }

        $incidencias    = $this->incidenciaService->normalizar($peticion, $datos['incidencias'] ?? []);
        $perdidas       = $this->incidenciaService->perdidasPorLinea($incidencias);
        $seriesPerdidas = $this->incidenciaService->unidades($incidencias, true);
        $seriesConDano  = $this->incidenciaService->unidades($incidencias, false);

        [$peticion, $creadas] = DB::transaction(function () use ($peticion, $datos, $almacenId, $incidencias, $perdidas, $seriesPerdidas, $seriesConDano, $sinDevolucion, $personaId) {
            $pendienteDe = fn($p) => $p->articulo?->retornable === LOPD::Si
                ? $p->pendiente_devolucion - ($perdidas[$p->id] ?? 0)
                : 0;

            $devolucion = null;
            $porLinea   = [];
            $quedaAlgo  = $peticion->peticionProductos->contains(fn($p) => $pendienteDe($p) > 0);

            // Si solo se declaran pérdidas (o se pierde todo lo que quedaba), no hay devolución
            if (! $sinDevolucion && (isset($datos['lineas']) || $quedaAlgo || $incidencias->isEmpty())) {
                [$lineasMov, $porLinea] = $this->prepararLineas(
                    $peticion,
                    $datos['lineas'] ?? null,
                    $pendienteDe,
                    // Primero las unidades con daño declarado; nunca las perdidas
                    fn($articulo, $cantidad) => ArticuloSerie::where('articulo_id', $articulo->id)
                        ->where('curso_id', $peticion->curso_id)
                        ->where('estado', EstadoSerie::Prestado->value)
                        ->whereNotIn('id', $seriesPerdidas ?: [0])
                        ->orderByRaw('CASE WHEN id IN (' . implode(',', array_map('intval', $seriesConDano ?: [0])) . ') THEN 0 ELSE 1 END')
                        ->orderBy('id')->limit($cantidad)->pluck('id')->all(),
                    'devolver'
                );

                $devolucion = $this->almacenService->registrarMovimiento([
                    'tipo'                    => TipoMovimiento::DevolucionCurso,
                    'almacen_destino_id'      => $almacenId,
                    'curso_id'                => $peticion->curso_id,
                    'peticiones_logistica_id' => $peticion->id,
                    'persona_id'              => $personaId,
                    'observaciones'           => $datos['observaciones'] ?? null,
                ], $lineasMov);

                foreach ($porLinea as $productoId => $cantidad) {
                    $peticion->peticionProductos()->whereKey($productoId)->increment('cantidad_devuelta', $cantidad);
                }
            }

            $creadas = $this->incidenciaService->aplicar($peticion, $incidencias, $devolucion, $porLinea, $almacenId);

            // DEVUELTA cuando ya no queda nada retornable fuera (lo perdido no cuenta)
            $quedaFuera = $peticion->peticionProductos()
                ->whereRaw('cantidad_devuelta + cantidad_perdida < cantidad_servida')
                ->whereHas('articulo', fn($q) => $q->where('retornable', LOPD::Si->value))
                ->exists();
            if (! $quedaFuera) {
                $peticion->estado = EstadoLogistica::Devuelta;
                $peticion->save();
            }

            PeticionesLogisticaPersonaRegistro::create([
                'tipo_registro'           => TipoRegistro::Devuelto,
                'fecha'                   => now()->toDateString(),
                'tiempo'                  => now()->format('H:i:s'),
                'peticiones_logistica_id' => $peticion->id,
                'persona_id'              => $personaId,
            ]);

            return [$peticion, $creadas];
        });

        return [
            'peticion'    => $peticion->fresh(['peticionProductos.articulo', 'movimientos', 'incidencias']),
            'incidencias' => $creadas,
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Vistas de pedidos                                                  */
    /* ------------------------------------------------------------------ */

    // Datos de la vista pedidosLogistica.indice ($filtro: servir|fuera|cerradas|todas)
    // $filtros (opcional) sale de filtrosPedidosDe(): fechas, formación, destino y material
    public function datosPedidos(string $filtro, $almacenId, array $filtros = []): array
    {
        $f = $filtros + ['fDesde' => '', 'fHasta' => '', 'formacionNombre' => '', 'centroNombre' => '', 'materialTexto' => ''];

        $grupos = [
            'servir'   => self::PENDIENTES,
            'fuera'    => ['ENTREGADA'],
            'cerradas' => ['DEVUELTA', 'COMPLETADA', 'CANCELADA'],
        ];

        // Los carritos sin enviar (estado NULL) no son de logística todavía
        $base = PeticionesLogistica::whereNull('almacen_destino_id')->whereNotNull('estado')
            ->when(filled($almacenId), fn($q) => $q->where('almacen_id', $almacenId));

        // El contador del menú no depende de los filtros de búsqueda
        $contadores = ['pedidos' => (clone $base)->whereIn('estado', $grupos['servir'])->count() ?: null];

        $base->when($f['fDesde'] !== '', fn($q) => $q->whereDate('fecha_necesaria', '>=', $f['fDesde']))
            ->when($f['fHasta'] !== '', fn($q) => $q->whereDate('fecha_necesaria', '<=', $f['fHasta']))
            ->when($f['formacionNombre'] !== '', fn($q) => $q->whereHas('curso.formacion', fn($x) => $x->where('nombre', 'like', "%{$f['formacionNombre']}%")))
            ->when($f['centroNombre'] !== '', fn($q) => $q->whereHas('centro', fn($c) => $c->where('nombre', 'like', "%{$f['centroNombre']}%")))
            // Material: nombre del artículo o texto libre de la línea
            ->when($f['materialTexto'] !== '', fn($q) => $q->whereHas('peticionProductos', fn($l) => $l->where(fn($w) => $w
                ->where('producto', 'like', "%{$f['materialTexto']}%")
                ->orWhereHas('articulo', fn($a) => $a->where('nombre', 'like', "%{$f['materialTexto']}%")))));

        $contar   = fn(array $estados) => (clone $base)->whereIn('estado', $estados)->count();
        $pestanas = [
            'servir'   => ['Por servir', $contar($grupos['servir'])],
            'fuera'    => ['Material fuera', $contar($grupos['fuera'])],
            'cerradas' => ['Cerradas', $contar($grupos['cerradas'])],
            'todas'    => ['Todas', (clone $base)->count()],
        ];

        $peticiones = (clone $base)
            ->with(['curso.formacion', 'centro', 'almacen', 'peticionProductos.articulo'])
            ->when(isset($grupos[$filtro]), fn($q) => $q->whereIn('estado', $grupos[$filtro]))
            ->orderByRaw('fecha_necesaria IS NULL, fecha_necesaria')
            ->get();

        $almacenes  = Almacen::orderBy('nombre')->get();

        // Opciones de los desplegables: solo lo que aparece en pedidos de cursos
        $pedidos           = PeticionesLogistica::whereNull('almacen_destino_id')->whereNotNull('estado');
        $formacionesFiltro = Formacion::whereHas('cursos', fn($c) => $c->whereIn('id', (clone $pedidos)->select('curso_id')))
            ->orderBy('nombre')->pluck('nombre');
        $centrosFiltro     = Centro::whereIn('id', (clone $pedidos)->select('centro_id'))->orderBy('nombre')->pluck('nombre');

        // Faltas por fechas de los pendientes (un cálculo por almacén)
        $faltas     = [];
        $pendientes = $peticiones->filter(fn($p) => in_array($p->estado->value, self::PENDIENTES, true) && $p->almacen_id);
        foreach ($pendientes->groupBy('almacen_id') as $idAlmacen => $grupo) {
            $datos = $this->disponibilidad->cargar($idAlmacen, $this->disponibilidad->articulosDeAlmacen($idAlmacen));
            foreach ($grupo as $p) {
                $faltas[$p->id] = array_sum(array_column($this->disponibilidad->comprobar($p, $datos), 'falta'));
            }
        }

        // Las faltas se calculan con todas las peticiones (van por orden de fecha); luego se pagina
        $peticiones = Paginacion::coleccion($peticiones);

        return array_merge(compact('peticiones', 'pestanas', 'filtro', 'almacenes', 'contadores', 'faltas', 'formacionesFiltro', 'centrosFiltro'), $f);
    }

    // Filtros de la barra de pedidos, ya limpios (las fechas solo se aceptan en formato AAAA-MM-DD)
    public function filtrosPedidosDe(Request $request): array
    {
        $fecha = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';

        return [
            'fDesde'          => $fecha($request->query('fecha_desde')),
            'fHasta'          => $fecha($request->query('fecha_hasta')),
            'formacionNombre' => trim((string) $request->query('formacion_nombre', '')),
            'centroNombre'    => trim((string) $request->query('centro', '')),
            'materialTexto'   => trim((string) $request->query('material', '')),
        ];
    }

    // Datos de la vista pedidosLogistica.visualizar (null si es un carrito sin enviar)
    public function datosPeticion($id): ?array
    {
        $peticion = PeticionesLogistica::with([
            'curso.formacion',
            'centro',
            'almacen',
            'almacenDestino',
            'solicitante',
            'peticionProductos.articulo',
            'incidencias.articulo',
            'incidencias.unidad',
            'incidencias.empresa',
            'incidencias.lineasFactura',
            'movimientos.persona',
            'movimientos.lineas.articulo',
            'movimientos.lineas.unidad',
        ])->findOrFail($id);

        // Un carrito sin enviar todavía es cosa del coordinador
        if ($peticion->estado === null) {
            return null;
        }

        // Stock en el almacén de la petición y en los demás, por artículo
        $articuloIds = $peticion->peticionProductos->pluck('articulo_id')->filter()->unique();
        $stock       = Stock::whereIn('articulo_id', $articuloIds)->with('almacen')->get()->groupBy('articulo_id');

        $lineas = $peticion->peticionProductos->map(function ($p) use ($peticion, $stock) {
            $enAlmacen = (int) optional($stock->get($p->articulo_id)?->firstWhere('almacen_id', $peticion->almacen_id))->cantidad;
            $porServir = max(0, $p->cantidad - $p->cantidad_servida);
            $otros     = ($stock->get($p->articulo_id) ?? collect())
                ->filter(fn($s) => $s->almacen_id != $peticion->almacen_id && $s->cantidad > 0)
                ->values();

            return [
                'producto'       => $p,
                'enAlmacen'      => $enAlmacen,
                'porServir'      => $porServir,
                'falta'          => max(0, $porServir - $enAlmacen),
                'porDevolver'    => $p->articulo?->retornable === LOPD::Si ? $p->pendiente_devolucion : 0,
                'otrosAlmacenes' => $otros,
            ];
        });

        // Alquiler: lo guardado si ya está facturado; si no, el cálculo con lo servido hasta ahora
        $alquiler    = $this->alquilerService->desglose($peticion);
        $facturacion = $alquiler ? $this->alquilerService->situacion($peticion) : null;

        $puedeServir   = in_array($peticion->estado->value, self::PENDIENTES, true) && $lineas->sum('porServir') > 0;
        $puedeDevolver = ! $peticion->esTraspaso() && $lineas->sum('porDevolver') > 0;

        // Para declarar incidencias al devolver: unidades prestadas al curso y empresas a las que cobrar
        $unidadesFuera = $puedeDevolver && $peticion->curso_id
            ? ArticuloSerie::where('curso_id', $peticion->curso_id)->where('estado', EstadoSerie::Prestado->value)
            ->whereIn('articulo_id', $articuloIds)->orderBy('numero_serie')->get(['id', 'articulo_id', 'numero_serie'])
            ->groupBy('articulo_id')->map(fn($g) => $g->pluck('numero_serie', 'id'))
            : collect();
        $empresasCurso = $peticion->curso ? $peticion->curso->empresas()->orderBy('nombre')->pluck('nombre', 'empresa.id') : collect();

        // Líneas de texto libre: catálogo para asignarles un artículo. Almacén: se puede cambiar si no ha salido nada
        $pendiente = in_array($peticion->estado?->value, self::PENDIENTES, true);
        $catalogo  = $pendiente && $peticion->peticionProductos->contains(fn($l) => ! $l->articulo_id && $l->cantidad_servida === 0)
            ? Articulo::where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'codigo', 'retornable'])
            : collect();
        $almacenesCambio = $pendiente && ! $peticion->esTraspaso() && $peticion->peticionProductos->sum('cantidad_servida') === 0
            ? Almacen::where('activo', true)->orderBy('nombre')->pluck('nombre', 'id')
            : collect();

        // ¿Llega el material para sus fechas, contando las reservas de otros pedidos?
        $reserva = $this->disponibilidad->comprobar($peticion);
        $periodo = $reserva ? $this->disponibilidad->periodo($peticion) : null;

        return compact('peticion', 'lineas', 'puedeServir', 'puedeDevolver', 'alquiler', 'facturacion', 'unidadesFuera', 'empresasCurso', 'reserva', 'periodo', 'catalogo', 'almacenesCambio');
    }

    /* ------------------------------------------------------------------ */
    /*  Cambios en pedidos pendientes                                      */
    /* ------------------------------------------------------------------ */

    // Asigna un artículo del catálogo a una línea de texto libre. Devuelve [texto anterior, artículo]
    public function asignarArticulo($id, $lineaId, int $articuloId): array
    {
        $peticion = PeticionesLogistica::findOrFail($id);
        $linea    = $peticion->peticionProductos()->findOrFail($lineaId);

        if (! in_array($peticion->estado?->value, self::PENDIENTES, true) || $linea->cantidad_servida > 0) {
            throw new DomainException('Solo se puede cambiar el artículo de una línea que aún no ha salido.', 409);
        }

        $texto    = $linea->producto;
        $articulo = Articulo::findOrFail($articuloId);
        $linea->update(['articulo_id' => $articulo->id, 'producto' => $articulo->nombre]);

        return [$texto, $articulo];
    }

    // Cambia el almacén de un pedido que todavía no ha empezado a servirse. Devuelve el almacén nuevo
    public function cambiarAlmacen($id, int $almacenId): Almacen
    {
        $peticion = PeticionesLogistica::with('peticionProductos')->findOrFail($id);

        if (
            $peticion->esTraspaso() || ! in_array($peticion->estado?->value, self::PENDIENTES, true)
            || $peticion->peticionProductos->sum('cantidad_servida') > 0
        ) {
            throw new DomainException('El almacén solo se cambia antes de servir nada.', 409);
        }

        $peticion->update(['almacen_id' => $almacenId]);

        return Almacen::findOrFail($almacenId);
    }

    /* ------------------------------------------------------------------ */
    /*  Traspasos entre almacenes                                          */
    /* ------------------------------------------------------------------ */

    // Datos de la vista traspasos.indice: los que me piden (salen de mi almacén) y los que he pedido (llegan a él)
    // $filtros (opcional) sale de filtrosTraspasosDe(): fechas, otro almacén, formación, material y estado
    public function datosTraspasos(Collection $misAlmacenes, $almacenId, string $lado, array $filtros = []): array
    {
        $f = $filtros + ['fDesde' => '', 'fHasta' => '', 'otroAlmacen' => '', 'formacionNombre' => '', 'materialTexto' => '', 'estado' => ''];

        $almacen = $misAlmacenes->firstWhere('id', (int) $almacenId) ?? $misAlmacenes->first();

        $consulta = fn() => PeticionesLogistica::whereNotNull('almacen_destino_id')
            ->with(['almacen', 'almacenDestino', 'curso.formacion', 'solicitante', 'peticionProductos.articulo']);

        $mePiden  = $almacen ? $consulta()->where('almacen_id', $almacen->id)->orderByRaw("estado = 'COMPLETADA', fecha_necesaria")->get() : collect();
        $hePedido = $almacen ? $consulta()->where('almacen_destino_id', $almacen->id)->orderByRaw("estado = 'COMPLETADA', fecha_necesaria")->get() : collect();

        $traspasos = $lado === 'pedido' ? $hePedido : $mePiden;
        // Los contadores de las tarjetas y del menú no dependen de los filtros de búsqueda
        $porEnviar = $mePiden->whereIn('estado', [EstadoLogistica::Pendiente, EstadoLogistica::EnProceso])->count();
        $enCamino  = $hePedido->whereIn('estado', [EstadoLogistica::Pendiente, EstadoLogistica::EnProceso])->count();

        // Opciones de los desplegables, sacadas de los traspasos de esta dirección
        $otro              = fn($t) => $lado === 'pedido' ? $t->almacen?->nombre : $t->almacenDestino?->nombre;
        $almacenesFiltro   = $traspasos->map($otro)->filter()->unique()->sort()->values();
        $formacionesFiltro = $traspasos->map(fn($t) => $t->curso?->formacion?->nombre)->filter()->unique()->sort()->values();
        $estadosFiltro     = self::ESTADOS_TRASPASO;

        // Se filtra sobre la lista ya cargada (no está paginada)
        $contiene  = fn($texto, $buscado) => mb_stripos((string) $texto, $buscado) !== false;
        $traspasos = $traspasos->filter(function ($t) use ($otro, $contiene, $f) {
            $necesaria = $t->fecha_necesaria?->toDateString();

            if ($f['fDesde'] !== '' && ($necesaria === null || $necesaria < $f['fDesde'])) return false;
            if ($f['fHasta'] !== '' && ($necesaria === null || $necesaria > $f['fHasta'])) return false;
            if ($f['otroAlmacen'] !== '' && ! $contiene($otro($t), $f['otroAlmacen'])) return false;
            if ($f['formacionNombre'] !== '' && ! $contiene($t->curso?->formacion?->nombre, $f['formacionNombre'])) return false;
            if ($f['estado'] !== '' && $t->estado?->value !== $f['estado']) return false;

            // Material: nombre del artículo o texto libre de alguna línea
            if ($f['materialTexto'] !== '' && ! $t->peticionProductos->contains(
                fn($l) => $contiene($l->articulo?->nombre, $f['materialTexto']) || $contiene($l->producto, $f['materialTexto'])
            )) return false;

            return true;
        })->values();
        $traspasos = Paginacion::coleccion($traspasos);

        return array_merge(
            compact('misAlmacenes', 'almacen', 'lado', 'traspasos', 'porEnviar', 'enCamino', 'almacenesFiltro', 'formacionesFiltro', 'estadosFiltro'),
            $f
        );
    }

    // Filtros de la barra de traspasos, ya limpios (las fechas solo se aceptan en formato AAAA-MM-DD)
    public function filtrosTraspasosDe(Request $request): array
    {
        $fecha = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';

        return [
            'fDesde'          => $fecha($request->query('fecha_desde')),
            'fHasta'          => $fecha($request->query('fecha_hasta')),
            'otroAlmacen'     => trim((string) $request->query('otro_almacen', '')),
            'formacionNombre' => trim((string) $request->query('formacion_nombre', '')),
            'materialTexto'   => trim((string) $request->query('material', '')),
            'estado'          => array_key_exists((string) $request->query('estado'), self::ESTADOS_TRASPASO) ? (string) $request->query('estado') : '',
        ];
    }

    // Datos de la vista traspasos.formulario. $inicial: articulo_id, cantidad y curso_id para venir rellenado
    public function datosFormularioTraspaso($origen, $destino, ?int $destinoPorDefecto, array $inicial): array
    {
        $almacenes = Almacen::where('activo', true)->orderBy('nombre')->get();
        $destino   = (int) ($destino ?? $destinoPorDefecto);
        $origen    = (int) ($origen ?? $almacenes->firstWhere('id', '!=', $destino)?->id);
        $articulos = Articulo::where('activo', true)->orderBy('nombre')->get();
        $stock     = Stock::all()->groupBy('articulo_id')->map(fn($filas) => $filas->pluck('cantidad', 'almacen_id'));
        $cursos    = Curso::with('formacion')->whereDate('fecha_fin', '>=', today())->orderBy('fecha_inicio')->get();

        return compact('almacenes', 'origen', 'destino', 'articulos', 'stock', 'cursos', 'inicial');
    }

    // Crea la petición de traspaso ($datos validados). Si el origen no tiene tanto ahora mismo, ValidationException
    public function guardarTraspaso(array $datos, int $personaId): void
    {
        foreach ($datos['productos'] as $i => $p) {
            $hay = (int) Stock::where('almacen_id', $datos['almacen_id'])->where('articulo_id', $p['articulo_id'])->value('cantidad');
            if ($p['cantidad'] > $hay) {
                $articulo = Articulo::find($p['articulo_id']);
                throw ValidationException::withMessages([
                    "productos.$i.cantidad" => "El almacén de origen solo tiene $hay de «{$articulo->nombre}».",
                ]);
            }
        }

        DB::transaction(function () use ($datos, $personaId) {
            $peticion = PeticionesLogistica::create([
                'almacen_id'         => $datos['almacen_id'],
                'almacen_destino_id' => $datos['almacen_destino_id'],
                'curso_id'           => $datos['curso_id'] ?? null,
                'solicitante_id'     => $personaId,
                'fecha'              => today(),
                'fecha_necesaria'    => $datos['fecha_necesaria'] ?? null,
                'estado'             => EstadoLogistica::Pendiente,
                'observaciones'      => $datos['observaciones'] ?? null,
            ]);
            foreach ($datos['productos'] as $p) {
                $peticion->peticionProductos()->create($p);
            }
            PeticionesLogisticaPersonaRegistro::create([
                'tipo_registro'           => TipoRegistro::SolicitarTranspaso,
                'fecha'                   => now()->toDateString(),
                'tiempo'                  => now()->format('H:i:s'),
                'peticiones_logistica_id' => $peticion->id,
                'persona_id'              => $personaId,
            ]);
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Reglas de validación                                               */
    /* ------------------------------------------------------------------ */

    // Líneas de un movimiento (servir o devolver)
    public static function reglasMovimiento(): array
    {
        return [
            'observaciones'                 => 'nullable|string|max:200',
            'lineas'                        => 'sometimes|array|min:1',
            'lineas.*.peticion_producto_id' => 'required|integer|exists:peticion_producto,id',
            'lineas.*.cantidad'             => 'required|integer|min:1',
            'lineas.*.articulo_serie_ids'   => 'nullable|array',
            'lineas.*.articulo_serie_ids.*' => 'integer|exists:articulo_serie,id',
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Convierte las líneas de la petición en líneas de movimiento.
    // $pendienteDe: cuánto queda por servir/devolver de cada línea.
    // $unidadesAuto: qué unidades con nº de serie coger si no se indican.
    // Devuelve [líneas del movimiento, cantidad por peticion_producto_id].
    private function prepararLineas(PeticionesLogistica $peticion, ?array $lineas, callable $pendienteDe, callable $unidadesAuto, string $accion): array
    {
        $productos = $peticion->peticionProductos->keyBy('id');

        // Sin líneas: todo lo pendiente
        if ($lineas === null) {
            $lineas = $productos->map(fn($p) => ['peticion_producto_id' => $p->id, 'cantidad' => $pendienteDe($p)])
                ->filter(fn($l) => $l['cantidad'] > 0)->values()->all();
        }

        if (empty($lineas)) {
            throw ValidationException::withMessages(['lineas' => "No queda material por $accion."]);
        }

        $lineasMov = [];
        $porLinea  = [];

        foreach ($lineas as $i => $linea) {
            $producto = $productos->get($linea['peticion_producto_id']);
            if (! $producto) {
                throw ValidationException::withMessages(["lineas.$i.peticion_producto_id" => 'La línea no es de esta petición.']);
            }
            $articulo = $producto->articulo;
            if (! $articulo) {
                throw ValidationException::withMessages(["lineas.$i" => "La línea «{$producto->producto}» no tiene artículo del catálogo."]);
            }

            $cantidad  = (int) $linea['cantidad'];
            $pendiente = $pendienteDe($producto);
            if ($cantidad > $pendiente) {
                throw ValidationException::withMessages([
                    "lineas.$i.cantidad" => "De «{$articulo->nombre}» solo quedan $pendiente por $accion.",
                ]);
            }

            if ($articulo->controla_serie === LOPD::Si) {
                $ids = $linea['articulo_serie_ids'] ?? $unidadesAuto($articulo, $cantidad);
                if (count($ids) !== $cantidad) {
                    throw ValidationException::withMessages([
                        "lineas.$i.articulo_serie_ids" => "Para $accion $cantidad de «{$articulo->nombre}» hacen falta $cantidad unidades y hay " . count($ids) . '.',
                    ]);
                }
                foreach ($ids as $serieId) {
                    $lineasMov[] = ['articulo_id' => $articulo->id, 'cantidad' => 1, 'articulo_serie_id' => $serieId];
                }
            } else {
                $lineasMov[] = ['articulo_id' => $articulo->id, 'cantidad' => $cantidad];
            }

            $porLinea[$producto->id] = ($porLinea[$producto->id] ?? 0) + $cantidad;
        }

        return [$lineasMov, $porLinea];
    }
}
