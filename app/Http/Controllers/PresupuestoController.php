<?php

namespace App\Http\Controllers;

<<<<<<< HEAD
use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Empresa;
use App\Models\EmpresaContacto;
=======
use App\Models\CreditoFormativo;
use App\Models\Empresa;
>>>>>>> parent of d717457 (Merge pull request #124 from javierjurado-ai/arreglando-cosas-varias)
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
            ->when($esCoordinador, fn($q) => $q->whereIn(
                'id',
                PresupuestoPersona::where('persona_id', $personaId)->select('presupuesto_id')
            ))
            // Filtro por estado desde la URL (?estado=PENDIENTE); si no es válido, se ignora
            ->when(
                EstadoPresupuesto::tryFrom((string) $estadoFiltro),
                fn($q, $estado) => $q->where('estado_presupuesto', $estado)
            )
            ->orderByDesc('fecha_bonificado')
            ->paginate(15)
            ->withQueryString();

        return view('presupuesto.index', compact('presupuestos', 'rol', 'nombre', 'esComercial', 'esCoordinador'));
    }

    // Muestra el formulario de alta
    public function create()
    {
<<<<<<< HEAD
        return view('presupuesto.formulario', $this->datosFormulario(null, $request->integer('empresa_id') ?: null));
=======
        $formaciones      = Formacion::orderBy('nombre')->pluck('nombre', 'id');
        $empresas         = Empresa::clientes()
            ->where('activo', true)
            ->orderBy('nombre')
            ->pluck('nombre', 'id');
        $horasFormaciones = Formacion::pluck('horas_totales', 'id');

        return view('presupuesto.formulario', compact('formaciones', 'horasFormaciones', 'empresas'));
>>>>>>> parent of d717457 (Merge pull request #124 from javierjurado-ai/arreglando-cosas-varias)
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

        return view('presupuesto.formulario', compact('presupuesto'));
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
<<<<<<< HEAD
            'empresa_id'         => ['nullable', 'integer', 'exists:empresa,id'],
=======
            'empresa_id'       => ['required', 'integer', 'exists:empresa,id'],
>>>>>>> parent of d717457 (Merge pull request #124 from javierjurado-ai/arreglando-cosas-varias)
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

    private function soloComercial(): void
    {
        abort_unless(
            Rol::principal(Auth::user()->persona_id) === TipoRol::Comercial->value,
            403
        );
    }

    public function aceptar(Presupuesto $presupuesto)
    {
        $this->soloComercial();

        if (! $presupuesto->estado_presupuesto?->puedeAceptarse()) {
            return back()->with('error', 'Solo se pueden aceptar presupuestos pendientes.');
        }

        $presupuesto->update(['estado_presupuesto' => EstadoPresupuesto::Aceptado]);

        return back()->with('ok', 'Presupuesto aceptado.');
    }

    public function pagar(Presupuesto $presupuesto)
    {
        $this->soloComercial();

        if (! $presupuesto->estado_presupuesto?->puedePagarse()) {
            return back()->with('error', 'Solo se pueden pagar presupuestos aceptados.');
        }
    }

    public function cancelar(Presupuesto $presupuesto)
    {
        $this->soloComercial();

        if (! $presupuesto->estado_presupuesto?->puedeCancelarse()) {
            return back()->with('error', 'Este presupuesto ya no se puede cancelar.');
        }

        $presupuesto->update(['estado_presupuesto' => EstadoPresupuesto::Cancelado]);

        return back()->with('ok', 'Presupuesto cancelado.');
    }
}
