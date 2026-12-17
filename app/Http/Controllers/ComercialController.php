<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\AccionComercial;
use App\Models\Empresa;
use App\Models\EmpresaContacto;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoAccionComercial;
use App\Models\Rol;
use App\Services\ComercialCrmService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * CRM del comercial (la lógica, en ComercialCrmService): contactos de cada cliente,
 * llamadas y visitas con su próxima acción, contrato de encomienda, agenda y objetivo anual.
 *
 * Los permisos (abort) y las validaciones van fuera del try.
 */
class ComercialController extends Controller
{
    use DatosUsuario;

    public function __construct(private ComercialCrmService $crm) {}

    ///////////////////Contactos////////////////////////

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

        try {
            $this->crm->guardarContacto($empresa, $contacto, $datos);
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el contacto.');
        }

        return $this->volver($empresa, 'Contacto guardado.');
    }

    public function borrarContacto(Empresa $empresa, EmpresaContacto $contacto)
    {
        $this->comprobarCliente($empresa);
        abort_if($contacto->empresa_id !== $empresa->id, 404);

        try {
            $this->crm->borrarContacto($contacto);
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido borrar el contacto.');
        }

        return $this->volver($empresa, 'Contacto borrado.');
    }

    ///////////////////Seguimiento////////////////////////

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

        try {
            $this->crm->guardarAccion($empresa, $datos, Auth::user()->persona_id);
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido apuntar el seguimiento.');
        }

        return $this->volver($empresa, 'Seguimiento apuntado.');
    }

    public function hecha(AccionComercial $accion)
    {
        $this->comprobarCliente($accion->empresa);

        try {
            $this->crm->marcarHecha($accion);
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido marcar como hecha.');
        }

        return back()->with('ok', 'Marcada como hecha.');
    }

    ///////////////////Encomienda////////////////////////

    public function encomienda(Request $request, Empresa $empresa)
    {
        $this->comprobarCliente($empresa);

        $datos = $request->validate([
            'encomienda_fecha'     => 'required|date|before_or_equal:today',
            'encomienda_baja'      => 'nullable|date|after_or_equal:encomienda_fecha',
            'encomienda_documento' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'encomienda_fecha.required'  => 'Pon la fecha de firma del contrato.',
            'encomienda_documento.mimes' => 'El documento tiene que ser PDF o imagen.',
        ]);

        try {
            $this->crm->guardarEncomienda($empresa, $datos, $request->file('encomienda_documento'));
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el contrato de encomienda.');
        }

        return $this->volver($empresa, 'Contrato de encomienda guardado.');
    }

    public function descargarEncomienda(Empresa $empresa)
    {
        $this->comprobarCliente($empresa, false);
        abort_unless($this->crm->tieneEncomienda($empresa), 404);

        try {
            return $this->crm->descargarEncomienda($empresa);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido descargar el contrato de encomienda.');
        }
    }

    ///////////////////Agenda////////////////////////

    // ?todos=1 (administrador): las de todos los comerciales
    public function agenda(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $todos = ($rol === 'ADMINISTRADOR' || 'SUPERADMINISTRADOR')  && $request->boolean('todos', true);
            $datos = $this->crm->datosAgenda($rol, Auth::user()->persona_id, $todos);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la agenda.');
        }

        return view('comercial.agenda', compact('rol', 'nombre') + $datos);
    }

    ///////////////////Objetivos (administrador)////////////////////////

    public function objetivos(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $datos = $this->crm->datosObjetivos($request->integer('anio') ?: today()->year);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los objetivos.');
        }

        return view('comercial.objetivos', compact('rol', 'nombre') + $datos);
    }

    public function guardarObjetivos(Request $request)
    {
        $datos = $request->validate([
            'anio'      => 'required|integer|min:2020|max:2100',
            'importe'   => 'array',
            'importe.*' => 'nullable|numeric|min:0|max:99999999',
        ]);

        try {
            $this->crm->guardarObjetivos((int) $datos['anio'], $datos['importe'] ?? []);
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se han podido guardar los objetivos.');
        }

        return redirect()->route('comercial.objetivos', ['anio' => $datos['anio']])->with('ok', 'Objetivos guardados.');
    }

    // OJO: se mantiene por compatibilidad (lo usa el inicio del comercial). Mejor usar
    // ComercialCrmService::vendidoPorComercial() directamente.
    public static function vendidoPorComercial(int $anio)
    {
        return app(ComercialCrmService::class)->vendidoPorComercial($anio);
    }

    ///////////////////Auxiliares////////////////////////

    // Solo clientes, y solo editan comercial y administrador (el coordinador puede ver)
    private function comprobarCliente(?Empresa $empresa, bool $editar = true): void
    {
        abort_unless($empresa && $empresa->tieneRol(RolEmpresa::Cliente), 404);
        $roles = $editar ? ['ADMINISTRADOR', 'COMERCIAL','SUPERADMINISTRADOR'] : ['ADMINISTRADOR', 'COMERCIAL', 'COORDINADOR','SUPERADMINISTRADOR'];
        abort_unless(in_array(Rol::principal(Auth::user()->persona_id), $roles, true), 403);
    }

    private function volver(Empresa $empresa, string $mensaje): RedirectResponse
    {
        return redirect()->route('empresa.visualizar', [$empresa, 'pestana' => 'comercial'])->with('ok', $mensaje);
    }

    // Error en un formulario o acción: se registra y se vuelve atrás conservando lo escrito
    private function errorAtras(Throwable $e, string $mensaje): RedirectResponse
    {
        report($e);

        return back()->withInput()->with('error', $mensaje);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}