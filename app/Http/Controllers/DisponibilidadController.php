<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Almacen;
use App\Services\DisponibilidadService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

// Calendario de material libre por día en un almacén (reservas de los pedidos pendientes)
class DisponibilidadController extends Controller
{
    use DatosUsuario;

    private const DIAS = 28;

    public function __construct(private DisponibilidadService $disponibilidad) {}

    // ?almacen_id=, ?desde=Y-m-d
    public function index(Request $request)
    {
        [$rol, $nombre] = $this->rolYNombre();

        $almacenes = Almacen::where('activo', true)->orderBy('nombre')->get();
        // Por defecto, el almacén del que es responsable (o el primero)
        $almacen = $almacenes->firstWhere('id', (int) $request->query('almacen_id'))
            ?? $almacenes->firstWhere('id', $this->misAlmacenes()->first()?->id)
            ?? $almacenes->first();

        try {
            $desde = $request->filled('desde') ? Carbon::parse($request->query('desde'))->startOfDay() : today();
        } catch (\Throwable) {
            $desde = today();
        }
        $desde = $desde->max(today()); // el pasado no se puede reservar
        $dias = collect(range(0, self::DIAS - 1))->map(fn ($i) => $desde->copy()->addDays($i));

        $filas = collect();
        if ($almacen) {
            $articulos = $this->disponibilidad->articulosDeAlmacen($almacen->id);
            $datos = $this->disponibilidad->cargar($almacen->id, $articulos);

            $filas = $articulos->map(function ($a) use ($datos, $dias) {
                $celdas = $dias->map(fn ($d) => [
                    'libres'   => $this->disponibilidad->libres($datos, $a->id, $d),
                    'reservas' => $this->disponibilidad->reservasDelDia($datos, $a->id, $d),
                ]);

                return [
                    'articulo' => $a,
                    'hoy'      => $datos['base'][$a->id] ?? 0,
                    'celdas'   => $celdas,
                    'minimo'   => $celdas->min('libres'),
                    'activo'   => ($datos['base'][$a->id] ?? 0) > 0 || ! empty($datos['reservas'][$a->id]) || ! empty($datos['vuelven'][$a->id]),
                ];
            })->filter(fn ($f) => $f['activo'])->values();
        }

        return view('disponibilidad.index', compact('rol', 'nombre', 'almacenes', 'almacen', 'desde', 'dias', 'filas'));
    }
}
