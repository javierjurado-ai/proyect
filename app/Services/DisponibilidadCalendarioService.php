<?php

// ============================================================================
//  AÑADIR A App\Services\DisponibilidadService
//
//  1) Estos use arriba del archivo (los que no tenga ya):
//
//      use App\Models\Almacen;
//      use Illuminate\Support\Carbon;
//      use Illuminate\Support\Collection;
//      use Throwable;
//
//  2) La constante y los métodos de abajo dentro de la clase.
//     Usan los métodos que ya tiene el service: articulosDeAlmacen(), cargar(),
//     libres() y reservasDelDia().
// ============================================================================

    // Días que enseña el calendario
    private const DIAS_CALENDARIO = 28;

    /* ------------------------------------------------------------------ */
    /*  Calendario (vista disponibilidad.indice)                            */
    /* ------------------------------------------------------------------ */

    // Datos de la vista: almacenes, almacén elegido, primer día, días y filas por artículo
    public function datosindice(?int $almacenId, ?int $almacenPorDefecto, ?string $desde): array
    {
        $almacenes = Almacen::where('activo', true)->orderBy('nombre')->get();

        // El pedido en la URL; si no, el del responsable; si no, el primero
        $almacen = ($almacenId ? $almacenes->firstWhere('id', $almacenId) : null)
            ?? ($almacenPorDefecto ? $almacenes->firstWhere('id', $almacenPorDefecto) : null)
            ?? $almacenes->first();

        $desde = $this->fechaDesde($desde);
        $dias  = collect(range(0, self::DIAS_CALENDARIO - 1))->map(fn ($i) => $desde->copy()->addDays($i));
        $filas = $almacen ? $this->filasCalendario($almacen->id, $dias) : collect();

        return compact('almacenes', 'almacen', 'desde', 'dias', 'filas');
    }

    // Una fila por artículo con algo que mostrar: existencias, reservas o material que vuelve
    private function filasCalendario(int $almacenId, Collection $dias): Collection
    {
        $articulos = $this->articulosDeAlmacen($almacenId);
        $datos     = $this->cargar($almacenId, $articulos);

        return $articulos->map(function ($a) use ($datos, $dias) {
            $hoy    = $datos['base'][$a->id] ?? 0;
            $celdas = $dias->map(fn ($d) => [
                'libres'   => $this->libres($datos, $a->id, $d),
                'reservas' => $this->reservasDelDia($datos, $a->id, $d),
            ]);

            return [
                'articulo' => $a,
                'hoy'      => $hoy,
                'celdas'   => $celdas,
                'minimo'   => $celdas->min('libres'),
                'activo'   => $hoy > 0 || ! empty($datos['reservas'][$a->id]) || ! empty($datos['vuelven'][$a->id]),
            ];
        })->filter(fn ($f) => $f['activo'])->values();
    }

    // Primer día del calendario: el de ?desde= si es válido, nunca antes de hoy (el pasado no se reserva)
    private function fechaDesde(?string $desde): Carbon
    {
        try {
            $fecha = filled($desde) ? Carbon::parse($desde)->startOfDay() : today();
        } catch (Throwable) {
            $fecha = today();
        }

        return $fecha->max(today());
    }