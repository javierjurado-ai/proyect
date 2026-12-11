<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\Almacen;
use App\Models\ArticuloSerie;
use App\Models\Centro;
use App\Models\Enums\EstadoSerie;
use App\Models\MovimientoAlmacen;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Stock;
use Illuminate\Support\Facades\DB;

/**
 * Alta, edición, baja y ficha de los almacenes
 * (los movimientos de material están en AlmacenService; el catálogo de artículos, en ArticuloController).
 *
 * Las reglas de negocio que impiden una acción se lanzan como DomainException.
 * Si la BD lo impide (claves foráneas), eliminar() deja pasar la QueryException.
 */
class AlmacenGestionService
{
    /* ------------------------------------------------------------------ */
    /*  Ficha y listado                                                    */
    /* ------------------------------------------------------------------ */

    /**
     * Datos de la vista almacen.indice (menos rol y nombre).
     * $porDefecto: función que devuelve el almacén a mostrar si no se ha elegido uno válido.
     */
    public function datosindice(int $almacenId, callable $porDefecto): array
    {
        // Para el selector, solo los activos; en la tabla de abajo salen todos
        $almacenes = Almacen::where('activo', true)->orderBy('nombre')->get();
        $almacen = $almacenes->firstWhere('id', $almacenId) ?? $porDefecto();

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
        $disponibles = $unidades->where('estado', EstadoSerie::Disponible)->pluck('n', 'articulo_id');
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
            ->orderByDesc('activo')->orderBy('nombre')
            ->paginate(Paginacion::POR_PAGINA, ['*'], 'pagina_almacenes')->withQueryString();

        // El resumen ya se ha calculado con todo el stock; la tabla va por páginas
        $stock = Paginacion::coleccion($stock, Paginacion::POR_PAGINA, 'pagina_stock');

        return compact('almacenes', 'almacen', 'stock', 'disponibles', 'enReparacion', 'movimientos', 'resumen', 'todos');
    }

    // Desplegables del formulario de almacén
    public function desplegables(): array
    {
        $centros = Centro::orderBy('nombre')->pluck('nombre', 'id');

        // Responsable: personal con acceso a la aplicación
        $responsables = Persona::whereIn('id', DB::table('rol_persona')
                ->join('rol', 'rol.id', '=', 'rol_persona.rol_id')
                ->whereIn('rol.rol', Rol::ROLES_DE_ACCESO)
                ->select('rol_persona.persona_id'))
            ->orderBy('nombre')->get()
            ->mapWithKeys(fn ($p) => [$p->id => trim($p->nombre . ' ' . $p->primer_apellido . ' ' . $p->segundo_apellido)]);

        return compact('centros', 'responsables');
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    public function crear(array $datos): Almacen
    {
        return Almacen::create($datos);
    }

    // Lanza DomainException si se intenta desactivar un almacén que todavía guarda material
    public function actualizar(Almacen $almacen, array $datos): void
    {
        if (! $datos['activo'] && $almacen->activo && $this->tieneMaterial($almacen)) {
            throw new \DomainException(
                'No se puede desactivar: el almacén todavía tiene stock o equipos. Traspásalos antes a otro almacén.'
            );
        }

        $almacen->update($datos);
    }

    // Lanza DomainException si tiene material (y QueryException si la BD lo impide:
    // movimientos o peticiones asociados)
    public function eliminar(Almacen $almacen): void
    {
        if ($this->tieneMaterial($almacen)) {
            throw new \DomainException("No se puede eliminar «{$almacen->nombre}»: todavía tiene stock o equipos.");
        }

        DB::transaction(function () use ($almacen) {
            Stock::where('almacen_id', $almacen->id)->delete(); // filas a 0
            $almacen->delete();
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // ¿Le queda stock o algún equipo con nº de serie?
    private function tieneMaterial(Almacen $almacen): bool
    {
        return $almacen->stock()->where('cantidad', '>', 0)->exists()
            || $almacen->unidades()->where('estado', '!=', EstadoSerie::Baja->value)->exists();
    }
}