<?php

namespace App\Http\Controllers;

use App\Models\CreditoFormativo;
use App\Models\Empresa;
use App\Models\Enums\EstadoPresupuesto;
use App\Models\Enums\TipoRol;
use App\Models\Formacion;
use App\Models\Persona;
use App\Models\Presupuesto;
use App\Models\PresupuestoPersona;
use App\Models\Rol;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PresupuestoController extends Controller
{
    /* =========================================================
     *  FORMULARIO (web)
     * ========================================================= */

    // Muestra el listado de presupuestos (vista presupuesto/index.blade.php)
    public function index(Request $request)
    {
        $personaId = Auth::user()->persona_id;

        $rol     = Rol::principal($personaId);
        $persona = Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId);

        if (! $rol || ! $persona) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors(['usuario' => 'No tienes acceso a la página.']);
        }

        $nombre = collect([$persona->nombre, $persona->primer_apellido, $persona->segundo_apellido])
            ->filter()
            ->implode(' ');

        $esCoordinador = $rol === TipoRol::Coordinador->value;
        $esComercial   = $rol === TipoRol::Comercial->value;

        $estadoFiltro = $request->query('estado', $esComercial ? EstadoPresupuesto::Pendiente->value : null);
        $presupuestos = Presupuesto::query()
            ->with(['formacion:id,nombre', 'personas:id,nombre,primer_apellido'])
            // El coordinador solo ve los presupuestos en los que está asignado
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
            ->withQueryString();

        return view('presupuesto.index', compact('presupuestos', 'rol', 'nombre', 'esComercial', 'esCoordinador'));
    }

    // Muestra el formulario de alta (?empresa_id=N preselecciona la empresa)
    public function create(Request $request)
    {
        return view(
            'presupuesto.formulario',
            $this->datosFormulario(null, $request->integer('empresa_id') ?: null)
        );
    }

    // Guarda lo enviado desde el formulario y vuelve a la tabla
    public function store(Request $request)
    {
        $datos = $request->validate($this->reglas(), $this->mensajes());

        $datos['estado_presupuesto'] = EstadoPresupuesto::Pendiente;

        DB::transaction(function () use ($datos) {
            $presupuesto = Presupuesto::create($datos);

            PresupuestoPersona::create([
                'presupuesto_id' => $presupuesto->id,
                'persona_id'     => Auth::user()->persona_id,
            ]);
        });

        return redirect()
            ->route('presupuesto.index')
            ->with('ok', 'Presupuesto guardado correctamente.');
    }

    // Muestra el formulario de edición con los datos del presupuesto
    public function edit($id)
    {
        $presupuesto = Presupuesto::findOrFail($id);

        return view('presupuesto.formulario', $this->datosFormulario($presupuesto));
    }

    // Actualiza el presupuesto enviado desde el formulario web
    public function update(Request $request, $id)
    {
        $presupuesto = Presupuesto::findOrFail($id);

        $datos = $request->validate($this->reglas(false), $this->mensajes());

        $presupuesto->update($datos);

        return redirect()
            ->route('presupuesto.index')
            ->with('ok', 'Presupuesto actualizado correctamente.');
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

    private function reglas(bool $creando = true): array
    {
        return [
            // Opcional al crear (el comercial puede indicarla después, pero es obligatoria para enviar)
            'empresa_id'         => ['nullable', 'integer', 'exists:empresa,id'],
            'formacion_id'       => ['required', 'integer', 'exists:formacion,id'],
            'horas_totales'      => ['required', 'numeric', 'min:1'],   // double en la BD
            'numero_alumnos'     => ['required', 'integer', 'min:1'],
            'importe_bonificado' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'fecha_bonificado'   => $creando ? ['required', 'date', 'after_or_equal:today'] : ['required', 'date'],
        ];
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

    private function soloComercial(): void
    {
        abort_unless(
            Rol::principal(Auth::user()->persona_id) === TipoRol::Comercial->value,
            403
        );
    }
}