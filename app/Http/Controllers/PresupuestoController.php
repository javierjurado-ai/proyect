<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Enums\EstadoPresupuesto;
use App\Models\Enums\Modalidad;
use App\Models\Enums\NivelFormacion;
use App\Models\Enums\TipoRol;
use App\Models\Presupuesto;
use App\Models\Rol;
use App\Services\PresupuestoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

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

    public function __construct(private PresupuestoService $presupuestoService) {}

    /* =========================================================
     *  FORMULARIO (web)
     * ========================================================= */

    // ?estado=abiertos|ENVIADO|ACEPTADO|...|caducados|todos, ?mios=1, ?buscar=
    public function indice(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $filtro = (string) $request->query('estado', 'abiertos');
            $esCoordinador = $rol === TipoRol::Coordinador->value;
            $esComercial = $rol === TipoRol::Comercial->value;
            $esAdminOCoordinador = in_array($rol, [TipoRol::Administrador->value, TipoRol::Coordinador->value], true);
            $puedeGestionar = $this->puedeGestionar($rol);

            $datos = $this->presupuestoService->listado(
                $rol,
                Auth::user()->persona_id,
                $filtro,
                $request->boolean('mios'),
                $request->filled('buscar') ? (string) $request->input('buscar') : '',
                // Filtros nuevos de la barra (validez_desde, validez_hasta, numero, empresa, formacion_nombre, modalidad)
                $this->presupuestoService->filtrosDe($request)
            );

            return view('presupuesto.indice', $datos + compact('rol', 'nombre', 'esComercial', 'esCoordinador', 'esAdminOCoordinador', 'filtro', 'puedeGestionar'));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de presupuestos.');
        }
    }

    // ?empresa_id= deja la empresa elegida
    public function crearFormulario(Request $request)
    {
        try {
            return $this->formulario(null, $request->integer('empresa_id') ?: null);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del presupuesto.');
        }
    }

    public function crearPresupuesto(Request $request)
    {
        $datos = $this->validar($request);

        try {
            $presupuesto = $this->presupuestoService->crear($datos, Auth::user()->persona_id);

            return redirect()->route('presupuesto.ver', $presupuesto->id)
                ->with('ok', 'Presupuesto ' . $presupuesto->numero . ' guardado. Revísalo y márcalo como enviado cuando se lo mandes al cliente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el presupuesto.');
        }
    }

    public function editarPresupuesto($id)
    {
        $presupuesto = Presupuesto::findOrFail($id);
        if (! $presupuesto->estado_presupuesto?->editable()) {
            return redirect()->route('presupuesto.ver', $id)->with('error', 'Un presupuesto ' . mb_strtolower((string) $presupuesto->estado_presupuesto?->texto()) . ' ya no se puede modificar.');
        }

        try {
            return $this->formulario($presupuesto);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del presupuesto.');
        }
    }

    public function actualizarPresupuesto(Request $request, $id)
    {
        $presupuesto = Presupuesto::findOrFail($id);
        if (! $presupuesto->estado_presupuesto?->editable()) {
            return redirect()->route('presupuesto.ver', $id)->with('error', 'Este presupuesto ya no se puede modificar.');
        }

        $datos = $this->validar($request, false);

        try {
            $this->presupuestoService->actualizar($presupuesto, $datos, Auth::user()->persona_id);

            return redirect()->route('presupuesto.ver', $presupuesto->id)->with('ok', 'Presupuesto actualizado.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar el presupuesto.');
        }
    }

    public function ver($id)
    {
        $presupuesto = $this->presupuestoService->buscarCompleto($id);
        [$rol, $nombre] = $this->rolYNombre();
        $this->comprobarVisible($presupuesto, $rol);

        try {
            $calculo = $this->presupuestoService->calcular($presupuesto);
            $puedeGestionar = $this->puedeGestionar($rol);
            //$pagado = $presupuesto->estado_presupuesto === EstadoPresupuesto::Pagado;
            $puedeFirmar = $presupuesto->puedeFirmarse();

            return view('presupuesto.ver', compact('rol', 'nombre', 'presupuesto', 'calculo', 'puedeGestionar', 'puedeFirmar'));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el presupuesto.');
        }
    }
    public function subirFirmado(Request $request, $id)
    {
        $presupuesto = $this->presupuestoService->buscarCompleto($id);
        [$rol] = $this->rolYNombre();
        $this->comprobarVisible($presupuesto, $rol);
        abort_unless($presupuesto->puedeFirmarse(), 403);

        $request->validate([
            'documento' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        try {
            $this->presupuestoService->guardarFirmado($presupuesto, $request->file('documento'));
        } catch (Throwable $e) {
            return back()->with('error', 'No se ha podido guardar el presupuesto firmado.');
        }

        return redirect()->route('presupuesto.indice')->with('ok', 'Presupuesto firmado guardado y aceptado.');
    }

    public function imprimir($id)
    {
        $presupuesto = $this->presupuestoService->buscarCompleto($id);
        [$rol] = $this->rolYNombre();
        $this->comprobarVisible($presupuesto, $rol);

        $calculo = $this->presupuestoService->calcular($presupuesto);

        return view('presupuesto.imprimir', compact('presupuesto', 'calculo'));
    }

    public function descargarFirmado($id)
    {
        $presupuesto = $this->presupuestoService->buscarCompleto($id);
        [$rol] = $this->rolYNombre();
        $this->comprobarVisible($presupuesto, $rol);

        abort_unless(
            $presupuesto->presupuesto_firmado && Storage::disk('local')->exists($presupuesto->presupuesto_firmado),
            404
        );

        $extension = pathinfo($presupuesto->presupuesto_firmado, PATHINFO_EXTENSION);

        /** @var \Illuminate\Filesystem\FilesystemAdapter $disco */
        $disco = Storage::disk('local');

        return $disco->download($presupuesto->presupuesto_firmado, $presupuesto->numero . '.' . $extension);
    }

    // Elimina el presupuesto desde la tabla web
    public function eliminarPresupuesto($id)
    {
        $presupuesto = Presupuesto::findOrFail($id);
        $volver = redirect()->route('presupuesto.indice');

        try {
            $this->presupuestoService->eliminar($presupuesto);

            return $volver->with('ok', 'Presupuesto eliminado correctamente.');
        } catch (QueryException $e) {
            report($e);

            return $volver->with('error', 'No se puede eliminar: el presupuesto tiene relaciones asociadas.');
        } catch (Throwable $e) {
            report($e);

            return $volver->with('error', 'No se ha podido eliminar el presupuesto.');
        }
    }

    /* =========================================================
     *  ESTADOS (comercial y administrador)
     * ========================================================= */

    public function enviar(Presupuesto $presupuesto)
    {
        $this->soloComercial();

        return $this->cambiarEstado(
            fn() => $this->presupuestoService->enviar($presupuesto),
            'Presupuesto marcado como enviado.',
            'No se ha podido marcar como enviado.'
        );
    }

    public function aceptar(Presupuesto $presupuesto)
    {
        $this->soloCoordinador();

        return $this->cambiarEstado(
            fn() => $this->presupuestoService->enviarCliente($presupuesto),
            'Presupuesto aceptado. El coordinador asignado ya puede crear el curso desde él.',
            'No se ha podido aceptar el presupuesto.'
        );
    }

    public function rechazar(Request $request, Presupuesto $presupuesto)
    {
        $this->soloComercial();
        $datos = $request->validate(['motivo_rechazo' => 'nullable|string|max:200']);

        return $this->cambiarEstado(
            fn() => $this->presupuestoService->rechazar($presupuesto, $datos['motivo_rechazo'] ?? null),
            'Presupuesto marcado como rechazado.',
            'No se ha podido rechazar el presupuesto.'
        );
    }

    public function pagar(Presupuesto $presupuesto)
    {
        $this->soloComercial();

        return $this->cambiarEstado(
            fn() => $this->presupuestoService->pagar($presupuesto),
            'Presupuesto pagado y descontado del crédito de la empresa.',
            'No se ha podido registrar el pago.'
        );
    }

    public function cancelar(Presupuesto $presupuesto)
    {
        $this->soloComercial();

        return $this->cambiarEstado(
            fn() => $this->presupuestoService->cancelar($presupuesto),
            'Presupuesto cancelado.',
            'No se ha podido cancelar el presupuesto.'
        );
    }

    /* =========================================================
     *  VALIDACIÓN
     * ========================================================= */

    // Formulario web completo
    private function validar(Request $request, bool $creando = true): array
    {
        $datos = $request->validate([
            'empresa_id'            => ['required', 'integer', Rule::exists('empresa', 'id')],
            'contacto_id'           => ['nullable', 'integer', Rule::exists('empresa_contacto', 'id')->where('empresa_id', $request->input('empresa_id'))],
            'coordinador_id'        => ['nullable', 'integer', Rule::in($this->presupuestoService->coordinadores()->keys()->all())],
            'formacion_id'          => ['required', 'integer', 'exists:formacion,id'],
            // Modalidad, nivel y horas: los copia el formulario de la formación, pero el comercial los ajusta a lo que pide el cliente.
            // La formación no cambia; al crear el curso, CursoService::conAccionDelPresupuesto usa estos datos.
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
            throw ValidationException::withMessages([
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

    /* =========================================================
     *  AUXILIARES
     * ========================================================= */

    private function formulario(?Presupuesto $presupuesto, ?int $empresaId = null)
    {
        [$rol, $nombre] = $this->rolYNombre();

        return view('presupuesto.formulario', compact('rol', 'nombre') + $this->presupuestoService->datosFormulario(
            $rol,
            $presupuesto,
            $empresaId,
            Auth::user()->persona_id
        ));
    }

    private function cambiarEstado(\Closure $accion, string $ok, string $fallo): RedirectResponse
    {
        try {
            $accion();

            return back()->with('ok', $ok);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorAtras($e, $fallo);
        }
    }

    private function rolActual(): ?string
    {
        return Rol::principal(Auth::user()->persona_id);
    }

    // Las acciones de estado son del comercial (y del administrador)
    private function soloComercial(): void
    {
        abort_unless($this->puedeGestionar($this->rolActual()), 403);
    }
    private function soloCoordinador(): void
    {
        abort_unless($this->rolActual() === TipoRol::Coordinador->value, 403);
    }
    private function puedeGestionar(?string $rol): bool
    {
        return in_array($rol, [TipoRol::Comercial->value, TipoRol::Administrador->value], true);
    }

    // El coordinador solo ve los presupuestos en los que está
    private function comprobarVisible(Presupuesto $presupuesto, ?string $rol): void
    {
        if ($rol === TipoRol::Coordinador->value) {
            abort_unless($this->presupuestoService->estaAsignado($presupuesto, Auth::user()->persona_id), 404);
        }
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
}
