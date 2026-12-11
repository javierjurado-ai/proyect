<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Incidencia;
use App\Services\IncidenciaService;
use Illuminate\Http\Request;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Material dañado, incompleto o perdido en las devoluciones (la lógica, en IncidenciaService).
 *
 * Los abort() (findOrFail) van fuera del try para que sigan siendo 404.
 */
class IncidenciaController extends Controller
{
    use DatosUsuario;

    private const FILTROS = ['reparacion', 'cargos', 'todas'];

    public function __construct(private IncidenciaService $incidenciaService) {}

    ///////////////////Listado////////////////////////

    // ?filtro=reparacion|cargos|todas
    public function indice(Request $request)
    {
        $filtro = in_array($request->query('filtro'), self::FILTROS, true) ? $request->query('filtro') : 'reparacion';

        try {
            [$rol, $nombre] = $this->rolYNombre();
            // Filtros de la barra (fecha_desde, fecha_hasta, material, formacion_nombre, empresa, tipo)
            $datos = $this->incidenciaService->datosindice($filtro, $this->incidenciaService->filtrosDe($request));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de incidencias.');
        }

        return view('incidencias.indice', compact('rol', 'nombre') + $datos);
    }

    ///////////////////Acciones////////////////////////

    // La unidad en reparación vuelve a estar disponible
    public function resolver($id)
    {
        $incidencia = Incidencia::findOrFail($id);

        if (! $incidencia->estaAbierta()) {
            return back()->withErrors(['incidencia' => 'Esta incidencia ya estaba resuelta.']);
        }

        try {
            $this->incidenciaService->resolver($incidencia);
        } catch (Throwable $e) {
            return $this->errorAccion($e, 'No se ha podido resolver la incidencia.');
        }

        return back()->with('exito', 'Unidad reparada: vuelve a estar disponible.');
    }

    ///////////////////Auxiliares////////////////////////

    // Error en una acción: se registra y se vuelve atrás con el mensaje
    private function errorAccion(Throwable $e, string $mensaje)
    {
        report($e);

        return back()->withErrors(['incidencia' => $mensaje]);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}