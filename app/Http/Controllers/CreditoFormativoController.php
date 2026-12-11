<?php

namespace App\Http\Controllers;

use App\Models\CreditoFormativo;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Services\CreditoFormativoService;
use Throwable;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

/**
 * Vistas web de los créditos formativos (ADMINISTRADOR y COMERCIAL).
 * La lógica está en CreditoFormativoGestionService.
 */
class CreditoFormativoController extends Controller
{
    public function __construct(private CreditoFormativoService $creditoService) {}

    ///////////////////Listado////////////////////////

    // Listado de créditos de un año (vista credito/indice.blade.php). ?anio=2026
    public function indice(Request $request)
    {
        $anioActual = today()->year;
        $anio = $request->integer('anio', $anioActual);
        if ($anio < 2000 || $anio > 2100) {
            $anio = $anioActual;
        }

        try {
            // Filtros de la barra (empresa, cif, estado, libre, avisos); el año sigue como antes
            return view('credito.indice', $this->creditoService->datosindice(
                $anio,
                $this->creditoService->filtrosDe($request),
                Auth::user()->persona_id // para mostrar solo los créditos de su coordinador
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los créditos formativos.');
        }
    }

    ///////////////////Formulario de crédito////////////////////////

    // Formulario para registrar un crédito (?empresa_id=3&anio=2026 lo deja preseleccionado).
    // La lista de empresas es la de las que aún no tienen crédito ese año.
    public function crearFormulario(Request $request)
    {
        $anio = $request->integer('anio') ?: today()->year;
        if ($anio < 2000 || $anio > 2100) {
            $anio = today()->year;
        }

        try {
            $empresas = $this->creditoService->opcionesEmpresas(null, $anio);

            return view('credito.formulario', [
                'empresas'          => $empresas,
                'empresaPorDefecto' => $request->integer('empresa_id') ?: null,
                'anioPorDefecto'    => $anio,
                'autorrelleno'      => $this->creditoService->autorrelleno(array_keys($empresas), $anio),
            ]);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del crédito.');
        }
    }

    public function guardarCredito(Request $request)
    {
        $datos = $this->validarWeb($request);

        try {
            $this->creditoService->crear($datos, Auth::user()->persona_id);

            return redirect()
                ->route('credito.indice', ['anio' => $datos['año']])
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
                ->route('credito.indice', ['anio' => $datos['año']])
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
                ->route('credito.indice', ['anio' => $anio])
                ->with('exito', 'Crédito formativo eliminado.');
        } catch (QueryException $e) {
            report($e);

            return redirect()
                ->route('credito.indice', ['anio' => $anio])
                ->withErrors(['credito' => 'No se puede eliminar: el crédito tiene datos relacionados.']);
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('credito.indice', ['anio' => $anio])
                ->withErrors(['credito' => 'No se ha podido eliminar el crédito formativo.']);
        }
    }

    ///////////////////Validación////////////////////////

    // Valida el formulario web. El campo se llama "anio" en el formulario y "año" en la BD.
    // El crédito total no se escribe: es el de FUNDAE si se indica o el calculado (CreditoFormativoService).
    private function validarWeb(Request $request, ?int $id = null): array
    {
        $importe = 'nullable|numeric|min:0|max:99999999.99|decimal:0,2';

        $validador = Validator::make($request->all(), [
            'empresa_id'             => ['required', 'integer', Rule::exists('empresa', 'id')],
            'anio'                   => [
                'required',
                'integer',
                'between:2000,2100',
                // Un solo crédito por empresa y año
                Rule::unique('credito_formativo', 'año')
                    ->where(fn($q) => $q->where('empresa_id', $request->input('empresa_id')))
                    ->ignore($id)
            ],
            'cuota_fp_anterior'      => $importe,
            'plantilla_media'        => 'nullable|numeric|min:0|max:999999.99',
            'nueva_creacion'         => ['nullable', Rule::in(['SI', 'NO'])],
            'nuevas_incorporaciones' => 'nullable|integer|min:0|max:999999',
            'credito_fundae'         => $importe,
            'importe_consumido'      => $importe,
        ], [
            'anio.unique' => 'Esta empresa ya tiene un crédito registrado para ese año.',
        ], [
            'empresa_id'             => 'empresa',
            'anio'                   => 'año',
            'cuota_fp_anterior'      => 'cuota de formación profesional',
            'plantilla_media'        => 'plantilla media',
            'nuevas_incorporaciones' => 'nuevas incorporaciones',
            'credito_fundae'         => 'crédito según FUNDAE',
            'importe_consumido'      => 'importe consumido',
        ]);

        // Tiene que salir un crédito, y lo consumido no puede pasar de él
        $validador->after(function ($v) use ($request) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $fundae = $request->input('credito_fundae');
            $calculado = $this->creditoService->calcularImporte($this->datosCalculo($request));
            $total = ($fundae !== null && $fundae !== '') ? (float) $fundae : $calculado;

            if ($total === null) {
                $v->errors()->add('credito_fundae', 'Indica el crédito que muestra FUNDAE o los datos para calcularlo (cuota de FP y plantilla, o nueva creación).');
            } elseif ((float) $request->input('importe_consumido', 0) > $total + 0.005) {
                $v->errors()->add('importe_consumido', 'El importe consumido no puede ser mayor que el crédito (' . number_format($total, 2, ',', '.') . ' €).');
            }
        });

        $datos = $validador->validate();

        return [
            'empresa_id'        => $datos['empresa_id'],
            'año'               => $datos['anio'],
            'importe_consumido' => $datos['importe_consumido'] ?? 0,
            'credito_fundae'    => $datos['credito_fundae'] ?? null,
        ] + $this->datosCalculo($request);
    }

    // Campos con los que se calcula el crédito
    private function datosCalculo(Request $request): array
    {
        $vacio = fn($v) => $v === null || $v === '' ? null : $v;

        return [
            'empresa_id'             => $request->input('empresa_id'),
            'cuota_fp_anterior'      => $vacio($request->input('cuota_fp_anterior')),
            'plantilla_media'        => $vacio($request->input('plantilla_media')),
            'nueva_creacion'         => $request->input('nueva_creacion') === 'SI' ? 'SI' : 'NO',
            'nuevas_incorporaciones' => (int) $request->input('nuevas_incorporaciones', 0),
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
