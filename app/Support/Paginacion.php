<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

/**
 * Pagina un listado que ya está en memoria (una Collection que se ha filtrado o agrupado en PHP),
 * con los mismos enlaces que un ->paginate() de Eloquent y conservando los filtros de la URL.
 *
 * Uso: $filas = Paginacion::coleccion($filas);            // 10 por página, parámetro ?page=
 *      $filas = Paginacion::coleccion($filas, 20, 'pag_b'); // otra tabla en la misma página
 */
class Paginacion
{
    public const POR_PAGINA = 10;

    public static function coleccion(iterable $elementos, int $porPagina = self::POR_PAGINA, string $parametro = 'page'): LengthAwarePaginator
    {
        $elementos = $elementos instanceof Collection ? $elementos->values() : collect($elementos)->values();
        $pagina = max(1, Paginator::resolveCurrentPage($parametro));

        // Si la página pedida ya no existe (p. ej. tras filtrar), se muestra la última
        $ultima = max(1, (int) ceil($elementos->count() / $porPagina));
        $pagina = min($pagina, $ultima);

        return new LengthAwarePaginator(
            $elementos->forPage($pagina, $porPagina)->values(),
            $elementos->count(),
            $porPagina,
            $pagina,
            [
                'path' => Paginator::resolveCurrentPath(),
                'query' => request()->except($parametro),
                'pageName' => $parametro,
            ]
        );
    }
}
