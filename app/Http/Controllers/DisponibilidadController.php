<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Services\DisponibilidadService;
use Illuminate\Http\Request;
use Throwable;
use Illuminate\Routing\Controller;

/**
 * Calendario de material libre por día en un almacén (la lógica, en DisponibilidadService).
 * Las reservas salen de los pedidos pendientes.
 */
class DisponibilidadController extends Controller
{
    use DatosUsuario;
    public function __construct(private DisponibilidadService $disponibilidad) {}
    ///////////////////Calendario////////////////////////

    // ?almacen_id=, ?desde=Y-m-d
    public function indice(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();

            $datos = $this->disponibilidad->datosindice(
                $request->integer('almacen_id') ?: null,
                // Por defecto, el almacén del que es responsable (o el primero)
                $this->misAlmacenes()->first()?->id,
                $request->query('desde')
            );
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el calendario de disponibilidad.');
        }

        return view('disponibilidad.indice', compact('rol', 'nombre') + $datos);
    }

    ///////////////////Auxiliares////////////////////////

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}
