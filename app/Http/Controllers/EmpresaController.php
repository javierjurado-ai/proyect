<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\EmpresaCcc;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Enums\TipoRol;
use App\Services\EmpresaService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Throwable;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class EmpresaController extends Controller
{
    public function __construct(private EmpresaService $empresaService) {}

    /* =========================================================
     *  FORMULARIO Y TABLA (web)
     * ========================================================= */

    // Muestra el listado de empresas (vista empresa/indice.blade.php)
    public function indice(Request $request)
    {
        try {
            $acceso = $this->empresaService->datosAcceso(Auth::user()->persona_id);

            if (! $acceso) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors(['usuario' => 'No tienes acceso a la página.']);
            }

            $tipo = (string) $request->query('tipo', '');

            // Filtros nuevos de la barra (empresa, cif, provincia, municipio, activo)
            $filtros = $this->empresaService->filtrosDe($request);

            return view('empresa.indice', $acceso + [
                'empresas' => $this->empresaService->listado($acceso['rol'], $tipo, filtros: $filtros),
                'tipos'    => $this->empresaService->tiposConTexto($acceso['rol']),
                'tipo'     => $tipo,
            ] + $filtros + $this->empresaService->opcionesFiltro($acceso['rol']));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de empresas.');
        }
    }

    // Ficha de la empresa: datos, cursos, créditos, centros, costes y alumnos
    public function visualizarEmpresa(Empresa $empresa)
    {
        $this->comprobarVisible($empresa);

        try {
            return view('empresa.visualizar', $this->empresaService->datosVisualizacion($empresa, $this->rolActual()));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la empresa.');
        }
    }

    // Se mantienen estáticos por si se usan desde otras clases o vistas
    public static function comerciales()
    {
        return app(EmpresaService::class)->comerciales();
    }

    public static function facturacion(?int $empresaId = null)
    {
        return app(EmpresaService::class)->facturacion($empresaId);
    }

    // Formulario de creación
    public function mostrarFormulario()
    {
        try {
            return view('empresa.formulario', $this->empresaService->datosFormulario($this->rolActual()));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de la empresa.');
        }
    }

    // Guarda una empresa nueva desde el formulario web
    public function guardarEmpresaWeb(Request $request)
    {
        $datos = $request->validate($this->reglas(null, true), $this->mensajes());

        try {
            $this->empresaService->crear($datos, $this->personaActualId());

            return redirect()->route('empresa.indice')->with('ok', 'Empresa guardada correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar la empresa.');
        }
    }

    // Persona del usuario conectado (la FK persona_id está en la tabla de usuarios)
    private function personaActualId(): ?int
    {
        return Auth::user()?->persona_id;
    }

    // Formulario de edición
    public function vistaEditar($id)
    {
        $empresa = Empresa::with('roles')->findOrFail($id);
        $this->comprobarVisible($empresa);

        try {
            return view('empresa.formulario', compact('empresa') + $this->empresaService->datosFormulario($this->rolActual(), $empresa));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de la empresa.');
        }
    }

    // Actualiza la empresa desde el formulario web
    public function actualizarEmpresaWeb(Request $request, $id)
    {
        $empresa = Empresa::with('roles')->findOrFail($id);
        $this->comprobarVisible($empresa);

        $datos = $request->validate($this->reglas($empresa->id, true), $this->mensajes(),);

        try {
            $this->empresaService->actualizar($empresa, $datos, $this->rolActual(), $this->personaActualId());

            return redirect()->route('empresa.indice')->with('ok', 'Empresa actualizada correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar la empresa.');
        }
    }

    // Elimina la empresa desde la tabla web
    public function eliminarEmpresaWeb($id)
    {
        $empresa = Empresa::with('roles')->findOrFail($id);
        $this->comprobarVisible($empresa);
        $volver = redirect()->route('empresa.indice');

        try {
            $this->empresaService->eliminar($empresa, $this->rolActual());

            return $volver->with('ok', 'Empresa eliminada correctamente.');
        } catch (\DomainException $e) {
            return $volver->with('error', $e->getMessage());
        } catch (QueryException $e) {
            report($e);

            return $volver->with('error', 'No se puede eliminar: la empresa tiene centros o datos relacionados.');
        } catch (Throwable $e) {
            report($e);

            return $volver->with('error', 'No se ha podido eliminar la empresa.');
        }
    }

    /* =========================================================
     *  VALIDACIÓN
     * ========================================================= */

    // $conTipo: el tipo de empresa es obligatorio (formulario web)
    private function reglas(?int $id = null, bool $conTipo = false): array
    {
        return [
            'cif'                => ['required', 'string', 'max:15', Rule::unique('empresa', 'cif')->ignore($id)],
            'nombre'             => 'required|string|max:100',
            'direccion'          => 'nullable|string|max:150',
            'codigo_postal'      => 'nullable|string|size:5',
            'municipio'          => 'nullable|string|max:45',
            'provincia'          => 'nullable|string|max:45',
            'email_facturacion'  => ['nullable', 'email', 'max:100', 'regex:/^[^@\s]+@[^@\s]+\.[^@\s]{2,}$/'],
            'dias_vencimiento'   => 'sometimes|integer|min:0|max:365',
            'telefono'           => 'nullable|string|max:20',
            'total_trabajadores' => 'nullable|integer|min:0',
            'sector'             => 'nullable|string|max:80',
            'comercial_id'       => ['nullable', 'integer', Rule::in($this->empresaService->comerciales()->keys()->all())],
            'activo'             => 'sometimes|boolean',
            'fecha_creacion'     => 'nullable|date|before_or_equal:today',
            'grupo_mercantil_id' => ['nullable', function ($attr, $valor, $fallo) {
                if ($valor !== 'nuevo' && ! \App\Models\GrupoMercantil::whereKey($valor)->exists()) {
                    $fallo('Ese grupo de empresas no existe.');
                }
            }],
            'grupo_nuevo'        => 'nullable|required_if:grupo_mercantil_id,nuevo|string|max:100',
            'roles'              => [$conTipo ? 'required' : 'sometimes', 'array', 'min:1'],
            // Solo los tipos que puede asignar quien está conectado
            'roles.*'            => ['distinct', Rule::in(Empresa::tiposVisiblesPara($this->rolActual()))],
        ];
    }

    private function mensajes(): array
    {
        return [
            'roles.required' => 'Elige al menos un tipo de empresa.',
            'roles.min'      => 'Elige al menos un tipo de empresa.',
            'roles.*.in'     => 'No puedes asignar ese tipo de empresa.',
            'cif.unique'     => 'Ya hay una empresa con ese CIF.',
            'fecha_creacion.before_or_equal' => 'La fecha de creación no puede ser futura.',
            'grupo_nuevo.required_if'        => 'Escribe el nombre del nuevo grupo de empresas.',
        ];
    }

    /* =========================================================
     *  AUXILIARES
     * ========================================================= */

    ///////////////////Cuentas de cotización////////////////////////

    public function guardarCcc(Request $request, Empresa $empresa)
    {
        $this->comprobarCcc($empresa);
        $datos = $request->validate([
            'ccc'         => 'required|string|max:20',
            'provincia'   => 'nullable|string|max:45',
            'alta_fundae' => ['nullable', Rule::in(['SI', 'NO'])],
        ], ['ccc.required' => 'Escribe el código de cuenta de cotización.']);

        try {
            $cuenta = $this->empresaService->guardarCcc($empresa, $datos);
        } catch (Throwable $e) {
            return $this->volverCcc($empresa, $e, 'No se ha podido guardar la cuenta de cotización.');
        }

        return redirect()->route('empresa.visualizar', $empresa)->with('ok_ccc', 'Cuenta ' . $cuenta->formateada() . ' añadida.');
    }

    public function altaFundaeCcc(Request $request, Empresa $empresa, EmpresaCcc $ccc)
    {
        $this->comprobarCcc($empresa, $ccc);
        $request->validate(['alta_fundae' => ['required', Rule::in(['SI', 'NO'])]]);

        try {
            $this->empresaService->altaFundaeCcc($ccc, $request->input('alta_fundae') === 'SI');
        } catch (Throwable $e) {
            return $this->volverCcc($empresa, $e, 'No se ha podido cambiar la cuenta de cotización.');
        }

        return redirect()->route('empresa.visualizar', $empresa)->with('ok_ccc', 'Cuenta ' . $ccc->formateada()
            . ($request->input('alta_fundae') === 'SI' ? ' marcada como dada de alta en FUNDAE.' : ' marcada como pendiente de alta.'));
    }

    public function borrarCcc(Empresa $empresa, EmpresaCcc $ccc)
    {
        $this->comprobarCcc($empresa, $ccc);

        try {
            $this->empresaService->borrarCcc($ccc);
        } catch (Throwable $e) {
            return $this->volverCcc($empresa, $e, 'No se ha podido borrar la cuenta de cotización.');
        }

        return redirect()->route('empresa.visualizar', $empresa)->with('ok_ccc', 'Cuenta ' . $ccc->formateada() . ' borrada.');
    }

    // Solo quien puede editarlas, y la cuenta tiene que ser de la empresa
    private function comprobarCcc(Empresa $empresa, ?EmpresaCcc $ccc = null): void
    {
        $this->comprobarVisible($empresa);
        abort_unless(in_array($this->rolActual(), ['ADMINISTRADOR', 'COORDINADOR', 'COMERCIAL','SUPERADMINISTRADOR'], true), 403);
        abort_if($ccc && (int) $ccc->empresa_id !== (int) $empresa->id, 404);
    }

    private function volverCcc(Empresa $empresa, Throwable $e, string $mensaje): RedirectResponse
    {
        if (! $e instanceof \DomainException) {
            report($e);
        }

        return redirect()->route('empresa.visualizar', $empresa)->withInput()
            ->with('error_ccc', $e instanceof \DomainException ? $e->getMessage() : $mensaje);
    }

    private function rolActual(): ?string
    {
        return $this->empresaService->rol(Auth::user()->persona_id);
    }

    // Si no la puede ver, para él no existe
    private function comprobarVisible(Empresa $empresa): void
    {
        abort_unless($empresa->esVisiblePara($this->rolActual()), 404);
    }

    private function errorAtras(Throwable $e, string $mensaje): RedirectResponse
    {
        report($e);

        return back()->withInput()->with('error', $mensaje);
    }

    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
    public function crearRapida(Request $request)
    {
        $datos = $request->validate([
            'nombre'        => ['required', 'string', 'max:150'],
            'direccion'     => ['nullable', 'string', 'max:200'],
            'codigo_postal' => ['nullable', 'regex:/^\d{5}$/'],
            'telefono'      => ['nullable', 'string', 'max:20'],
        ], [
            'codigo_postal.regex' => 'El código postal debe tener 5 dígitos.',
        ]);

        $empresa = $this->empresaService->crearRapida($datos);
        $esAdmin = $this->rolActual() === TipoRol::Administrador->value;

        return response()->json([
            'id'      => $empresa->id,
            'nombre'  => $empresa->nombre,
            'telefono' => $empresa->telefono,
            'mensaje' => $esAdmin ? null : 'Empresa creada. Se ha avisado al administrador para que complete el resto de datos.',
        ], 201);
    }
}