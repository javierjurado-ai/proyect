<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\ArticuloSerie;
use App\Models\Centro;
use App\Models\Enums\EstadoSerie;
use App\Models\MovimientoAlmacen;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Stock;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AlmacenController extends Controller
{
    use Concerns\DatosUsuario;

    /* =========================================================
     *  VISTAS WEB: ALMACENES
     *  (el catálogo de artículos va aparte, en ArticuloController)
     * ========================================================= */

    // Almacén elegido (?almacen_id=): su stock y sus últimos movimientos, y la lista de todos los almacenes
    public function index(Request $request)
    {
        [$rol, $nombre] = $this->rolYNombre();

        // Para el selector, solo los activos; en la tabla de abajo salen todos
        $almacenes = Almacen::where('activo', true)->orderBy('nombre')->get();
        $almacen = $almacenes->firstWhere('id', (int) $request->query('almacen_id'))
            ?? $this->misAlmacenes()->first();

        // Lo que hay en este almacén (solo artículos con cantidad)
        $stock = $almacen
            ? Stock::with('articulo')->where('almacen_id', $almacen->id)->where('cantidad', '>', 0)->get()
                ->sortBy(fn (Stock $s) => $s->articulo?->nombre)->values()
            : collect();

        // Equipos con nº de serie en este almacén, por artículo y estado
        $unidades = $almacen
            ? ArticuloSerie::where('almacen_id', $almacen->id)
                ->whereIn('estado', [EstadoSerie::Disponible->value, EstadoSerie::EnReparacion->value])
                ->selectRaw('articulo_id, estado, COUNT(*) as n')->groupBy('articulo_id', 'estado')->get()
            : collect();
        $disponibles  = $unidades->where('estado', EstadoSerie::Disponible)->pluck('n', 'articulo_id');
        $enReparacion = $unidades->where('estado', EstadoSerie::EnReparacion)->pluck('n', 'articulo_id');

        $movimientos = $almacen
            ? MovimientoAlmacen::with(['lineas.articulo', 'curso.formacion', 'almacenOrigen', 'almacenDestino', 'persona'])
                ->where(fn ($q) => $q->where('almacen_origen_id', $almacen->id)->orWhere('almacen_destino_id', $almacen->id))
                ->orderByDesc('fecha')->orderByDesc('id')->limit(10)->get()
            : collect();

        $resumen = [
            'articulos'    => $stock->count(),
            'unidades'     => (int) $stock->sum('cantidad'),
            'disponibles'  => (int) $disponibles->sum(),
            'enReparacion' => (int) $enReparacion->sum(),
        ];

        // Todos los almacenes (también los inactivos) con lo que tienen guardado
        $todos = Almacen::with(['centro', 'responsable'])
            ->withSum('stock as unidades_total', 'cantidad')
            ->orderByDesc('activo')->orderBy('nombre')->get();

        return view('almacen.index', compact(
            'rol', 'nombre', 'almacenes', 'almacen', 'stock', 'disponibles', 'enReparacion', 'movimientos', 'resumen', 'todos'
        ));
    }

    public function crearFormulario()
    {
        [$rol, $nombre] = $this->rolYNombre();

        return view('almacen.formulario', compact('rol', 'nombre') + $this->desplegables());
    }

    public function guardar(Request $request)
    {
        $datos = $this->validarWeb($request);

        $almacen = Almacen::create($datos);

        return redirect()->route('almacen.index', ['almacen_id' => $almacen->id])
            ->with('exito', 'Almacén «' . $almacen->nombre . '» creado.');
    }

    public function editarFormulario($id)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $almacen = Almacen::findOrFail($id);

        return view('almacen.formulario', compact('rol', 'nombre', 'almacen') + $this->desplegables());
    }

    public function actualizar(Request $request, $id)
    {
        $almacen = Almacen::findOrFail($id);

        $datos = $this->validarWeb($request);

        // No se puede desactivar un almacén que todavía guarda material
        if (! $datos['activo'] && $almacen->activo && $this->tieneMaterial($almacen)) {
            return back()->withInput()->withErrors([
                'activo' => 'No se puede desactivar: el almacén todavía tiene stock o equipos. Traspásalos antes a otro almacén.',
            ]);
        }

        $almacen->update($datos);

        return redirect()->route('almacen.index', $almacen->activo ? ['almacen_id' => $almacen->id] : [])
            ->with('exito', 'Almacén «' . $almacen->nombre . '» actualizado.');
    }

    public function eliminar($id)
    {
        $almacen = Almacen::findOrFail($id);

        if ($this->tieneMaterial($almacen)) {
            return back()->withErrors(['almacen' => 'No se puede eliminar «' . $almacen->nombre . '»: todavía tiene stock o equipos.']);
        }

        try {
            Stock::where('almacen_id', $almacen->id)->delete(); // filas a 0
            $almacen->delete();
        } catch (QueryException $e) {
            return back()->withErrors([
                'almacen' => 'No se puede eliminar «' . $almacen->nombre . '»: tiene movimientos o peticiones. Puedes desactivarlo.',
            ]);
        }

        return redirect()->route('almacen.index')->with('exito', 'Almacén eliminado.');
    }

    // ¿Le queda stock o algún equipo con nº de serie?
    private function tieneMaterial(Almacen $almacen): bool
    {
        return $almacen->stock()->where('cantidad', '>', 0)->exists()
            || $almacen->unidades()->where('estado', '!=', EstadoSerie::Baja->value)->exists();
    }

    private function validarWeb(Request $request): array
    {
        $datos = $request->validate($this->reglas(), [
            'required'              => 'Este campo es obligatorio.',
            'max'                   => 'Máximo :max caracteres.',
            'centro_id.exists'      => 'El centro elegido no existe.',
            'responsable_id.exists' => 'La persona elegida no existe.',
        ]);
        $datos['activo'] = $request->boolean('activo');

        return $datos;
    }

    private function desplegables(): array
    {
        $centros = Centro::orderBy('nombre')->pluck('nombre', 'id');

        // Responsable: personal con acceso a la aplicación (logistas primero)
        $responsables = Persona::whereIn('id', DB::table('rol_persona')
                ->join('rol', 'rol.id', '=', 'rol_persona.rol_id')
                ->whereIn('rol.rol', Rol::ROLES_DE_ACCESO)
                ->select('rol_persona.persona_id'))
            ->orderBy('nombre')->get()
            ->mapWithKeys(fn ($p) => [$p->id => trim($p->nombre . ' ' . $p->primer_apellido . ' ' . $p->segundo_apellido)]);

        return compact('centros', 'responsables');
    }


    private function reglas(): array
    {
        return [
            'nombre'         => 'required|string|max:60',
            'direccion'      => 'required|string|max:150',
            'municipio'      => 'required|string|max:45',
            'provincia'      => 'required|string|max:45',
            'centro_id'      => 'nullable|integer|exists:centro,id',
            'responsable_id' => 'nullable|integer|exists:persona,id',
            'activo'         => 'sometimes|boolean',
        ];
    }
}
