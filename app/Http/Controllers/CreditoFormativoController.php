<?php

namespace App\Http\Controllers;

use App\Models\CreditoFormativo;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\CreditoFormativoService;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Vistas web de los créditos formativos (ADMINISTRADOR y COMERCIAL).
 * La lógica está en CreditoFormativoGestionService.
 */
class CreditoFormativoController extends Controller
{
    public function __construct(private CreditoFormativoService $creditoService) {}

    ///////////////////Listado////////////////////////

    // Listado de créditos de un año (vista credito/index.blade.php). ?anio=2026
    public function index(Request $request)
    {
        $anioActual = today()->year;
        $anio = $request->integer('anio', $anioActual);
        if ($anio < 2000 || $anio > 2100) {
            $anio = $anioActual;
        }

        try {
            // Filtros de la barra (empresa, cif, estado, libre, avisos); el año sigue como antes
            return view('credito.index', $this->creditoService->datosIndex($anio, $this->creditoService->filtrosDe($request)));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los créditos formativos.');
        }
    }

    ///////////////////Formulario de crédito////////////////////////

    // Formulario para registrar un crédito (?empresa_id=3&anio=2026 lo deja preseleccionado)
    public function crearFormulario(Request $request)
    {
        try {
            return view('credito.formulario', [
                'empresas'          => $this->creditoService->opcionesEmpresas(),
                'empresaPorDefecto' => $request->integer('empresa_id') ?: null,
                'anioPorDefecto'    => $request->integer('anio') ?: today()->year,
            ]);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del crédito.');
        }
    }

    // Guarda el crédito desde el formulario web
    public function guardarCredito(Request $request)
    {
        $datos = $this->validarWeb($request);

        try {
            $this->creditoService->crear($datos);

            return redirect()
                ->route('credito.index', ['anio' => $datos['año']])
                ->with('exito', 'Crédito formativo registrado correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el crédito formativo.');
        }
    }

    // Formulario de edición
    public function editarFormulario($id)
    {
        $credito = CreditoFormativo::findOrFail($id);

        try {
            return view('credito.formulario', $this->creditoService->datosEdicion($credito));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del crédito.');
        }
    }

    // Actualiza el crédito desde el formulario web
    public function actualizarCreditoWeb(Request $request, $id)
    {
        $credito = CreditoFormativo::findOrFail($id);
        $datos   = $this->validarWeb($request, $credito->id);

        try {
            $this->creditoService->actualizar($credito, $datos);

            return redirect()
                ->route('credito.index', ['anio' => $datos['año']])
                ->with('exito', 'Crédito formativo actualizado correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar el crédito formativo.');
        }
    }

    // Elimina el crédito desde la tabla web
    public function eliminarCreditoWeb($id)
    {
        $credito = CreditoFormativo::findOrFail($id);
        $anio    = $credito->año; // antes de borrar

        try {
            $this->creditoService->eliminar($credito);

            return redirect()
                ->route('credito.index', ['anio' => $anio])
                ->with('exito', 'Crédito formativo eliminado.');
        } catch (QueryException $e) {
            report($e);

            return redirect()
                ->route('credito.index', ['anio' => $anio])
                ->withErrors(['credito' => 'No se puede eliminar: el crédito tiene datos relacionados.']);
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('credito.index', ['anio' => $anio])
                ->withErrors(['credito' => 'No se ha podido eliminar el crédito formativo.']);
        }
    }

    ///////////////////Validación////////////////////////

    // Valida el formulario web. El campo se llama "anio" en el formulario y "año" en la BD.
    private function validarWeb(Request $request, ?int $id = null): array
    {
        $datos = $request->validate([
            'empresa_id'        => ['required', 'integer', Rule::exists('empresa', 'id')],
            'anio'              => [
                'required',
                'integer',
                'between:2000,2100',
                // Un solo crédito por empresa y año
                Rule::unique('credito_formativo', 'año')
                    ->where(fn($q) => $q->where('empresa_id', $request->input('empresa_id')))
                    ->ignore($id)
            ],
            'importe_total'     => 'required|numeric|min:0|max:99999999.99|decimal:0,2',
            'importe_consumido' => 'nullable|numeric|min:0|max:99999999.99|decimal:0,2|lte:importe_total',
        ], [
            'anio.unique'            => 'Esta empresa ya tiene un crédito registrado para ese año.',
            'importe_consumido.lte'  => 'El importe consumido no puede ser mayor que el crédito total.',
        ], [
            'empresa_id'        => 'empresa',
            'anio'              => 'año',
            'importe_total'     => 'crédito total',
            'importe_consumido' => 'importe consumido',
        ]);

        return [
            'empresa_id'        => $datos['empresa_id'],
            'año'               => $datos['anio'],
            'importe_total'     => $datos['importe_total'],
            'importe_consumido' => $datos['importe_consumido'] ?? 0,
        ];
    }

    ///////////////////Auxiliares////////////////////////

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