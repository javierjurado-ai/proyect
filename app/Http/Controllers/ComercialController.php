<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\AccionComercial;
use App\Models\Empresa;
use App\Models\EmpresaContacto;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoAccionComercial;
use App\Models\ObjetivoComercial;
use App\Models\Presupuesto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * CRM del comercial: contactos de cada cliente, llamadas y visitas con su próxima acción,
 * contrato de encomienda, agenda y objetivo anual.
 */
class ComercialController extends Controller
{
    use DatosUsuario;

    private const PESTANA = ['pestana' => 'comercial'];

    /* ===================== Contactos ===================== */

    public function guardarContacto(Request $request, Empresa $empresa, ?EmpresaContacto $contacto = null)
    {
        $this->comprobarCliente($empresa);
        abort_if($contacto && $contacto->empresa_id !== $empresa->id, 404);

        $datos = $request->validate([
            'nombre'        => 'required|string|max:100',
            'cargo'         => 'nullable|string|max:80',
            'email'         => 'nullable|email|max:100',
            'telefono'      => 'nullable|string|max:20',
            'principal'     => 'nullable|boolean',
            'observaciones' => 'nullable|string|max:255',
        ]);
        $datos['principal'] = $request->boolean('principal');

        DB::transaction(function () use ($empresa, $contacto, $datos) {
            if ($datos['principal']) {
                EmpresaContacto::where('empresa_id', $empresa->id)->update(['principal' => false]);
            }
            $contacto ? $contacto->update($datos) : $empresa->contactos()->create($datos);
        });

        return $this->volver($empresa, 'Contacto guardado.');
    }

    public function borrarContacto(Empresa $empresa, EmpresaContacto $contacto)
    {
        $this->comprobarCliente($empresa);
        abort_if($contacto->empresa_id !== $empresa->id, 404);

        DB::transaction(function () use ($contacto) {
            Presupuesto::where('contacto_id', $contacto->id)->update(['contacto_id' => null]);
            AccionComercial::where('contacto_id', $contacto->id)->update(['contacto_id' => null]);
            $contacto->delete();
        });

        return $this->volver($empresa, 'Contacto borrado.');
    }

    /* ===================== Seguimiento ===================== */

    public function guardarAccion(Request $request, Empresa $empresa)
    {
        $this->comprobarCliente($empresa);

        $datos = $request->validate([
            'tipo'           => ['required', Rule::enum(TipoAccionComercial::class)],
            'fecha'          => ['required', 'date', 'before_or_equal:' . now()->addDay()->toDateString()],
            'contacto_id'    => ['nullable', 'integer', Rule::exists('empresa_contacto', 'id')->where('empresa_id', $empresa->id)],
            'resumen'        => ['required', 'string', 'max:500'],
            'proxima_fecha'  => ['nullable', 'date', 'required_with:proxima_accion'],
            'proxima_accion' => ['nullable', 'string', 'max:200', 'required_with:proxima_fecha'],
        ], [
            'proxima_fecha.required_with'  => 'Pon la fecha de la próxima acción.',
            'proxima_accion.required_with' => 'Di qué hay que hacer en la próxima acción.',
            'fecha.before_or_equal'        => 'Apunta lo que ya ha pasado; lo pendiente va en «próxima acción».',
        ]);

        DB::transaction(function () use ($empresa, $datos) {
            // Lo pendiente que hubiera con esta empresa queda hecho con esta nueva acción
            AccionComercial::where('empresa_id', $empresa->id)->whereNotNull('proxima_fecha')->whereNull('proxima_hecha_at')
                ->update(['proxima_hecha_at' => now()]);

            $empresa->accionesComerciales()->create($datos + ['persona_id' => Auth::user()->persona_id]);

            if (! $empresa->comercial_id) {
                $empresa->update(['comercial_id' => Auth::user()->persona_id]);
            }
        });

        return $this->volver($empresa, 'Seguimiento apuntado.');
    }

    public function hecha(AccionComercial $accion)
    {
        $this->comprobarCliente($accion->empresa);
        $accion->update(['proxima_hecha_at' => now()]);

        return back()->with('ok', 'Marcada como hecha.');
    }

    /* ===================== Encomienda ===================== */

    public function encomienda(Request $request, Empresa $empresa)
    {
        $this->comprobarCliente($empresa);

        $datos = $request->validate([
            'encomienda_fecha'     => 'required|date|before_or_equal:today',
            'encomienda_baja'      => 'nullable|date|after_or_equal:encomienda_fecha',
            'encomienda_documento' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'encomienda_fecha.required' => 'Pon la fecha de firma del contrato.',
            'encomienda_documento.mimes' => 'El documento tiene que ser PDF o imagen.',
        ]);

        if ($request->hasFile('encomienda_documento')) {
            if ($empresa->encomienda_documento) {
                Storage::disk('local')->delete($empresa->encomienda_documento);
            }
            $datos['encomienda_documento'] = $request->file('encomienda_documento')->store('encomiendas', 'local');
        } else {
            unset($datos['encomienda_documento']);
        }

        $empresa->update($datos);

        return $this->volver($empresa, 'Contrato de encomienda guardado.');
    }

    public function descargarEncomienda(Empresa $empresa)
    {
        $this->comprobarCliente($empresa, false);
        abort_unless($empresa->encomienda_documento && Storage::disk('local')->exists($empresa->encomienda_documento), 404);

        $ext = pathinfo($empresa->encomienda_documento, PATHINFO_EXTENSION);

        return Storage::disk('local')->download($empresa->encomienda_documento, 'encomienda-' . str($empresa->nombre)->slug() . '.' . $ext);
    }

    /* ===================== Agenda ===================== */

    // ?todos=1 (administrador): las de todos los comerciales
    public function agenda(Request $request)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $personaId = Auth::user()->persona_id;
        $todos = $rol === 'ADMINISTRADOR' && $request->boolean('todos', true);

        $pendientes = AccionComercial::with(['empresa:id,nombre,telefono', 'contacto', 'persona:id,nombre,primer_apellido'])
            ->whereNotNull('proxima_fecha')->whereNull('proxima_hecha_at')
            ->when(! $todos, fn ($q) => $q->where(fn ($w) => $w->where('persona_id', $personaId)
                ->orWhereIn('empresa_id', Empresa::where('comercial_id', $personaId)->select('id'))))
            ->whereDate('proxima_fecha', '<=', today()->addDays(30))
            ->orderBy('proxima_fecha')->get();

        $grupos = [
            'Atrasadas'    => $pendientes->filter(fn ($a) => $a->proxima_fecha->lt(today())),
            'Hoy'          => $pendientes->filter(fn ($a) => $a->proxima_fecha->isToday()),
            'Esta semana'  => $pendientes->filter(fn ($a) => $a->proxima_fecha->gt(today()) && $a->proxima_fecha->lte(today()->addDays(7))),
            'Más adelante' => $pendientes->filter(fn ($a) => $a->proxima_fecha->gt(today()->addDays(7))),
        ];

        // Clientes sin ningún contacto en 90 días
        $olvidados = Empresa::visiblesPara($rol)->conRol(RolEmpresa::Cliente)->where('activo', true)
            ->when(! $todos, fn ($q) => $q->where('comercial_id', $personaId))
            ->where(fn ($q) => $q->whereNull('estado_comercial')->orWhere('estado_comercial', '!=', 'PERDIDO'))
            ->whereDoesntHave('accionesComerciales', fn ($q) => $q->where('fecha', '>=', now()->subDays(90)))
            ->withMax('accionesComerciales', 'fecha')
            ->orderBy('nombre')->limit(20)->get();

        return view('comercial.agenda', compact('rol', 'nombre', 'grupos', 'olvidados', 'todos'));
    }

    /* ===================== Objetivos (administrador) ===================== */

    public function objetivos(Request $request)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $anio = $request->integer('anio') ?: today()->year;
        $comerciales = EmpresaController::comerciales();
        $objetivos = ObjetivoComercial::where('anio', $anio)->pluck('importe', 'persona_id');
        $vendido = $this->vendidoPorComercial($anio);

        return view('comercial.objetivos', compact('rol', 'nombre', 'anio', 'comerciales', 'objetivos', 'vendido'));
    }

    public function guardarObjetivos(Request $request)
    {
        $datos = $request->validate([
            'anio'       => 'required|integer|min:2020|max:2100',
            'importe'    => 'array',
            'importe.*'  => 'nullable|numeric|min:0|max:99999999',
        ]);
        $validos = EmpresaController::comerciales()->keys();

        foreach ($datos['importe'] ?? [] as $personaId => $importe) {
            if (! $validos->contains((int) $personaId)) {
                continue;
            }
            if ($importe === null || $importe === '') {
                ObjetivoComercial::where(['persona_id' => $personaId, 'anio' => $datos['anio']])->delete();
            } else {
                ObjetivoComercial::updateOrCreate(['persona_id' => $personaId, 'anio' => $datos['anio']], ['importe' => $importe]);
            }
        }

        return redirect()->route('comercial.objetivos', ['anio' => $datos['anio']])->with('ok', 'Objetivos guardados.');
    }

    // Aceptado en el año por cada comercial (quien está asignado al presupuesto): [persona_id => importe]
    public static function vendidoPorComercial(int $anio)
    {
        return DB::table('presupuesto')
            ->join('presupuesto_persona', 'presupuesto_persona.presupuesto_id', '=', 'presupuesto.id')
            ->whereIn('presupuesto.estado_presupuesto', ['ACEPTADO', 'PAGADO'])
            ->whereYear(DB::raw('COALESCE(presupuesto.fecha_respuesta, presupuesto.fecha_bonificado)'), $anio)
            ->groupBy('presupuesto_persona.persona_id')
            ->selectRaw('presupuesto_persona.persona_id, SUM(presupuesto.importe_bonificado) total')
            ->pluck('total', 'persona_id');
    }

    /* ===================== Auxiliares ===================== */

    // Solo clientes, y solo editan comercial y administrador
    private function comprobarCliente(Empresa $empresa, bool $editar = true): void
    {
        abort_unless($empresa->tieneRol(RolEmpresa::Cliente), 404);
        $roles = $editar ? ['ADMINISTRADOR', 'COMERCIAL'] : ['ADMINISTRADOR', 'COMERCIAL', 'COORDINADOR'];
        abort_unless(in_array(\App\Models\Rol::principal(Auth::user()->persona_id), $roles, true), 403);
    }

    private function volver(Empresa $empresa, string $mensaje)
    {
        return redirect()->route('empresa.visualizar', [$empresa] + self::PESTANA)->with('ok', $mensaje);
    }
}
