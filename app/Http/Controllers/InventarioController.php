<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Almacen;
use App\Services\InventarioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Ajustes, bajas y recuentos de un almacén.
 * La lógica está en InventarioService; aquí solo se valida y se responde.
 */
class InventarioController extends Controller
{
    use DatosUsuario;

    // Se mantiene aquí por si alguna vista o clase usa InventarioController::MOTIVOS
    public const MOTIVOS = InventarioService::MOTIVOS;

    public function __construct(private InventarioService $inventarioService) {}

    ///////////////////Ajuste o baja de un artículo////////////////////////

    // ?articulo_id=
    public function formularioAjuste(Request $request, $almacenId)
    {
        $almacen = Almacen::findOrFail($almacenId);

        try {
            [$rol, $nombre] = $this->rolYNombre();

            return view('inventario.ajuste', compact('rol', 'nombre') + $this->inventarioService->datosFormularioAjuste(
                $almacen,
                (int) $request->query('articulo_id')
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de ajuste.');
        }
    }

    public function guardarAjuste(Request $request, $almacenId)
    {
        $almacen = Almacen::findOrFail($almacenId);
        $datos = $request->validate($this->reglasAjuste(), $this->mensajesAjuste());

        try {
            $mensaje = $this->inventarioService->registrarAjuste($almacen, $datos, Auth::user()->persona_id);

            return $this->volverAlAlmacen($almacen)->with('exito', $mensaje);
        } catch (ValidationException $e) {
            throw $e; // errores de datos: se muestran junto al campo
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el ajuste.');
        }
    }

    ///////////////////Recuento de un almacén////////////////////////

    public function formularioRecuento($almacenId)
    {
        $almacen = Almacen::findOrFail($almacenId);

        try {
            [$rol, $nombre] = $this->rolYNombre();

            return view('inventario.recuento', compact('rol', 'nombre') + $this->inventarioService->datosRecuento($almacen));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el recuento.');
        }
    }

    public function guardarRecuento(Request $request, $almacenId)
    {
        $almacen = Almacen::findOrFail($almacenId);
        $datos = $request->validate($this->reglasRecuento(), $this->mensajesRecuento());

        try {
            $mensaje = $this->inventarioService->registrarRecuento($almacen, $datos, Auth::user()->persona_id);

            return $this->volverAlAlmacen($almacen)->with('exito', $mensaje);
        } catch (ValidationException $e) {
            throw $e; // errores de datos: se muestran junto al campo
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el recuento.');
        }
    }

    ///////////////////Validación////////////////////////

    private function reglasAjuste(): array
    {
        return [
            'articulo_id'     => 'required|integer|exists:articulo,id',
            'operacion'       => ['required', Rule::in(['sumar', 'restar', 'baja'])],
            'motivo'          => 'required|string|max:40',
            'observaciones'   => 'nullable|string|max:140',
            'cantidad'        => 'nullable|integer|min:1|max:100000',
            'serie_ids'       => 'nullable|array',
            'serie_ids.*'     => 'integer|exists:articulo_serie,id',
            'recuperar_ids'   => 'nullable|array',
            'recuperar_ids.*' => 'integer|exists:articulo_serie,id',
            'numeros_serie'   => 'nullable|string|max:2000',
        ];
    }

    private function mensajesAjuste(): array
    {
        return [
            'motivo.required' => 'Indica el motivo.',
            'cantidad.min'    => 'La cantidad tiene que ser al menos 1.',
        ];
    }

    private function reglasRecuento(): array
    {
        return [
            'contado'       => 'nullable|array',
            'contado.*'     => 'nullable|integer|min:0|max:1000000',
            'sistema'       => 'nullable|array',
            'sistema.*'     => 'nullable|integer|min:0',
            'unidades'      => 'nullable|array',   // ids de unidades que se esperaban
            'unidades.*'    => 'integer',
            'estan'         => 'nullable|array',   // ids de unidades encontradas
            'estan.*'       => 'integer',
            'observaciones' => 'nullable|string|max:120',
        ];
    }

    private function mensajesRecuento(): array
    {
        return [
            'contado.*.min'     => 'Lo contado no puede ser negativo.',
            'contado.*.integer' => 'Escribe un número entero.',
        ];
    }

    ///////////////////Auxiliares////////////////////////

    private function volverAlAlmacen(Almacen $almacen): RedirectResponse
    {
        return redirect()->route('almacen.indice', ['almacen_id' => $almacen->id]);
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