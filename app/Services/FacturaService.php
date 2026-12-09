<?php

namespace App\Services;

use App\Models\Cobro;
use App\Models\Curso;
use App\Models\Empresa;
use App\Models\Enums\EstadoFactura;
use App\Models\Enums\FormaPago;
use App\Models\Enums\LOPD;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoCoste;
use App\Models\Enums\TipoFactura;
use App\Models\Factura;
use App\Models\Incidencia;
use App\Models\PeticionesLogistica;
use App\Models\SerieFactura;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Facturas: borradores, emisión (numeración y huella encadenada), rectificativas, cobros,
 * alquiler de material, cargos por incidencias, pendientes de facturar y series.
 *
 * La usan la API (FacturaController) y las pantallas (FacturacionService).
 * Las reglas de negocio lanzan DomainException con el mensaje y, como código, el status HTTP
 * que corresponde (404 no encontrado, 409 estado no válido, 422 datos no válidos).
 */
class FacturaService
{
    public function __construct(private AlquilerService $alquiler) {}

    /* ------------------------------------------------------------------ */
    /*  Facturas                                                           */
    /* ------------------------------------------------------------------ */

    // Filtros: estado, empresa_id, curso_id, anio
    public function listar(array $filtros): Collection
    {
        return Factura::with(['serie', 'empresa', 'curso.formacion'])
            ->withSum('cobros as cobrado', 'importe')
            ->when(filled($filtros['estado'] ?? null), fn($q) => $q->where('estado', $filtros['estado']))
            ->when(filled($filtros['empresa_id'] ?? null), fn($q) => $q->where('empresa_id', $filtros['empresa_id']))
            ->when(filled($filtros['curso_id'] ?? null), fn($q) => $q->where('curso_id', $filtros['curso_id']))
            ->when(filled($filtros['anio'] ?? null), fn($q) => $q->whereYear('fecha_emision', $filtros['anio']))
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->get()
            ->each(fn($f) => $f->append('numero_completo'));
    }

    // Factura con líneas y cobros
    public function obtener($id): Factura
    {
        $factura = Factura::with(['serie', 'empresa', 'curso.formacion', 'lineas', 'cobros', 'facturaRectificada', 'rectificativas'])->find($id);
        if (! $factura) {
            throw new DomainException('Factura no encontrada', 404);
        }

        return $factura->append(['numero_completo', 'cobrado', 'pendiente_cobro']);
    }

    // Factura en BORRADOR con sus líneas ($datos validados con reglasFactura())
    public function crear(array $datos): Factura
    {
        if (! Empresa::find($datos['empresa_id'])?->tieneRol(RolEmpresa::Cliente)) {
            throw new DomainException('La empresa no tiene el rol CLIENTE', 422);
        }

        $factura = DB::transaction(function () use ($datos) {
            $lineas = $datos['lineas'];
            unset($datos['lineas']);

            $factura = Factura::create($datos + $this->cabeceraBorrador());
            $this->guardarLineas($factura, $lineas);

            return $factura;
        });

        return $factura->load('lineas');
    }

    // Reglas para actualizar un borrador (las rectificativas admiten cantidades negativas)
    public function reglasActualizacion($id): array
    {
        $factura = $this->borrador($id);

        $reglas = self::reglasFactura();
        if ($factura->tipo === TipoFactura::Rectificativa) {
            $reglas['lineas.*.cantidad'] = 'nullable|numeric|not_in:0';
        }

        return $reglas;
    }

    // Actualiza un BORRADOR (sustituye todas sus líneas)
    public function actualizar($id, array $datos): Factura
    {
        $factura = $this->borrador($id);

        DB::transaction(function () use ($factura, $datos) {
            $lineas = $datos['lineas'];
            unset($datos['lineas']);

            $factura->update($datos);
            $factura->lineas()->delete();
            $this->guardarLineas($factura, $lineas);
        });

        return $factura->fresh('lineas');
    }

    // Solo BORRADOR
    public function eliminar($id): void
    {
        $factura = $this->buscar($id);
        if ($factura->estado !== EstadoFactura::Borrador) {
            throw new DomainException('Una factura emitida no se puede eliminar. Haz una rectificativa.', 409);
        }

        DB::transaction(function () use ($factura) {
            $factura->lineas()->delete();
            $factura->delete();
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Emisión y rectificativas                                           */
    /* ------------------------------------------------------------------ */

    // Asigna número de la serie, copia los datos del cliente, calcula vencimiento y totales, y la cierra
    public function emitir($id, ?string $fechaEmision): Factura
    {
        $factura = Factura::with('lineas', 'empresa')->find($id);
        if (! $factura) {
            throw new DomainException('Factura no encontrada', 404);
        }
        if ($factura->estado !== EstadoFactura::Borrador) {
            throw new DomainException('La factura ya está emitida', 409);
        }
        if ($factura->lineas->isEmpty()) {
            throw new DomainException('La factura no tiene líneas', 422);
        }

        $fecha = Carbon::parse($fechaEmision ?? today());

        $factura = DB::transaction(function () use ($factura, $fecha) {
            // Bloquea TODAS las series: así dos emisiones a la vez (aunque sean de series distintas)
            // van una detrás de otra y no cogen ni el mismo número ni la misma huella anterior.
            SerieFactura::lockForUpdate()->get();
            $serie = SerieFactura::find($factura->serie_factura_id);

            if ($serie->anio !== $fecha->year) {
                // Al lanzar dentro de la transacción no se guarda nada
                throw new DomainException("La serie {$serie->codigo}-{$serie->anio} no corresponde al año de emisión ({$fecha->year}). Crea la serie de ese año.", 422);
            }

            $serie->increment('ultimo_numero');
            $empresa = $factura->empresa;

            $factura->fill([
                'numero'            => $serie->ultimo_numero,
                'fecha_emision'     => $fecha,
                'fecha_vencimiento' => $fecha->copy()->addDays($empresa->dias_vencimiento ?? 30),
                'cliente_cif'       => $empresa->cif,
                'cliente_nombre'    => $empresa->nombre,
                'cliente_direccion' => collect([
                    $empresa->direccion,
                    trim(($empresa->codigo_postal ?? '') . ' ' . ($empresa->municipio ?? '')),
                    $empresa->provincia,
                ])->filter()->implode(', ') ?: null,
                'estado'            => EstadoFactura::Emitida,
            ]);
            $factura->recalcularTotales();

            // Huella encadenada con la ÚLTIMA FACTURA EMITIDA (no con la de id más alto: un borrador
            // creado antes puede emitirse después). La última emitida es la que todavía no es
            // "anterior" de ninguna otra: el final de la cadena.
            // OJO: no es el formato oficial de VeriFactu; habrá que adaptarlo cuando sea obligatorio.
            $anterior = Factura::whereNotNull('hash')
                ->where('id', '!=', $factura->id)
                ->whereNotIn('hash', Factura::whereNotNull('hash_anterior')->select('hash_anterior'))
                ->value('hash');

            // El número completo se calcula con los datos en memoria (no depende de que ya estén guardados)
            $factura->setRelation('serie', $serie);

            $factura->hash_anterior = $anterior;
            $factura->hash = hash('sha256', implode('|', [
                $factura->numero_completo,
                $fecha->toDateString(),
                $factura->cliente_cif,
                number_format((float) $factura->total, 2, '.', ''),
                $anterior ?? '',
            ]));
            $factura->save();

            // Al emitir una rectificativa, la original queda RECTIFICADA
            if ($factura->tipo === TipoFactura::Rectificativa && $factura->factura_rectificada_id) {
                Factura::whereKey($factura->factura_rectificada_id)->update(['estado' => EstadoFactura::Rectificada]);
            }

            return $factura;
        });

        return $factura->fresh(['serie', 'lineas'])->append('numero_completo');
    }

    // RECTIFICATIVA en borrador con las líneas de la original en negativo.
    // Después se edita (si es una corrección parcial) y se emite.
    public function rectificar($id, array $datos): Factura
    {
        $original = Factura::with('lineas')->find($id);
        if (! $original) {
            throw new DomainException('Factura no encontrada', 404);
        }
        if (! in_array($original->estado, [EstadoFactura::Emitida, EstadoFactura::CobradaParcial, EstadoFactura::Cobrada], true)) {
            throw new DomainException('Solo se puede rectificar una factura emitida y no rectificada', 409);
        }

        // Por defecto, la serie R del año en curso
        $serieId = ($datos['serie_factura_id'] ?? null)
            ?? SerieFactura::where('codigo', 'R')->where('anio', today()->year)->value('id');
        if (! $serieId) {
            throw new DomainException('No existe la serie R de ' . today()->year . '. Créala primero.', 422);
        }

        $rectificativa = DB::transaction(function () use ($original, $datos, $serieId) {
            $rect = Factura::create([
                'serie_factura_id'       => $serieId,
                'tipo'                   => TipoFactura::Rectificativa,
                'factura_rectificada_id' => $original->id,
                'motivo_rectificacion'   => $datos['motivo_rectificacion'],
                'empresa_id'             => $original->empresa_id,
                'curso_id'               => $original->curso_id,
                'forma_pago'             => $original->forma_pago,
                'estado'                 => EstadoFactura::Borrador,
                'persona_id'             => $this->personaId(),
            ]);

            foreach ($original->lineas as $linea) {
                $rect->lineas()->create(array_merge(
                    $linea->only([
                        'concepto',
                        'tipo_coste',
                        'curso_id',
                        'articulo_id',
                        'precio_unitario',
                        'descuento_pct',
                        'tipo_iva',
                        'exento',
                        'motivo_exencion'
                    ]),
                    ['cantidad' => -1 * (float) $linea->cantidad]
                ));
            }
            $rect->recalcularTotales();

            return $rect;
        });

        return $rectificativa->load('lineas');
    }

    /* ------------------------------------------------------------------ */
    /*  Cobros                                                             */
    /* ------------------------------------------------------------------ */

    // Admite cobros parciales. Devuelve ['cobro' => Cobro, 'factura' => Factura]
    public function registrarCobro($id, array $datos): array
    {
        $factura = $this->buscar($id);
        if (! in_array($factura->estado, [EstadoFactura::Emitida, EstadoFactura::CobradaParcial], true)) {
            throw new DomainException('Solo se cobran facturas emitidas pendientes de cobro', 409);
        }
        if ($datos['importe'] > $factura->pendiente_cobro + 0.001) {
            throw new DomainException("El importe supera lo pendiente de cobro ({$factura->pendiente_cobro} €)", 422);
        }

        $cobro = DB::transaction(function () use ($factura, $datos) {
            $cobro = $factura->cobros()->create($datos);
            $this->actualizarEstadoCobro($factura);

            return $cobro;
        });

        return ['cobro' => $cobro, 'factura' => $factura->fresh()->append(['cobrado', 'pendiente_cobro'])];
    }

    // Cobro registrado por error. Devuelve la factura actualizada
    public function eliminarCobro($id, $cobroId): Factura
    {
        $cobro = Cobro::where('factura_id', $id)->find($cobroId);
        if (! $cobro) {
            throw new DomainException('Cobro no encontrado', 404);
        }

        $factura = $cobro->factura;
        if ($factura->estado === EstadoFactura::Rectificada) {
            throw new DomainException('La factura está rectificada', 409);
        }

        DB::transaction(function () use ($cobro, $factura) {
            $cobro->delete();
            $this->actualizarEstadoCobro($factura);
        });

        return $factura->fresh()->append(['cobrado', 'pendiente_cobro']);
    }

    /* ------------------------------------------------------------------ */
    /*  Alquiler de material                                               */
    /* ------------------------------------------------------------------ */

    // Cursos con alquiler de material pendiente de facturar, con lo que pagaría cada empresa
    public function alquileresPendientes(?int $coordinadorId = null): Collection
    {
        $cursoIds = PeticionesLogistica::whereNotNull('curso_id')
            ->whereNull('almacen_destino_id')
            ->whereHas('peticionProductos', fn($q) => $q->where('cantidad_servida', '>', 0))
            ->distinct()
            ->pluck('curso_id');

        return Curso::with('formacion')
            ->whereIn('id', $cursoIds)
            ->when($coordinadorId !== null, fn($q) => $q->whereHas('contactos', fn($c) => $c->where('persona_id', $coordinadorId)))
            ->orderBy('fecha_fin')
            ->get()
            ->map(function (Curso $curso) {
                $empresas = collect($this->alquiler->reparto($curso))->map(function ($r, $empresaId) use ($curso) {
                    $lineas = $this->alquiler->lineasFactura($curso, $empresaId);

                    return [
                        'empresa_id' => $empresaId,
                        'empresa'    => $r['empresa']->nombre,
                        'alumnos'    => $r['alumnos'],
                        'parte_pct'  => round($r['parte'] * 100, 2),
                        'peticiones' => array_values(array_unique(array_column($lineas, 'peticiones_logistica_id'))),
                        'base'       => round(collect($lineas)->sum(fn($l) => $l['cantidad'] * $l['precio_unitario']), 2),
                        'lineas'     => $lineas,
                    ];
                })->filter(fn($e) => ! empty($e['lineas']))->values();

                return [
                    'curso_id'      => $curso->id,
                    'codigo_accion' => $curso->codigo_accion,
                    'codigo_grupo'  => $curso->codigo_grupo,
                    'formacion'     => $curso->formacion?->nombre,
                    'fecha_inicio'  => $curso->fecha_inicio?->toDateString(),
                    'fecha_fin'     => $curso->fecha_fin?->toDateString(),
                    'base'          => round($empresas->sum('base'), 2),
                    'empresas'      => $empresas->all(),
                ];
            })
            ->filter(fn($c) => ! empty($c['empresas']))
            ->values();
    }

    // Facturas en BORRADOR del alquiler pendiente de un curso: una por empresa cliente,
    // o solo la de empresa_id si se indica ($datos validados con reglasAlquilerCargos())
    public function facturarAlquiler($cursoId, array $datos): Collection
    {
        $curso = $this->curso($cursoId);

        $reparto = $this->alquiler->reparto($curso);
        if (! empty($datos['empresa_id'])) {
            if (! isset($reparto[$datos['empresa_id']])) {
                throw new DomainException('Esa empresa no participa en el curso (o no tiene alumnos)', 422);
            }
            $reparto = [$datos['empresa_id'] => $reparto[$datos['empresa_id']]];
        }
        if (empty($reparto)) {
            throw new DomainException('El curso no tiene empresas cliente a las que facturar', 422);
        }

        $sinRol = collect($reparto)->filter(fn($r) => ! $r['empresa']->tieneRol(RolEmpresa::Cliente));
        if ($sinRol->isNotEmpty()) {
            throw new DomainException('Sin el rol CLIENTE: ' . $sinRol->pluck('empresa.nombre')->implode(', '), 422);
        }

        $cabecera = collect($datos)->except('empresa_id')->all();

        $facturas = DB::transaction(function () use ($curso, $reparto, $cabecera) {
            // Bloquea los pedidos del curso para que no se facturen dos veces a la vez
            PeticionesLogistica::where('curso_id', $curso->id)->lockForUpdate()->get();

            $creadas = collect();
            foreach (array_keys($reparto) as $empresaId) {
                $peticiones = $this->alquiler->peticionesPendientes($curso, $empresaId);
                if ($peticiones->isEmpty()) {
                    continue;
                }

                // Fija precio e importe antes de facturar (pedidos servidos antes de existir el alquiler)
                $peticiones->each(fn($p) => $this->alquiler->guardar($p));
                $lineas = $this->alquiler->lineasFactura($curso, $empresaId, $peticiones);
                if (empty($lineas)) {
                    continue;
                }

                $factura = Factura::create($cabecera + ['empresa_id' => $empresaId, 'curso_id' => $curso->id] + $this->cabeceraBorrador());
                $this->guardarLineas($factura, $lineas);
                $creadas->push($factura->load('lineas'));
            }

            return $creadas;
        });

        if ($facturas->isEmpty()) {
            throw new DomainException('Este curso no tiene alquiler de material pendiente de facturar', 422);
        }

        return $facturas;
    }

    /* ------------------------------------------------------------------ */
    /*  Cargos por incidencias (material dañado o perdido)                 */
    /*  Van en factura aparte del alquiler y como coste OTRO: no bonificables */
    /* ------------------------------------------------------------------ */

    // Cargos pendientes de facturar, agrupados por curso y empresa
    public function cargosPendientes(): Collection
    {
        return $this->consultaCargosPendientes()
            ->get()
            ->groupBy(fn($i) => $i->peticionLogistica->curso_id . '-' . $i->empresa_id)
            ->map(function ($grupo) {
                $curso = $grupo->first()->peticionLogistica->curso;

                return [
                    'curso_id'      => $curso?->id,
                    'codigo_accion' => $curso?->codigo_accion,
                    'codigo_grupo'  => $curso?->codigo_grupo,
                    'formacion'     => $curso?->formacion?->nombre,
                    'empresa_id'    => $grupo->first()->empresa_id,
                    'empresa'       => $grupo->first()->empresa?->nombre,
                    'base'          => round($grupo->sum(fn($i) => (float) $i->importe_cargo), 2),
                    'incidencias'   => $grupo->map(fn($i) => [
                        'id'           => $i->id,
                        'tipo'         => $i->tipo->value,
                        'articulo'     => $i->articulo?->nombre,
                        'numero_serie' => $i->unidad?->numero_serie,
                        'cantidad'     => $i->cantidad,
                        'importe'      => (float) $i->importe_cargo,
                        'descripcion'  => $i->descripcion,
                        'pedido'       => $i->peticiones_logistica_id,
                    ])->values(),
                ];
            })
            ->values();
    }

    // Facturas en BORRADOR de los cargos pendientes de un curso: una por empresa,
    // o solo la de empresa_id si se indica ($datos validados con reglasAlquilerCargos())
    public function facturarCargos($cursoId, array $datos): Collection
    {
        $curso    = $this->curso($cursoId);
        $cabecera = collect($datos)->except('empresa_id')->all();

        $facturas = DB::transaction(function () use ($curso, $datos, $cabecera) {
            $porEmpresa = $this->consultaCargosPendientes()
                ->whereHas('peticionLogistica', fn($q) => $q->where('curso_id', $curso->id))
                ->when(! empty($datos['empresa_id']), fn($q) => $q->where('empresa_id', $datos['empresa_id']))
                ->lockForUpdate()
                ->get()
                ->groupBy('empresa_id');

            $sinRol = $porEmpresa->map(fn($g) => $g->first()->empresa)->filter(fn($e) => ! $e->tieneRol(RolEmpresa::Cliente));
            if ($sinRol->isNotEmpty()) {
                throw new DomainException('Sin el rol CLIENTE: ' . $sinRol->pluck('nombre')->implode(', '), 422);
            }

            return $porEmpresa->map(function ($incidencias, $empresaId) use ($curso, $cabecera) {
                $factura = Factura::create($cabecera + ['empresa_id' => $empresaId, 'curso_id' => $curso->id] + $this->cabeceraBorrador());

                $this->guardarLineas($factura, $incidencias->map(fn($i) => [
                    'concepto'        => mb_substr(
                        'Cargo por material ' . mb_strtolower($i->tipo->texto()) . ': ' . $i->cantidad . ' x ' . mb_strtolower($i->articulo->nombre)
                            . ($i->unidad ? ' (nº serie ' . $i->unidad->numero_serie . ')' : '')
                            . ' · curso ' . $curso->codigo_accion . '/' . $curso->codigo_grupo . ' · pedido nº ' . $i->peticiones_logistica_id
                            . ($i->descripcion ? ' · ' . $i->descripcion : ''),
                        0,
                        200
                    ),
                    'tipo_coste'      => TipoCoste::Otro->value,
                    'curso_id'        => $curso->id,
                    'articulo_id'     => $i->articulo_id,
                    'incidencia_id'   => $i->id,
                    'cantidad'        => 1,
                    'precio_unitario' => (float) $i->importe_cargo,
                    'tipo_iva'        => (float) $i->articulo->tipo_iva,
                ])->all());

                return $factura->load('lineas');
            })->values();
        });

        if ($facturas->isEmpty()) {
            throw new DomainException('Este curso no tiene cargos por incidencias pendientes de facturar', 422);
        }

        return $facturas;
    }

    /* ------------------------------------------------------------------ */
    /*  Pendiente de facturar y series                                     */
    /* ------------------------------------------------------------------ */

    // Cursos y empresas (grupo_empresa) sin factura ordinaria emitida,
    // con el importe facturable (directos + indirectos + organización; sin salariales)
    public function pendientesFacturar(bool $soloFinalizados = false, ?int $coordinadorId = null): Collection
    {
        $hoy = today()->toDateString();

        return DB::table('grupo_empresa as ge')
            ->join('curso as c', 'c.id', '=', 'ge.curso_id')
            ->join('empresa as e', 'e.id', '=', 'ge.empresa_id')
            ->leftJoin('formacion as f', 'f.id', '=', 'c.formacion_id')
            ->leftJoin('presupuesto as p', 'p.id', '=', 'c.presupuesto_id')
            ->leftJoin('coste as co', fn($j) => $j->on('co.curso_id', '=', 'ge.curso_id')->on('co.empresa_id', '=', 'ge.empresa_id'))
            ->whereNotExists(fn($q) => $q->select(DB::raw(1))->from('factura as fa')
                ->whereColumn('fa.curso_id', 'ge.curso_id')
                ->whereColumn('fa.empresa_id', 'ge.empresa_id')
                ->where('fa.tipo', TipoFactura::Ordinaria->value)
                ->whereNotIn('fa.estado', [EstadoFactura::Borrador->value, EstadoFactura::Rectificada->value])
                ->whereNotExists(fn($q2) => $q2->select(DB::raw(1))->from('factura_linea as fl')
                    ->whereColumn('fl.factura_id', 'fa.id')
                    ->where(fn($w) => $w->whereNotNull('fl.peticiones_logistica_id')->orWhereNotNull('fl.incidencia_id'))))
            ->when($soloFinalizados, fn($q) => $q
                ->whereNull('c.cancelado_at')
                ->where(fn($w) => $w
                    ->whereNotNull('c.cerrado_at')
                    ->orWhere(fn($x) => $x
                        ->whereDate('c.fecha_inicio', '<=', $hoy)
                        ->whereNotNull('c.fecha_fin')
                        ->whereDate('c.fecha_fin', '<', $hoy))))
            ->select([
                'ge.curso_id',
                'c.codigo_accion',
                'c.codigo_grupo',
                'f.nombre as formacion',
                'c.fecha_fin',
                'ge.empresa_id',
                'e.nombre as empresa',
                'p.estado_presupuesto as presupuesto_estado',
                DB::raw('CONCAT("P-", p.id) as presupuesto_numero'),
                'co.directos',
                'co.indirectos',
                'co.organizacion',
                DB::raw('COALESCE(co.directos,0) + COALESCE(co.indirectos,0) + COALESCE(co.organizacion,0) AS importe_facturable'),
                'co.salariales as salariales_no_facturables',
            ])
            ->when($coordinadorId !== null, fn($q) => $q->whereExists(fn($x) => $x->select(DB::raw(1))
                ->from('curso_contacto as cc')
                ->whereColumn('cc.curso_id', 'ge.curso_id')
                ->where('cc.persona_id', $coordinadorId)))
            ->orderBy('c.fecha_fin')
            ->get();
    }

    public function listarSeries(): Collection
    {
        return SerieFactura::orderByDesc('anio')->orderBy('codigo')->get();
    }

    // Serie nueva (p. ej. F y R de cada año nuevo), con la numeración a cero
    public function crearSerie(array $datos): SerieFactura
    {
        return SerieFactura::create($datos + ['ultimo_numero' => 0]);
    }

    /* ------------------------------------------------------------------ */
    /*  Reglas de validación (las usan la API y las pantallas)             */
    /* ------------------------------------------------------------------ */

    public static function reglasFactura(): array
    {
        return [
            'serie_factura_id'         => 'required|integer|exists:serie_factura,id',
            'empresa_id'               => 'required|integer|exists:empresa,id',
            'curso_id'                 => 'nullable|integer|exists:curso,id',
            'forma_pago'               => ['sometimes', Rule::enum(FormaPago::class)],
            'observaciones'            => 'nullable|string|max:300',
            'lineas'                   => 'required|array|min:1',
            'lineas.*.concepto'        => 'required|string|max:200',
            'lineas.*.tipo_coste'      => ['nullable', Rule::enum(TipoCoste::class)],
            'lineas.*.curso_id'        => 'nullable|integer|exists:curso,id',
            'lineas.*.articulo_id'     => 'nullable|integer|exists:articulo,id',
            'lineas.*.cantidad'        => 'nullable|numeric|min:0.01',
            'lineas.*.precio_unitario' => 'required|numeric|min:0',
            'lineas.*.descuento_pct'   => 'nullable|numeric|min:0|max:100',
            'lineas.*.tipo_iva'        => 'nullable|numeric|min:0|max:100',
            'lineas.*.exento'          => ['nullable', Rule::enum(LOPD::class)],
            'lineas.*.motivo_exencion' => 'nullable|string|max:150|required_if:lineas.*.exento,SI',
        ];
    }

    // Facturar alquiler o cargos de un curso
    public static function reglasAlquilerCargos(): array
    {
        return [
            'serie_factura_id' => 'required|integer|exists:serie_factura,id',
            'empresa_id'       => 'nullable|integer|exists:empresa,id',
            'forma_pago'       => ['sometimes', Rule::enum(FormaPago::class)],
            'observaciones'    => 'nullable|string|max:300',
        ];
    }

    public static function reglasRectificar(): array
    {
        return [
            'motivo_rectificacion' => 'required|string|max:200',
            'serie_factura_id'     => 'nullable|integer|exists:serie_factura,id',
        ];
    }

    public static function reglasCobro(): array
    {
        return [
            'fecha'      => 'required|date',
            'importe'    => 'required|numeric|min:0.01',
            'forma_pago' => ['required', Rule::enum(FormaPago::class)],
            'referencia' => 'nullable|string|max:60',
        ];
    }

    // El código no se repite dentro del mismo año
    public static function reglasSerie($anio): array
    {
        return [
            'codigo'      => ['required', 'string', 'max:10', Rule::unique('serie_factura', 'codigo')->where(fn($q) => $q->where('anio', $anio))],
            'descripcion' => 'required|string|max:60',
            'anio'        => 'required|integer|min:2000|max:2100',
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    private function buscar($id): Factura
    {
        return Factura::find($id) ?? throw new DomainException('Factura no encontrada', 404);
    }

    // Factura que se puede modificar (solo borradores)
    private function borrador($id): Factura
    {
        $factura = $this->buscar($id);
        if ($factura->estado !== EstadoFactura::Borrador) {
            throw new DomainException('Solo se puede modificar una factura en borrador. Para corregir una emitida, haz una rectificativa.', 409);
        }

        return $factura;
    }

    private function curso($cursoId): Curso
    {
        return Curso::find($cursoId) ?? throw new DomainException('Curso no encontrado', 404);
    }

    // Campos comunes de toda factura ordinaria nueva
    private function cabeceraBorrador(): array
    {
        return [
            'tipo'       => TipoFactura::Ordinaria,
            'estado'     => EstadoFactura::Borrador,
            'persona_id' => $this->personaId(),
        ];
    }

    private function personaId(): ?int
    {
        return Auth::user()?->persona_id;
    }

    // Incidencias con cargo y empresa que ninguna línea de factura cobra todavía
    private function consultaCargosPendientes()
    {
        return Incidencia::with(['peticionLogistica.curso.formacion', 'empresa', 'articulo', 'unidad'])
            ->where('importe_cargo', '>', 0)
            ->whereNotNull('empresa_id')
            ->whereDoesntHave('lineasFactura')
            ->orderBy('fecha');
    }

    // Crea las líneas (base y cuota las calcula el modelo) y recalcula los totales
    private function guardarLineas(Factura $factura, array $lineas): void
    {
        foreach ($lineas as $linea) {
            $factura->lineas()->create(array_filter($linea, fn($v) => $v !== null));
        }
        $factura->recalcularTotales();
    }

    private function actualizarEstadoCobro(Factura $factura): void
    {
        $cobrado = (float) $factura->cobros()->sum('importe');

        $factura->estado = match (true) {
            $cobrado <= 0                               => EstadoFactura::Emitida,
            $cobrado + 0.001 >= (float) $factura->total => EstadoFactura::Cobrada,
            default                                     => EstadoFactura::CobradaParcial,
        };
        $factura->save();
    }
}
