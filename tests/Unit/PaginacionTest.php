<?php

namespace Tests\Unit;

use App\Support\Paginacion;
use Illuminate\Http\Request;
use Tests\TestCase;

/** App\Support\Paginacion: paginar listados que ya están en memoria */
class PaginacionTest extends TestCase
{
    private function conUrl(string $url): void
    {
        $this->app->instance('request', Request::create($url));
    }

    public function test_corta_la_lista_en_paginas_de_10(): void
    {
        $this->conUrl('/listado?page=2');

        $pagina = Paginacion::class::coleccion(range(1, 25));

        $this->assertSame(10, Paginacion::POR_PAGINA);
        $this->assertSame(25, $pagina->total());
        $this->assertSame(3, $pagina->lastPage());
$this->assertSame(range(11, 20), $pagina->items());
    }

    public function test_si_la_pagina_ya_no_existe_muestra_la_ultima(): void
    {
        $this->conUrl('/listado?page=9');

        $pagina = Paginacion::coleccion(range(1, 25));

        $this->assertSame(3, $pagina->currentPage());
        $this->assertSame([21, 22, 23, 24, 25], $pagina->items());
    }

    public function test_los_enlaces_consevan_los_filtros(): void
    {
       $this->conUrl('/listado?buscar=ana&estado=alta&page=1');

       $enlace = Paginacion::coleccion(range(1,25))->url(2);

       $this->assertStringContainsString('buscar=ana',$enlace);
       $this->assertStringContainsString('estado=alta', $enlace);
       $this->assertStringContainsString('page=2', $enlace);
    }

    public function test_dos_tablas_en_la_misma_pagina_no_se_mezclan(): void
    {
        $this->conUrl('/almacen?pagina_stock=2');

        $stock = Paginacion::coleccion(range(1,25), 10, 'pagina_stock');
        $almacenes = Paginacion::coleccion(range(1, 25), 10, 'pagina_almacenes');

        $this->assertSame(2, $stock->currentPage());
        $this->assertSame(1, $almacenes->currentPage());

    }

    public function test_una_lista_vacia_no_falla(): void
    {
        $this->conUrl('/listado?page=3');

        $pagina = Paginacion::coleccion([]);

        $this->assertSame(0, $pagina->total());
        $this->assertFalse($pagina->hasPages());
    }
}