<?php

// ============================================================================
//  AÑADIR A App\Services\IncidenciaService
//
//  1) Este use arriba del archivo (si no lo tiene ya):
//
//      use App\Models\Incidencia;
//
//  2) Los métodos de abajo dentro de la clase. No cambian nada de lo que ya tiene
//     (resolver() y el resto siguen igual).
// ============================================================================

    /* ------------------------------------------------------------------ */
    /*  Listado (vista incidencias.indice)                                  */
    /* ------------------------------------------------------------------ */

    // Datos de la vista ($filtro ya validado: reparacion|cargos|todas). Como mucho 200 incidencias.
    public function datosindice(string $filtro): array
    {
        $incidencias = Incidencia::query()
            ->with(['articulo', 'unidad', 'empresa', 'persona', 'peticionLogistica.curso.formacion', 'lineasFactura.factura.serie'])
            ->when($filtro === 'reparacion', fn ($q) => $q->whereNull('resuelta_at'))
            ->when($filtro === 'cargos', fn ($q) => $this->cargosSinFacturar($q))
            ->orderByDesc('fecha')
            ->limit(200)
            ->get();

        $pestanas = [
            'reparacion' => ['En reparación', Incidencia::whereNull('resuelta_at')->count()],
            'cargos'     => ['Cargos sin facturar', $this->cargosSinFacturar(Incidencia::query())->count()],
            'todas'      => ['Todas', Incidencia::count()],
        ];

        return compact('incidencias', 'filtro', 'pestanas');
    }

    // Incidencias con cargo que ninguna línea de factura cobra todavía
    private function cargosSinFacturar($q)
    {
        return $q->where('importe_cargo', '>', 0)->whereDoesntHave('lineasFactura');
    }