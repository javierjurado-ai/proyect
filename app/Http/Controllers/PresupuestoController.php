<?php

namespace App\Http\Controllers;

use App\Models\CreditoFormativo;
use App\Models\Empresa;
<<<<<<< HEAD
use App\Models\EmpresaContacto;
use App\Models\CreditoFormativo;
=======
>>>>>>> 5c2a40dd0f4f117b51fa65c99145629d2bc1a93e
use App\Models\Enums\EstadoPresupuesto;
use App\Models\Enums\Modalidad;
use App\Models\Enums\NivelFormacion;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoRol;
use App\Models\Formacion;
use App\Models\Persona;
use App\Models\Presupuesto;
use App\Models\PresupuestoPersona;
use App\Models\Rol;
use App\Services\ComercialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Presupuestos de formación bonificada para un cliente.
 *
 * Lo crean el comercial o el coordinador; el comercial (o el administrador) lo envía, lo acepta,
 * lo rechaza o lo cancela. Al crear el curso desde un presupuesto aceptado, su empresa entra
 * en el curso con el precio pactado (ComercialService::vincularPresupuesto).
 */
class PresupuestoController extends Controller
{
    use DatosUsuario;

    public function __construct(private ComercialService $comercial) {}

    /* =========================================================
     *  FORMULARIO (web)
     * ========================================================= */

    // ?estado=abiertos|ENVIADO|ACEPTADO|...|caducados|todos, ?mios=1, ?buscar=
    public function index(Request $request)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $personaId = Auth::user()->persona_id;
        $esCoordinador = $rol === TipoRol::Coordinador->value;
        $esComercial = $rol === TipoRol::Comercial->value;

        $filtro = (string) $request->query('estado', 'abiertos');
        $abiertos = [EstadoPresupuesto::Pendiente->value, EstadoPresupuesto::Enviado->value];

        $base = fn () => Presupuesto::query()
            // El coordinador solo ve los presupuestos en los que está asignado
<<<<<<< HEAD
            ->when($esCoordinador, fn ($q) => $q->whereIn('id', PresupuestoPersona::where('persona_id', $personaId)->select('presupuesto_id')))
            ->when($request->boolean('mios'), fn ($q) => $q->whereIn('id', PresupuestoPersona::where('persona_id', $personaId)->select('presupuesto_id')))
            ->when($request->filled('buscar'), fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('empresa', fn ($e) => $e->where('nombre', 'like', '%' . $request->buscar . '%'))
                ->orWhereHas('formacion', fn ($f) => $f->where('nombre', 'like', '%' . $request->buscar . '%'))));

        $presupuestos = $base()
            ->with(['formacion:id,nombre', 'empresa:id,nombre', 'personas:id,nombre,primer_apellido', 'cursos:id,presupuesto_id,codigo_accion,codigo_grupo'])
            ->when($filtro === 'abiertos', fn ($q) => $q->whereIn('estado_presupuesto', $abiertos))
            ->when($filtro === 'caducados', fn ($q) => $q->whereIn('estado_presupuesto', $abiertos)->whereDate('validez_hasta', '<', today()))
            ->when(EstadoPresupuesto::tryFrom($filtro), fn ($q, $e) => $q->where('estado_presupuesto', $e->value))
            ->orderByRaw('CASE WHEN estado_presupuesto IN (?, ?) THEN 0 ELSE 1 END', $abiertos)
            ->orderByDesc('id')
            ->paginate(20)
=======
            ->when($esCoordinador, fn ($q) => $q->whereIn(
                'id',
                PresupuestoPersona::where('persona_id', $personaId)->select('presupuesto_id')
            ))
            // Filtro por estado desde la URL (?estado=PENDIENTE); si no es válido, se ignora
            ->when(
                EstadoPresupuesto::tryFrom((string) $estadoFiltro),
                fn ($q, $estado) => $q->where('estado_presupuesto', $estado)
            )
            ->orderByDesc('fecha_bonificado')
            ->paginate(15)
>>>>>>> 5c2a40dd0f4f117b51fa65c99145629d2bc1a93e
            ->withQueryString();

        $contar = fn ($q) => $q->count();
        $pestanas = [
            'abiertos'  => ['Abiertos', $contar($base()->whereIn('estado_presupuesto', $abiertos))],
            'caducados' => ['Caducados', $contar($base()->whereIn('estado_presupuesto', $abiertos)->whereDate('validez_hasta', '<', today()))],
            'ACEPTADO'  => ['Aceptados', $contar($base()->where('estado_presupuesto', 'ACEPTADO'))],
            'RECHAZADO' => ['Rechazados', $contar($base()->where('estado_presupuesto', 'RECHAZADO'))],
            'todos'     => ['Todos', $contar($base())],
        ];
        $importeAbierto = (float) $base()->whereIn('estado_presupuesto', $abiertos)->sum('importe_bonificado');
        $puedeGestionar = $this->puedeGestionar($rol);

        return view('presupuesto.index', compact('presupuestos', 'rol', 'nombre', 'esComercial', 'esCoordinador', 'filtro', 'pestanas', 'importeAbierto', 'puedeGestionar'));
    }

<<<<<<< HEAD
    // ?empresa_id= deja la empresa elegida
    public function create(Request $request)
    {
        return view('presupuesto.formulario', $this->datosFormulario(null, $request->integer('empresa_id') ?: null));
=======
    // Muestra el formulario de alta (?empresa_id=N preselecciona la empresa)
    public function create(Request $request)
    {
        return view(
            'presupuesto.formulario',
            $this->datosFormulario(null, $request->integer('empresa_id') ?: null)
        );
>>>>>>> 5c2a40dd0f4f117b51fa65c99145629d2bc1a93e
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $coordinador = $datos['coordinador_id'] ?? null;
        unset($datos['coordinador_id']);
        $datos['estado_presupuesto'] = EstadoPresupuesto::Pendiente;
        $datos['validez_hasta'] ??= today()->addDays((int) config('fundae.validez_dias'))->toDateString();

        $presupuesto = DB::transaction(function () use ($datos, $coordinador) {
            $presupuesto = Presupuesto::create($datos);
            $this->asignar($presupuesto, $coordinador);

            return $presupuesto;
        });

        return redirect()->route('presupuesto.ver', $presupuesto->id)
            ->with('ok', 'Presupuesto ' . $presupuesto->numero . ' guardado. Revísalo y márcalo como enviado cuando se lo mandes al cliente.');
    }

    public function edit($id)
    {
        $presupuesto = Presupuesto::findOrFail($id);
        if (! $presupuesto->estado_presupuesto?->editable()) {
            return redirect()->route('presupuesto.ver', $id)->with('error', 'Un presupuesto ' . mb_strtolower($presupuesto->estado_presupuesto->texto()) . ' ya no se puede modificar.');
        }

        return view('presupuesto.formulario', $this->datosFormulario($presupuesto));
    }

    public function update(Request $request, $id)
    {
        $presupuesto = Presupuesto::findOrFail($id);
        if (! $presupuesto->estado_presupuesto?->editable()) {
            return redirect()->route('presupuesto.ver', $id)->with('error', 'Este presupuesto ya no se puede modificar.');
        }

        $datos = $this->validar($request, false);
        $coordinador = $datos['coordinador_id'] ?? null;
        unset($datos['coordinador_id']);

        DB::transaction(function () use ($presupuesto, $datos, $coordinador) {
            $presupuesto->update($datos);
            $this->asignar($presupuesto, $coordinador);
        });

        return redirect()->route('presupuesto.ver', $presupuesto->id)->with('ok', 'Presupuesto actualizado.');
    }

    public function ver($id)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $presupuesto = Presupuesto::with(['empresa', 'contacto', 'formacion', 'personas', 'cursos.formacion'])->findOrFail($id);
        $this->comprobarVisible($presupuesto, $rol);

        $calculo = $this->comercial->calcular($presupuesto);
        $puedeGestionar = $this->puedeGestionar($rol);

        return view('presupuesto.ver', compact('rol', 'nombre', 'presupuesto', 'calculo', 'puedeGestionar'));
    }

    public function imprimir($id)
    {
        $presupuesto = Presupuesto::with(['empresa', 'contacto', 'formacion', 'personas'])->findOrFail($id);
        $this->comprobarVisible($presupuesto, Rol::principal(Auth::user()->persona_id));

        return view('presupuesto.imprimir', [
            'presupuesto' => $presupuesto,
            'calculo'     => $this->comercial->calcular($presupuesto),
            'emisor'      => Empresa::propia(),
        ]);
    }

    // Elimina el presupuesto desde la tabla web
    public function destroy($id)
    {
        $presupuesto = Presupuesto::findOrFail($id);

        try {
            $presupuesto->delete();
            return redirect()
                ->route('presupuesto.index')
                ->with('ok', 'Presupuesto eliminado correctamente.');
        } catch (\Illuminate\Database\QueryException $e) {
            return redirect()
                ->route('presupuesto.index')
                ->with('error', 'No se puede eliminar: el presupuesto tiene relaciones asociadas.');
        }
    }

    /* =========================================================
     *  ESTADOS (comercial)
     * ========================================================= */

    public function enviar(Presupuesto $presupuesto)
    {
        $this->soloComercial();
        if (! $presupuesto->estado_presupuesto?->puedeEnviarse()) {
            return back()->with('error', 'Solo se marca como enviado un presupuesto sin enviar.');
        }
        if (! $presupuesto->empresa_id) {
            return back()->with('error', 'Indica antes a qué empresa va el presupuesto.');
        }

        $presupuesto->update([
            'estado_presupuesto' => EstadoPresupuesto::Enviado,
            'fecha_envio'        => today(),
            'validez_hasta'      => $presupuesto->validez_hasta ?? today()->addDays((int) config('fundae.validez_dias')),
        ]);

        return back()->with('ok', 'Presupuesto marcado como enviado.');
    }

    public function aceptar(Presupuesto $presupuesto)
    {
        $this->soloComercial();

        if (! $presupuesto->estado_presupuesto?->puedeAceptarse()) {
            return back()->with('error', 'Solo se pueden aceptar presupuestos sin enviar o enviados.');
        }

        DB::transaction(function () use ($presupuesto) {
            $presupuesto->update(['estado_presupuesto' => EstadoPresupuesto::Aceptado, 'fecha_respuesta' => today()]);
            // Un posible cliente que acepta pasa a cliente
            if ($presupuesto->empresa && $presupuesto->empresa->estado_comercial?->value === 'POTENCIAL') {
                $presupuesto->empresa->update(['estado_comercial' => 'CLIENTE']);
            }
        });

        return back()->with('ok', 'Presupuesto aceptado. El coordinador asignado ya puede crear el curso desde él.');
    }

    public function rechazar(Request $request, Presupuesto $presupuesto)
    {
        $this->soloComercial();
        $datos = $request->validate(['motivo_rechazo' => 'nullable|string|max:200']);

        if (! $presupuesto->estado_presupuesto?->puedeRechazarse()) {
            return back()->with('error', 'Solo se pueden rechazar presupuestos abiertos.');
        }

        $presupuesto->update([
            'estado_presupuesto' => EstadoPresupuesto::Rechazado,
            'fecha_respuesta'    => today(),
            'motivo_rechazo'     => $datos['motivo_rechazo'] ?? null,
        ]);

        return back()->with('ok', 'Presupuesto marcado como rechazado.');
    }

    public function pagar(Presupuesto $presupuesto)
    {
        $this->soloComercial();

        if (! $presupuesto->estado_presupuesto?->puedePagarse()) {
            return back()->with('error', 'Solo se pueden pagar presupuestos aceptados.');
        }

        if (! $presupuesto->empresa_id) {
            return back()->with('error', 'El presupuesto no tiene empresa asignada.');
        }

        // Año del crédito: el de la fecha de bonificación, o el actual si no tiene.
        $anio = $presupuesto->fecha_bonificado?->year ?? now()->year;
        $importe = (float) $presupuesto->importe_bonificado;

        $error = DB::transaction(function () use ($presupuesto, $anio, $importe) {
            // Bloquea el presupuesto para evitar que se pague dos veces a la vez.
            $presupuestoBloqueado = Presupuesto::lockForUpdate()->findOrFail($presupuesto->id);

            if (! $presupuestoBloqueado->estado_presupuesto?->puedePagarse()) {
                return 'Este presupuesto ya no se puede pagar.';
            }

            // Crédito de la empresa para ese año, bloqueado mientras se actualiza.
            $credito = CreditoFormativo::where('empresa_id', $presupuestoBloqueado->empresa_id)
                ->where('año', $anio)
                ->lockForUpdate()
                ->first();

            if (! $credito) {
                return "La empresa no tiene crédito formativo registrado para {$anio}.";
            }

            $disponible = (float) $credito->importe_total - (float) $credito->importe_consumido;

            if ($importe > $disponible) {
                return 'Crédito insuficiente: quedan ' . number_format($disponible, 2, ',', '.') . ' € disponibles.';
            }

            $credito->increment('importe_consumido', $importe);
            $presupuestoBloqueado->update([
                'estado_presupuesto' => EstadoPresupuesto::Pagado,
            ]);

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }

        return back()->with('ok', 'Presupuesto pagado y descontado del crédito de la empresa.');
    }

    public function cancelar(Presupuesto $presupuesto)
    {
        $this->soloComercial();

        if (! $presupuesto->estado_presupuesto?->puedeCancelarse()) {
            return back()->with('error', 'Este presupuesto ya no se puede cancelar.');
        }
        if ($presupuesto->cursos()->exists()) {
            return back()->with('error', 'Ya hay un curso creado desde este presupuesto.');
        }

        $presupuesto->update(['estado_presupuesto' => EstadoPresupuesto::Cancelado]);

        return back()->with('ok', 'Presupuesto cancelado.');
    }

    // REVISAR: reconstruido a partir de un trozo suelto del merge (le faltaba la cabecera).
    // Comprueba que el nombre coincide con la ruta en routes/web.php y que el campo
    // del formulario se llama "coordinador_id".
    // El comercial siempre queda vinculado al presupuesto; solo se cambia el coordinador.
    public function asignarCoordinador(Request $request, Presupuesto $presupuesto)
    {
        $this->soloComercial();

        $coordinadores = $this->coordinadores();

        $datos = $request->validate([
            'coordinador_id' => ['nullable', 'integer', Rule::in($coordinadores->keys()->all())],
        ], [
            'coordinador_id.in' => 'El coordinador elegido no es válido.',
        ]);

        $coordinador = $datos['coordinador_id'] ?? null;
        $personaId   = Auth::user()->persona_id;

        DB::transaction(function () use ($presupuesto, $coordinadores, $coordinador, $personaId) {
            // El comercial que lo gestiona sigue asignado
            PresupuestoPersona::firstOrCreate([
                'presupuesto_id' => $presupuesto->id,
                'persona_id'     => $personaId,
            ]);

            // Se quitan los demás coordinadores (menos el elegido y menos el propio usuario)
            PresupuestoPersona::where('presupuesto_id', $presupuesto->id)
                ->whereIn('persona_id', $coordinadores->keys())
                ->where('persona_id', '!=', $personaId)
                ->when($coordinador, fn ($q) => $q->where('persona_id', '!=', $coordinador))
                ->delete();

            if ($coordinador) {
                PresupuestoPersona::firstOrCreate([
                    'presupuesto_id' => $presupuesto->id,
                    'persona_id'     => $coordinador,
                ]);
            }
        });

        return back()->with('ok', 'Coordinador actualizado.');
    }

    /* =========================================================
     *  API (JSON)
     * ========================================================= */

    public function listarPresupuesto()
    {
        return response()->json(Presupuesto::all());
    }

    public function obtenerPresupuestoPorID($id)
    {
        $presupuesto = Presupuesto::findOrFail($id);

        return response()->json($presupuesto, 200);
    }

    public function agregarPresupuesto(Request $request)
    {
        $datos = $request->validate($this->reglas(), $this->mensajes());

        return response()->json(Presupuesto::create($datos), 201);
    }

    public function actualizarPresupuesto($id, Request $request)
    {
        $presupuesto = Presupuesto::findOrFail($id);

        $datos = $request->validate($this->reglas(false), $this->mensajes());

        $presupuesto->update($datos);

        return response()->json($presupuesto, 200);
    }

    public function eliminarPresupuesto($id)
    {
        $presupuesto = Presupuesto::findOrFail($id);

        $presupuesto->delete();

        return response()->json(['mensaje' => 'presupuesto eliminado'], 200);
    }

    /* =========================================================
     *  AUXILIARES (compartidos por formulario y API)
     * ========================================================= */

    // Reglas mínimas de la API (compatibles con lo que había)
    private function reglas(bool $creando = true): array
    {
        return [
<<<<<<< HEAD
            'empresa_id'         => ['required', 'integer', 'exists:empresa,id'],
=======
            // Opcional al crear (el comercial puede indicarla después, pero es obligatoria para enviar)
            'empresa_id'         => ['nullable', 'integer', 'exists:empresa,id'],
>>>>>>> 5c2a40dd0f4f117b51fa65c99145629d2bc1a93e
            'formacion_id'       => ['required', 'integer', 'exists:formacion,id'],
            'horas_totales'      => ['required', 'numeric', 'min:1'],
            'numero_alumnos'     => ['required', 'integer', 'min:1'],
            'importe_bonificado' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'fecha_bonificado'   => $creando ? ['required', 'date', 'after_or_equal:today'] : ['required', 'date'],
        ];
    }

    // Formulario web completo
    private function validar(Request $request, bool $creando = true): array
    {
        $datos = $request->validate([
            'empresa_id'            => ['required', 'integer', Rule::exists('empresa', 'id')],
            'contacto_id'           => ['nullable', 'integer', Rule::exists('empresa_contacto', 'id')->where('empresa_id', $request->input('empresa_id'))],
            'coordinador_id'        => ['nullable', 'integer', Rule::in($this->coordinadores()->keys()->all())],
            'formacion_id'          => ['required', 'integer', 'exists:formacion,id'],
            'modalidad'             => ['required', Rule::enum(Modalidad::class)],
            'nivel'                 => ['required', Rule::enum(NivelFormacion::class)],
            'horas_totales'         => ['required', 'numeric', 'min:1', 'max:2000'],
            'horas_teleformacion'   => ['nullable', 'numeric', 'min:0', 'lte:horas_totales'],
            'numero_alumnos'        => ['required', 'integer', 'min:1', 'max:1000'],
            'importe_bonificado'    => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'coste_directos'        => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'coste_indirectos'      => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'coste_organizacion'    => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'fecha_bonificado'      => $creando ? ['required', 'date', 'after_or_equal:today'] : ['required', 'date'],
            'fecha_inicio_prevista' => ['nullable', 'date'],
            'fecha_fin_prevista'    => ['nullable', 'date', 'after_or_equal:fecha_inicio_prevista'],
            'validez_hasta'         => ['nullable', 'date'],
            'observaciones'         => ['nullable', 'string', 'max:500'],
        ], $this->mensajes() + [
            'empresa_id.required'              => 'Elige la empresa cliente.',
            'contacto_id.exists'               => 'El contacto no es de esa empresa.',
            'horas_teleformacion.lte'          => 'Las horas de teleformación no pueden superar las totales.',
            'fecha_fin_prevista.after_or_equal' => 'La fecha de fin no puede ser anterior a la de inicio.',
        ]);

        // El desglose tiene que sumar el total
        $suma = round((float) $datos['coste_directos'] + (float) $datos['coste_indirectos'] + (float) $datos['coste_organizacion'], 2);
        if (abs($suma - round((float) $datos['importe_bonificado'], 2)) > 0.01) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'coste_directos' => 'Directos + indirectos + organización (' . number_format($suma, 2, ',', '.') . ' €) tiene que dar el importe total.',
            ]);
        }
        if (($datos['modalidad'] ?? null) !== Modalidad::Mixta->value) {
            $datos['horas_teleformacion'] = null;
        }

        return $datos;
    }

    private function mensajes(): array
    {
        return [
            'required'                        => 'Este campo es obligatorio.',
            'string'                          => 'Debe ser un texto.',
            'integer'                         => 'Debe ser un número entero.',
            'numeric'                         => 'Debe ser un número.',
            'date'                            => 'La fecha no es válida.',
            // min/max cambian según sea texto o número
            'min'                             => ['numeric' => 'El valor mínimo es :min.', 'string' => 'Mínimo :min caracteres.'],
            'max'                             => ['numeric' => 'El valor máximo es :max.', 'string' => 'Máximo :max caracteres.'],
            'numero_alumnos.min'              => 'Debe haber al menos :min alumno.',
            'horas_totales.min'               => 'Debe tener al menos :min hora.',
            'importe_bonificado.decimal'      => 'El importe puede tener como máximo 2 decimales.',
            'fecha_bonificado.after_or_equal' => 'La fecha de bonificación no puede ser anterior a hoy.',
        ];
    }

<<<<<<< HEAD
    // Las acciones de estado son del comercial (y del administrador)
=======
    // REVISAR: reconstruido. Datos para la vista presupuesto/formulario (alta y edición).
    // $empresaId: empresa que llega preseleccionada desde la URL al crear.
    private function datosFormulario(?Presupuesto $presupuesto = null, ?int $empresaId = null): array
    {
        $personaId = Auth::user()->persona_id;

        $rol     = Rol::principal($personaId);
        $persona = Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId);

        $nombre = collect([$persona?->nombre, $persona?->primer_apellido, $persona?->segundo_apellido])
            ->filter()
            ->implode(' ');

        $formaciones = Formacion::where('activo', true)
            ->orderBy('nombre')
            ->pluck('nombre', 'id');

        $empresas = Empresa::visiblesPara($rol)
            ->orderBy('nombre')
            ->pluck('nombre', 'id');

        $coordinadores = $this->coordinadores();

        // Al editar manda la empresa del presupuesto; al crear, la de la URL
        $empresaSeleccionada = $presupuesto?->empresa_id ?? $empresaId;

        // Coordinador que ya tiene asignado el presupuesto (si lo hay)
        $coordinadorActual = $presupuesto
            ? $presupuesto->personas()->whereIn('persona.id', $coordinadores->keys())->value('persona.id')
            : null;

        return compact(
            'presupuesto',
            'formaciones',
            'empresas',
            'empresaSeleccionada',
            'coordinadores',
            'coordinadorActual',
            'rol',
            'nombre'
        );
    }

    // REVISAR: reconstruido. Personas con rol coordinador: [id => nombre completo]
    private function coordinadores()
    {
        return Persona::whereHas('roles', fn ($q) => $q->whereKey(Rol::idDePersona(TipoRol::Coordinador)))
            ->orderBy('primer_apellido')
            ->orderBy('nombre')
            ->get()
            ->mapWithKeys(fn ($p) => [
                $p->id => collect([$p->nombre, $p->primer_apellido, $p->segundo_apellido])->filter()->implode(' '),
            ]);
    }

>>>>>>> 5c2a40dd0f4f117b51fa65c99145629d2bc1a93e
    private function soloComercial(): void
    {
        abort_unless($this->puedeGestionar(Rol::principal(Auth::user()->persona_id)), 403);
    }
<<<<<<< HEAD

    private function puedeGestionar(?string $rol): bool
    {
        return in_array($rol, [TipoRol::Comercial->value, TipoRol::Administrador->value], true);
    }

    // El coordinador solo ve los presupuestos en los que está
    private function comprobarVisible(Presupuesto $presupuesto, ?string $rol): void
    {
        if ($rol === TipoRol::Coordinador->value) {
            abort_unless($presupuesto->personas()->where('persona.id', Auth::user()->persona_id)->exists(), 404);
        }
    }

    // Quien lo crea queda asignado; el coordinador elegido también (es quien creará el curso)
    private function asignar(Presupuesto $presupuesto, ?int $coordinador): void
    {
        PresupuestoPersona::firstOrCreate(['presupuesto_id' => $presupuesto->id, 'persona_id' => Auth::user()->persona_id]);

        $coordinadores = $this->coordinadores()->keys();
        PresupuestoPersona::where('presupuesto_id', $presupuesto->id)->whereIn('persona_id', $coordinadores)
            ->where('persona_id', '!=', Auth::user()->persona_id)->when($coordinador, fn ($q) => $q->where('persona_id', '!=', $coordinador))->delete();
        if ($coordinador) {
            PresupuestoPersona::firstOrCreate(['presupuesto_id' => $presupuesto->id, 'persona_id' => $coordinador]);
        }
    }

    // [persona_id => nombre] de los coordinadores
    private function coordinadores()
    {
        return Persona::whereIn('id', Rol::where('rol', TipoRol::Coordinador->value)->join('rol_persona', 'rol_persona.rol_id', '=', 'rol.id')->select('rol_persona.persona_id'))
            ->orderBy('nombre')->get()->mapWithKeys(fn ($p) => [$p->id => trim($p->nombre . ' ' . $p->primer_apellido)]);
    }

    private function datosFormulario(?Presupuesto $presupuesto, ?int $empresaId = null): array
    {
        [$rol, $nombre] = $this->rolYNombre();

        $empresas = Empresa::visiblesPara($rol)->conRol(RolEmpresa::Cliente)->where('activo', true)->orderBy('nombre')->get();
        $anio = ($presupuesto?->fecha_inicio_prevista ?? today())->year;

        // Datos de cada empresa para los cálculos en pantalla
        $infoEmpresas = $empresas->mapWithKeys(function ($e) use ($anio, $presupuesto) {
            $credito = $this->comercial->credito($e, $anio, $presupuesto?->id);

            return [$e->id => [
                'trabajadores'   => $e->total_trabajadores,
                'cofinanciacion' => $this->comercial->cofinanciacionPct($e->total_trabajadores),
                'org_max'        => $this->comercial->organizacionMaximaPct($e->total_trabajadores),
                'credito'        => $credito['registrado'] ? $credito['disponible'] : null,
                'encomienda'     => $e->tieneEncomienda(),
            ]];
        });
        $contactos = EmpresaContacto::whereIn('empresa_id', $empresas->pluck('id'))->orderByDesc('principal')->orderBy('nombre')->get()
            ->groupBy('empresa_id')->map(fn ($g) => $g->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->nombre . ($c->cargo ? ' · ' . $c->cargo : '')])->values());

        $coordinadorActual = $presupuesto?->personas()->whereIn('persona.id', $this->coordinadores()->keys())->value('persona.id');

        return [
            'rol'               => $rol,
            'nombre'            => $nombre,
            'presupuesto'       => $presupuesto,
            'empresaId'         => $presupuesto?->empresa_id ?? $empresaId,
            'empresas'          => $empresas->pluck('nombre', 'id'),
            'infoEmpresas'      => $infoEmpresas,
            'contactos'         => $contactos,
            'coordinadores'     => $this->coordinadores(),
            'coordinadorActual' => $coordinadorActual,
            'formaciones'       => Formacion::where('activo', true)->orderBy('nombre')->pluck('nombre', 'id'),
            'horasFormaciones'  => Formacion::pluck('horas_totales', 'id'),
            'modalidades'       => collect(Modalidad::cases())->mapWithKeys(fn ($m) => [$m->value => ucfirst(strtolower($m->value))])->all(),
            'niveles'           => collect(NivelFormacion::cases())->mapWithKeys(fn ($n) => [$n->value => $n->texto()])->all(),
            'modulos'           => config('fundae.modulos'),
            'reparto'           => config('fundae.reparto_por_defecto'),
            'validezDias'       => (int) config('fundae.validez_dias'),
        ];
    }
}
=======
}
>>>>>>> 5c2a40dd0f4f117b51fa65c99145629d2bc1a93e
