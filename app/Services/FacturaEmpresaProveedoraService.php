<?php

namespace App\Services;

use App\Models\Almacen;
use App\Models\Articulo;
use App\Models\Curso;
use App\Models\Empresa;
use App\Models\Enums\EstadoFacturaProveedora;
use App\Models\Enums\FormaPago;
use App\Models\Enums\LOPD;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoCoste;
use App\Models\Enums\TipoMovimiento;
use App\Models\FacturaEmpresaProveedora;
use App\Models\Rol;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Facturas RECIBIDAS de empresas proveedoras / formadoras o de docentes autónomos (compras).
 * Ciclo: PENDIENTE → PAGADA, o ANULADA si se registró por error.
 * Un LOGISTA solo ve y gestiona las facturas que ha registrado él (persona_id).
 *
 * Las reglas de negocio lanzan DomainException con el mensaje y, como código, el status HTTP
 * (404 no encontrada, 409 estado no válido, 422 datos no válidos).
 */
class FacturaEmpresaProveedoraService
{
    public function __construct(private AlmacenService $almacenService) {}

    /* ------------------------------------------------------------------ */
    /*  Vistas web                                                         */
    /* ------------------------------------------------------------------ */

    // Datos de la vista compras.indice ($filtro: pendientes|pagadas|anuladas|todas)
    // $filtros (opcional) sale de filtrosDe(). El resumen de arriba no depende de los filtros.
    public function datosindice(string $filtro, array $filtros = []): array
    {
        $f = $filtros + ['fDesde' => '', 'fHasta' => '', 'numeroFactura' => '', 'proveedorTexto' => '', 'conceptoTexto' => '', 'vencimiento' => ''];

        $todas    = $this->consulta()->with(['empresa', 'docente', 'lineas'])->orderByDesc('fecha')->orderByDesc('id')->get();
        $sinPagar = $todas->where('estado', EstadoFacturaProveedora::Pendiente);

        // El resumen de arriba es la situación general: se calcula antes de aplicar los filtros
        $resumen = [
            'sinPagar'     => $sinPagar->count(),
            'vencenSemana' => $sinPagar->filter(fn ($x) => $x->fecha_vencimiento && $x->fecha_vencimiento->lte(today()->addDays(7)))->count(),
            'pendiente'    => (float) $sinPagar->sum('total'),
            'esteMes'      => $todas->filter(fn ($x) => $x->fecha->isSameMonth(today()))->count(),
        ];

        // Nombre del proveedor tal y como se muestra en la tabla
        $proveedorDe       = fn ($x) => $x->empresa?->nombre ?? ($x->docente ? trim($x->docente->nombre . ' ' . $x->docente->primer_apellido) : $x->proveedor_nombre);
        $proveedoresFiltro = $todas->map($proveedorDe)->filter()->unique()->sort()->values();

        // Se filtra sobre la lista ya cargada (no está paginada)
        $contiene = fn ($texto, $buscado) => $buscado === '' || mb_stripos((string) $texto, $buscado) !== false;
        $todas = $todas->filter(function ($x) use ($contiene, $proveedorDe, $f) {
            $dia = $x->fecha?->toDateString();
            if ($f['fDesde'] !== '' && $dia < $f['fDesde']) return false;
            if ($f['fHasta'] !== '' && $dia > $f['fHasta']) return false;
            if (! $contiene($x->numero_factura, $f['numeroFactura'])) return false;
            if (! $contiene($proveedorDe($x), $f['proveedorTexto'])) return false;
            if ($f['conceptoTexto'] !== '' && ! $x->lineas->contains(fn ($l) => $contiene($l->concepto, $f['conceptoTexto']))) return false;

            // Vencimiento: solo tiene sentido en las que están sin pagar
            $sinPagar = $x->estado === EstadoFacturaProveedora::Pendiente && $x->fecha_vencimiento;
            if ($f['vencimiento'] === 'vencidas' && ! ($sinPagar && $x->fecha_vencimiento->lt(today()))) return false;
            if ($f['vencimiento'] === 'semana' && ! ($sinPagar && $x->fecha_vencimiento->lte(today()->addDays(7)))) return false;

            return true;
        })->values();

        $sinPagar = $todas->where('estado', EstadoFacturaProveedora::Pendiente);
        $pagadas  = $todas->where('estado', EstadoFacturaProveedora::Pagada);
        $anuladas = $todas->where('estado', EstadoFacturaProveedora::Anulada);

        $compras = match ($filtro) {
            'pendientes' => $sinPagar,
            'pagadas'    => $pagadas,
            'anuladas'   => $anuladas,
            default      => $todas,
        };

        $pestanas = [
            'todas'      => ['Todas', $todas->count()],
            'pendientes' => ['Sin pagar', $sinPagar->count()],
            'pagadas'    => ['Pagadas', $pagadas->count()],
            'anuladas'   => ['Anuladas', $anuladas->count()],
        ];

        return array_merge(compact('compras', 'filtro', 'resumen', 'pestanas', 'proveedoresFiltro'), $f);
    }

    // Filtros de la barra del listado, ya limpios (las fechas solo se aceptan en formato AAAA-MM-DD)
    public function filtrosDe(Request $request): array
    {
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';

        return [
            'fDesde'         => $fecha($request->query('fecha_desde')),
            'fHasta'         => $fecha($request->query('fecha_hasta')),
            'numeroFactura'  => trim((string) $request->query('numero_factura', '')),
            'proveedorTexto' => trim((string) $request->query('proveedor', '')),
            'conceptoTexto'  => trim((string) $request->query('concepto', '')),
            'vencimiento'    => in_array($request->query('vencimiento'), ['vencidas', 'semana'], true) ? $request->query('vencimiento') : '',
        ];
    }

    // Datos de la vista compras.formulario
    public function datosFormulario(?int $almacenId): array
    {
        $proveedores = Empresa::where('activo', true)
            ->where(fn ($q) => $q->conRol(RolEmpresa::Proveedor)->orWhere(fn ($q) => $q->conRol(RolEmpresa::Formadora)))
            ->orderBy('nombre')->get();
        $almacenes = Almacen::where('activo', true)->orderBy('nombre')->get();
        $articulos = Articulo::where('activo', true)->orderBy('nombre')->get();
        $cursos    = Curso::with('formacion')->whereDate('fecha_fin', '>=', today()->subMonths(3))->orderBy('fecha_inicio')->get();
        $almacenId = (int) $almacenId;

        return compact('proveedores', 'almacenes', 'almacenId', 'articulos', 'cursos');
    }

    // Compra con todo lo de la vista compras.visualizar (null si no existe o no es del LOGISTA)
    public function compraParaVer($id): ?FacturaEmpresaProveedora
    {
        return $this->consulta()->with([
            'empresa', 'docente', 'curso.formacion', 'persona', 'lineas.articulo', 'lineas.curso.formacion',
            'movimientos.almacenDestino', 'movimientos.persona', 'movimientos.lineas.articulo', 'movimientos.lineas.unidad',
        ])->find($id);
    }

    // Líneas del formulario web: quita filas vacías, pone el nombre del artículo como concepto
    // si falta y convierte "PORT-1, PORT-2" en lista
    public function lineasDeFormulario(array $lineas): array
    {
        $resultado = [];
        foreach ($lineas as $l) {
            if (empty($l['concepto']) && empty($l['articulo_id'])) {
                continue;
            }
            if (empty($l['concepto']) && ! empty($l['articulo_id'])) {
                $l['concepto'] = Articulo::whereKey($l['articulo_id'])->value('nombre');
            }
            if (isset($l['numeros_serie']) && is_string($l['numeros_serie'])) {
                $ns = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $l['numeros_serie']))));
                $l['numeros_serie'] = $ns ?: null;
            }
            $resultado[] = array_filter($l, fn ($v) => $v !== '' && $v !== null);
        }

        return $resultado;
    }

    /* ------------------------------------------------------------------ */
    /*  Consulta                                                           */
    /* ------------------------------------------------------------------ */

    // Filtros: estado, empresa_id, docente_id, curso_id, vencidas (bool)
    public function listar(array $filtros): Collection
    {
        return $this->consulta()->with(['empresa', 'docente', 'curso.formacion'])
            ->when(filled($filtros['estado'] ?? null), fn ($q) => $q->where('estado', $filtros['estado']))
            ->when(filled($filtros['empresa_id'] ?? null), fn ($q) => $q->where('empresa_id', $filtros['empresa_id']))
            ->when(filled($filtros['docente_id'] ?? null), fn ($q) => $q->where('docente_id', $filtros['docente_id']))
            ->when(filled($filtros['curso_id'] ?? null), fn ($q) => $q->where('curso_id', $filtros['curso_id']))
            ->when(! empty($filtros['vencidas']), fn ($q) => $q
                ->where('estado', EstadoFacturaProveedora::Pendiente->value)
                ->whereDate('fecha_vencimiento', '<', today()))
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get()
            ->each(fn ($f) => $f->append('nombre_emisor'));
    }

    // Factura con sus líneas y las entradas de almacén que generó
    public function obtener($id): FacturaEmpresaProveedora
    {
        $factura = $this->consulta()->with(['empresa', 'docente', 'curso.formacion', 'lineas.articulo', 'movimientos'])->find($id);
        if (! $factura) {
            throw new DomainException('Factura no encontrada', 404);
        }

        return $factura->append('nombre_emisor');
    }

    /* ------------------------------------------------------------------ */
    /*  Alta, modificación y baja                                          */
    /* ------------------------------------------------------------------ */

    // Registra la factura con sus líneas ($datos validados con reglasAlta()).
    // Con generar_entrada y almacen_id, las líneas con artículo crean una ENTRADA_COMPRA.
    public function crear(array $datos): FacturaEmpresaProveedora
    {
        $datos['retencion_irpf'] ??= 0; // el campo vacío del formulario llega como null
        $this->comprobarEmisor($datos);

        $factura = DB::transaction(function () use ($datos) {
            $lineas         = $datos['lineas'];
            $generarEntrada = filter_var($datos['generar_entrada'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $almacenId      = $datos['almacen_id'] ?? null;
            unset($datos['lineas'], $datos['generar_entrada'], $datos['almacen_id']);

            $factura = FacturaEmpresaProveedora::create($datos + [
                'fecha_registro' => today(),
                'estado'         => EstadoFacturaProveedora::Pendiente,
                'persona_id'     => Auth::user()->persona_id,
            ]);
            $this->guardarLineas($factura, $lineas);

            if ($generarEntrada) {
                $this->generarEntrada($factura, $lineas, (int) $almacenId);
            }

            return $factura;
        });

        return $factura->load('lineas', 'movimientos');
    }

    // Comprueba que la factura se puede modificar y devuelve las reglas de validación
    public function reglasActualizacion($id): array
    {
        $this->modificable($id);

        return self::reglas();
    }

    // Actualiza una factura PENDIENTE sin entrada de almacén (sustituye sus líneas)
    public function actualizar($id, array $datos): FacturaEmpresaProveedora
    {
        $factura = $this->modificable($id);

        if (array_key_exists('retencion_irpf', $datos)) {
            $datos['retencion_irpf'] ??= 0;
        }
        $this->comprobarEmisor($datos, $factura->id);

        DB::transaction(function () use ($factura, $datos) {
            $lineas = $datos['lineas'];
            unset($datos['lineas']);

            $factura->update($datos);
            $factura->lineas()->delete();
            $this->guardarLineas($factura, $lineas);
        });

        return $factura->fresh('lineas');
    }

    // $datos: fecha_pago y forma_pago (opcional)
    public function marcarPagada($id, array $datos): FacturaEmpresaProveedora
    {
        $factura = $this->buscar($id);
        if ($factura->estado !== EstadoFacturaProveedora::Pendiente) {
            throw new DomainException('La factura no está pendiente de pago', 409);
        }

        $factura->update($datos + ['estado' => EstadoFacturaProveedora::Pagada]);

        return $factura;
    }

    // Anula una factura registrada por error (se conserva, no se borra).
    // Devuelve ['factura' => ..., 'aviso' => texto o null si generó entrada de almacén]
    public function anular($id, string $motivo): array
    {
        $factura = $this->buscar($id);
        if ($factura->estado === EstadoFacturaProveedora::Anulada) {
            throw new DomainException('La factura ya está anulada', 409);
        }

        $factura->update(['estado' => EstadoFacturaProveedora::Anulada, 'observaciones' => $motivo]);

        $aviso = $factura->movimientos()->exists()
            ? 'La factura generó una entrada de almacén: si el material no llegó, regístralo con un ajuste.'
            : null;

        return ['factura' => $factura, 'aviso' => $aviso];
    }

    // Solo PENDIENTE y sin entrada de almacén. Si ya está pagada, se anula.
    public function eliminar($id): void
    {
        $factura = $this->buscar($id);
        if ($factura->estado !== EstadoFacturaProveedora::Pendiente || $factura->movimientos()->exists()) {
            throw new DomainException('No se puede eliminar: está pagada o generó entrada de almacén. Anúlala.', 409);
        }

        DB::transaction(function () use ($factura) {
            $factura->lineas()->delete();
            $factura->delete();
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Reglas de validación                                               */
    /* ------------------------------------------------------------------ */

    public static function reglas(): array
    {
        return [
            'empresa_id'               => 'nullable|required_without:docente_id|integer|exists:empresa,id',
            'docente_id'               => 'nullable|required_without:empresa_id|integer|exists:persona,id',
            'curso_id'                 => 'nullable|integer|exists:curso,id',
            'numero_factura'           => 'required|string|max:30',
            'fecha'                    => 'required|date',
            'fecha_vencimiento'        => 'nullable|date|after_or_equal:fecha',
            'proveedor_cif'            => 'nullable|string|max:15',
            'proveedor_nombre'         => 'nullable|string|max:100',
            'retencion_irpf'           => 'nullable|numeric|min:0',
            'forma_pago'               => ['sometimes', Rule::enum(FormaPago::class)],
            'documento'                => 'nullable|string|max:255',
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
        ];
    }

    // Alta: además, la entrada en almacén y los números de serie
    public static function reglasAlta(): array
    {
        return self::reglas() + [
            'generar_entrada'          => 'sometimes|boolean',
            'almacen_id'               => 'required_if:generar_entrada,true,1|nullable|integer|exists:almacen,id',
            'lineas.*.numeros_serie'   => 'nullable|array',
            'lineas.*.numeros_serie.*' => 'string|max:60',
        ];
    }

    public static function reglasPago(): array
    {
        return [
            'fecha_pago' => 'required|date',
            'forma_pago' => ['sometimes', Rule::enum(FormaPago::class)],
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Todas las facturas, o solo las propias si quien entra es LOGISTA
    // (y no es además ADMINISTRADOR; el comercial no entra en compras)
    private function consulta()
    {
        $personaId = Auth::user()->persona_id;
        $roles     = Rol::dePersona($personaId);

        $soloPropias = $roles->contains('LOGISTA') && ! $roles->contains('ADMINISTRADOR');

        return FacturaEmpresaProveedora::query()
            ->when($soloPropias, fn ($q) => $q->where('persona_id', $personaId));
    }

    private function buscar($id): FacturaEmpresaProveedora
    {
        return $this->consulta()->find($id) ?? throw new DomainException('Factura no encontrada', 404);
    }

    // Factura que se puede modificar: PENDIENTE y sin entrada de almacén
    private function modificable($id): FacturaEmpresaProveedora
    {
        $factura = $this->buscar($id);
        if ($factura->estado !== EstadoFacturaProveedora::Pendiente) {
            throw new DomainException('Solo se puede modificar una factura pendiente', 409);
        }
        if ($factura->movimientos()->exists()) {
            throw new DomainException('La factura ya generó una entrada de almacén: corrige el stock con un ajuste', 409);
        }

        return $factura;
    }

    // Emisor: empresa con rol PROVEEDOR o FORMADORA, o un docente; nunca los dos.
    // Además, no puede estar ya registrada la misma factura del mismo emisor.
    private function comprobarEmisor(array $datos, ?int $ignorarId = null): void
    {
        $empresaId = $datos['empresa_id'] ?? null;
        $docenteId = $datos['docente_id'] ?? null;

        if ($empresaId && $docenteId) {
            throw new DomainException('Indica la empresa o el docente, no los dos', 422);
        }

        if ($empresaId) {
            $empresa = Empresa::find($empresaId);
            if (! $empresa->tieneRol(RolEmpresa::Proveedor) && ! $empresa->tieneRol(RolEmpresa::Formadora)) {
                throw new DomainException('La empresa no tiene el rol PROVEEDOR ni FORMADORA', 422);
            }
        }

        $duplicada = FacturaEmpresaProveedora::where('numero_factura', $datos['numero_factura'])
            ->where($empresaId ? 'empresa_id' : 'docente_id', $empresaId ?: $docenteId)
            ->when($ignorarId, fn ($q) => $q->where('id', '!=', $ignorarId))
            ->exists();

        if ($duplicada) {
            throw new DomainException('Esa factura de ese proveedor ya está registrada', 422);
        }
    }

    private function guardarLineas(FacturaEmpresaProveedora $factura, array $lineas): void
    {
        foreach ($lineas as $linea) {
            unset($linea['numeros_serie']);
            $factura->lineas()->create(array_filter($linea, fn ($v) => $v !== null));
        }
        $factura->recalcularTotales();
    }

    // ENTRADA_COMPRA con las líneas que llevan artículo
    private function generarEntrada(FacturaEmpresaProveedora $factura, array $lineas, int $almacenId): void
    {
        $lineasMovimiento = [];

        foreach ($lineas as $linea) {
            if (empty($linea['articulo_id'])) {
                continue;
            }
            $cantidad = (int) round((float) ($linea['cantidad'] ?? 1));
            $coste    = (float) $linea['precio_unitario'] * (1 - (float) ($linea['descuento_pct'] ?? 0) / 100);

            if (! empty($linea['numeros_serie'])) {
                if (count($linea['numeros_serie']) !== $cantidad) {
                    // Error de los datos del formulario: se enseña junto al resto de errores de validación
                    throw ValidationException::withMessages([
                        'lineas' => "En «{$linea['concepto']}» hay $cantidad unidades pero " . count($linea['numeros_serie']) . ' números de serie.',
                    ]);
                }
                // Una línea de movimiento por unidad
                foreach ($linea['numeros_serie'] as $ns) {
                    $lineasMovimiento[] = ['articulo_id' => $linea['articulo_id'], 'cantidad' => 1, 'numero_serie' => $ns, 'coste_unitario' => $coste];
                }
            } else {
                $lineasMovimiento[] = ['articulo_id' => $linea['articulo_id'], 'cantidad' => $cantidad, 'coste_unitario' => $coste];
            }
        }

        if (empty($lineasMovimiento)) {
            return;
        }

        $this->almacenService->registrarMovimiento([
            'tipo'                          => TipoMovimiento::EntradaCompra,
            'almacen_destino_id'            => $almacenId,
            'proveedor_id'                  => $factura->empresa_id,
            'factura_empresa_proveedora_id' => $factura->id,
            'persona_id'                    => $factura->persona_id,
            'referencia'                    => $factura->numero_factura,
        ], $lineasMovimiento);
    }
}