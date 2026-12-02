<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Incidencia;
use App\Services\IncidenciaService;
use Illuminate\Http\Request;

// Material dañado, incompleto o perdido en las devoluciones
class IncidenciaController extends Controller
{
    use DatosUsuario;

    public function __construct(private IncidenciaService $incidenciaService) {}

    // ?filtro=reparacion|cargos|todas
    public function index(Request $request)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $filtro = in_array($request->query('filtro'), ['reparacion', 'cargos', 'todas'], true) ? $request->query('filtro') : 'reparacion';

        $base = fn () => Incidencia::query();
        $sinFacturar = fn ($q) => $q->where('importe_cargo', '>', 0)->whereDoesntHave('lineasFactura');

        $incidencias = $base()
            ->with(['articulo', 'unidad', 'empresa', 'persona', 'peticionLogistica.curso.formacion', 'lineasFactura.factura.serie'])
            ->when($filtro === 'reparacion', fn ($q) => $q->whereNull('resuelta_at'))
            ->when($filtro === 'cargos', $sinFacturar)
            ->orderByDesc('fecha')
            ->limit(200)
            ->get();

        $pestanas = [
            'reparacion' => ['En reparación', $base()->whereNull('resuelta_at')->count()],
            'cargos'     => ['Cargos sin facturar', $sinFacturar($base())->count()],
            'todas'      => ['Todas', $base()->count()],
        ];

        return view('incidencias.index', compact('rol', 'nombre', 'incidencias', 'filtro', 'pestanas'));
    }

    // La unidad en reparación vuelve a estar disponible
    public function resolver($id)
    {
        $incidencia = Incidencia::findOrFail($id);

        if (! $incidencia->estaAbierta()) {
            return back()->withErrors(['incidencia' => 'Esta incidencia ya estaba resuelta.']);
        }

        $this->incidenciaService->resolver($incidencia);

        return back()->with('exito', 'Unidad reparada: vuelve a estar disponible.');
    }
}
