<?php

namespace App\Services;

use App\Models\Almacen;
use App\Models\Articulo;
use App\Models\Curso;
use App\Models\Enums\LOPD;
use App\Models\PeticionesLogistica;
use App\Models\Stock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pedido de material que hace el coordinador desde su curso.
 *
 * El carrito es un pedido del curso sin enviar (estado NULL). Al enviarlo pasa a PENDIENTE
 * con almacén y fechas, y logística ya puede servirlo, cobrar el alquiler y reservar el material.
 */
class PedidoCursoService
{
    public function __construct(private DisponibilidadService $disponibilidad) {}

    public function carrito(Curso $curso): ?PeticionesLogistica
    {
        return PeticionesLogistica::with('peticionProductos.articulo')
            ->where('curso_id', $curso->id)->whereNull('estado')->latest('id')->first();
    }

    // Almacén del centro del curso; si no hay, el primero activo
    public function almacenPorDefecto(Curso $curso): ?Almacen
    {
        return Almacen::where('activo', true)->where('centro_id', $curso->centro_id)->orderBy('id')->first()
            ?? Almacen::where('activo', true)->orderBy('id')->first();
    }

    // Fechas por defecto del pedido: las del curso (o desde hoy, si ya empezó)
    public function fechasPorDefecto(Curso $curso): array
    {
        $inicio = $curso->fecha_inicio ? $curso->fecha_inicio->copy()->max(today()) : today();
        $fin = $curso->fecha_fin && $curso->fecha_fin->gte($inicio) ? $curso->fecha_fin->copy() : $inicio->copy();

        return [$inicio, $fin];
    }

    /**
     * Cuántos hay de cada artículo para esas fechas en el almacén.
     * Retornables: mínimo de libres en el periodo (contando reservas de otros pedidos).
     * Fungibles: lo que hay en el almacén ahora.
     * [articulo_id => int]
     */
    public function libres(int $almacenId, Collection $articulos, Carbon $desde, Carbon $hasta, ?int $excluir = null): array
    {
        $retornables = $articulos->filter(fn ($a) => $a->retornable === LOPD::Si);
        $datos = $retornables->isNotEmpty() ? $this->disponibilidad->cargar($almacenId, $retornables) : null;
        $stock = Stock::where('almacen_id', $almacenId)->whereIn('articulo_id', $articulos->pluck('id'))->pluck('cantidad', 'articulo_id');
        $desde = $desde->copy()->max(today());

        $libres = [];
        foreach ($articulos as $a) {
            if ($a->retornable === LOPD::Si) {
                $minimo = PHP_INT_MAX;
                for ($d = $desde->copy(); $d->lte($hasta->copy()->max($desde)); $d->addDay()) {
                    $minimo = min($minimo, $this->disponibilidad->libres($datos, $a->id, $d, $excluir));
                }
                $libres[$a->id] = $minimo === PHP_INT_MAX ? 0 : $minimo;
            } else {
                $libres[$a->id] = (int) ($stock[$a->id] ?? 0);
            }
        }

        return $libres;
    }

    // Catálogo para el coordinador: activos, primero lo que se devuelve
    public function catalogo(): Collection
    {
        return Articulo::where('activo', true)->orderByRaw("CASE WHEN retornable = 'SI' THEN 0 ELSE 1 END")->orderBy('nombre')->get();
    }
}
