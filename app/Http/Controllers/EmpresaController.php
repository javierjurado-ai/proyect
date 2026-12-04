<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\Enums\EstadoComercial;
use App\Models\Rol;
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

    // Muestra el listado de empresas (vista empresa/index.blade.php)
    public function index(Request $request)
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

            return view('empresa.index', $acceso + [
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
            $this->empresaService->crear($datos);

            return redirect()->route('empresa.index')->with('ok', 'Empresa guardada correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar la empresa.');
        }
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

        $datos = $request->validate($this->reglas($empresa->id, true), $this->mensajes());

        try {
            $this->empresaService->actualizar($empresa, $datos, $this->rolActual());

            return redirect()->route('empresa.index')->with('ok', 'Empresa actualizada correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar la empresa.');
        }
    }

    // Elimina la empresa desde la tabla web
    public function eliminarEmpresaWeb($id)
    {
        $empresa = Empresa::with('roles')->findOrFail($id);
        $this->comprobarVisible($empresa);
        $volver = redirect()->route('empresa.index');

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
            'estado_comercial'   => ['nullable', Rule::enum(EstadoComercial::class)],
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
        ], [
            'codigo_postal.regex' => 'El código postal debe tener 5 dígitos.',
        ]);

        $empresa = $this->empresaService->crearRapida($datos);

        return response()->json(['id' => $empresa->id, 'nombre' => $empresa->nombre], 201);
    }
}
