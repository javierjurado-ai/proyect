<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\Almacen;
use App\Models\Articulo;
use App\Models\ArticuloSerie;
use App\Models\Enums\EstadoSerie;
use App\Models\Enums\LOPD;
use App\Models\Mantenimiento;
use App\Models\PeticionesLogistica;
use App\Models\Stock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Disponibilidad del material por fechas (reservas).
 *
 * No hay tabla de reservas: un pedido de curso PENDIENTE / EN_PROCESO reserva lo que le falta
 * por servir desde que se necesita hasta la devolución prevista (o las fechas del curso).
 *
 * Libres de un artículo en un almacén un día D:
 *     lo que hay ahora en el almacén (con nº de serie: unidades DISPONIBLES)
 *   + lo que está fuera y vuelve antes de D (devolución prevista de hoy en adelante; lo atrasado no cuenta)
 *   + lo que está en mantenimiento y tiene prevista su vuelta antes de D
 *   − lo que reservan los pedidos pendientes activos el día D
 *
 * Solo material que se devuelve: lo fungible se gasta y no se reserva por fechas.
 */
class DisponibilidadService
{
    // [inicio, fin] del pedido: fechas del pedido o, si faltan, las del curso
    public function periodo(PeticionesLogistica $p): array
    {
        $inicio = ($p->fecha_necesaria ?? $p->curso?->fecha_inicio ?? $p->fecha)?->copy()->startOfDay() ?? today();
        $fin = ($p->fecha_devolucion_prevista ?? $p->curso?->fecha_fin ?? $inicio)->copy()->startOfDay();

        return [$inicio, $fin->lt($inicio) ? $inicio->copy() : $fin];
    }

    /**
     * Carga de una vez lo necesario para calcular un almacén y unos artículos.
     * ['base' => [art => n], 'vuelven' => [art => [[fecha, n, pedido]]], 'reservas' => [art => [[inicio, fin, n, pedido]]]]
     */
    public function cargar(int $almacenId, Collection $articulos): array
    {
        $ids = $articulos->pluck('id')->all();
        $conSerie = $articulos->filter(fn($a) => $a->controla_serie === LOPD::Si)->pluck('id')->all();

        $stock = Stock::where('almacen_id', $almacenId)->whereIn('articulo_id', $ids)->pluck('cantidad', 'articulo_id');
        $unidades = ArticuloSerie::where('almacen_id', $almacenId)->whereIn('articulo_id', $conSerie)
            ->where('estado', EstadoSerie::Disponible->value)
            ->selectRaw('articulo_id, COUNT(*) AS n')->groupBy('articulo_id')->pluck('n', 'articulo_id');

        $base = [];
        foreach ($ids as $id) {
            $base[$id] = in_array($id, $conSerie, true) ? (int) ($unidades[$id] ?? 0) : (int) ($stock[$id] ?? 0);
        }

        $pedidos = PeticionesLogistica::with(['curso.formacion', 'peticionProductos' => fn($q) => $q->whereIn('articulo_id', $ids)])
            ->where('almacen_id', $almacenId)
            ->whereNull('almacen_destino_id')
            ->whereNotNull('curso_id')
            ->whereIn('estado', ['PENDIENTE', 'EN_PROCESO', 'ENTREGADA'])
            ->whereHas('peticionProductos', fn($q) => $q->whereIn('articulo_id', $ids))
            ->get();

        $hoy = today();
        $vuelven = [];
        $reservas = [];

        foreach ($pedidos as $p) {
            [$inicio, $fin] = $this->periodo($p);

            foreach ($p->peticionProductos as $l) {
                // Fuera: vuelve el día de la devolución prevista (si no está atrasada)
                $fuera = $l->pendiente_devolucion;
                if ($fuera > 0 && $p->fecha_devolucion_prevista && $p->fecha_devolucion_prevista->gte($hoy)) {
                    $vuelven[$l->articulo_id][] = [$p->fecha_devolucion_prevista->copy()->startOfDay(), $fuera, $p];
                }

                // Por servir: reserva su periodo
                $falta = $l->cantidad - $l->cantidad_servida;
                if ($falta > 0 && in_array($p->estado->value, ['PENDIENTE', 'EN_PROCESO'], true) && $fin->gte($hoy)) {
                    $reservas[$l->articulo_id][] = [$inicio, $fin, $falta, $p];
                }
            }
        }

        // En mantenimiento con fecha prevista: vuelve a estar libre ese día
        $enTaller = Mantenimiento::with('unidad')->whereNull('fecha_fin')->whereDate('fecha_prevista', '>=', $hoy)
            ->whereHas('unidad', fn($q) => $q->where('almacen_id', $almacenId)->whereIn('articulo_id', $conSerie)
                ->where('estado', EstadoSerie::EnReparacion->value))
            ->get();
        foreach ($enTaller as $m) {
            $vuelven[$m->unidad->articulo_id][] = [$m->fecha_prevista->copy()->startOfDay(), 1, null];
        }

        return compact('base', 'vuelven', 'reservas');
    }

    // Libres de un día (sin contar el pedido $excluir)
    public function libres(array $datos, int $articuloId, Carbon $dia, ?int $excluir = null): int
    {
        $libres = $datos['base'][$articuloId] ?? 0;

        foreach ($datos['vuelven'][$articuloId] ?? [] as [$fecha, $n]) {
            if ($fecha->lt($dia)) {
                $libres += $n;
            }
        }
        foreach ($datos['reservas'][$articuloId] ?? [] as [$inicio, $fin, $n, $p]) {
            if ($p->id !== $excluir && $inicio->lte($dia) && $fin->gte($dia)) {
                $libres -= $n;
            }
        }

        return $libres;
    }

    // Pedidos que reservan el artículo ese día (para explicar un conflicto)
    public function reservasDelDia(array $datos, int $articuloId, Carbon $dia, ?int $excluir = null): Collection
    {
        return collect($datos['reservas'][$articuloId] ?? [])
            ->filter(fn($r) => $r[3]->id !== $excluir && $r[0]->lte($dia) && $r[1]->gte($dia))
            ->map(fn($r) => ['pedido' => $r[3], 'cantidad' => $r[2], 'desde' => $r[0], 'hasta' => $r[1]])
            ->values();
    }

    /**
     * ¿Llega el material para las fechas de un pedido pendiente?
     * [peticion_producto_id => ['necesita', 'libres' (mínimo del periodo), 'dia', 'falta', 'conflictos']]
     * Vacío si el pedido no está pendiente o su periodo ya pasó.
     */
    public function comprobar(PeticionesLogistica $p, ?array $datos = null): array
    {
        if ($p->esTraspaso() || ! $p->almacen_id || ! in_array($p->estado->value, ['PENDIENTE', 'EN_PROCESO'], true)) {
            return [];
        }

        $p->loadMissing('peticionProductos.articulo', 'curso');
        [$inicio, $fin] = $this->periodo($p);
        $desde = $inicio->max(today());
        if ($fin->lt($desde)) {
            return [];
        }

        $lineas = $p->peticionProductos->filter(fn($l) => $l->articulo?->retornable === LOPD::Si && $l->cantidad > $l->cantidad_servida);
        if ($lineas->isEmpty()) {
            return [];
        }

        $datos ??= $this->cargar($p->almacen_id, $lineas->pluck('articulo')->unique('id'));
        $resultado = [];

        foreach ($lineas as $l) {
            $necesita = $l->cantidad - $l->cantidad_servida;
            $minimo = PHP_INT_MAX;
            $diaMinimo = $desde->copy();

            for ($d = $desde->copy(); $d->lte($fin); $d->addDay()) {
                $libres = $this->libres($datos, $l->articulo_id, $d, $p->id);
                if ($libres < $minimo) {
                    [$minimo, $diaMinimo] = [$libres, $d->copy()];
                }
            }

            $falta = max(0, $necesita - max(0, $minimo));
            $resultado[$l->id] = [
                'necesita'   => $necesita,
                'libres'     => $minimo,
                'dia'        => $diaMinimo,
                'falta'      => $falta,
                'conflictos' => $falta > 0 ? $this->reservasDelDia($datos, $l->articulo_id, $diaMinimo, $p->id) : collect(),
            ];
        }

        return $resultado;
    }

    // Artículos que se reservan por fechas en un almacén (retornables y activos con algo de stock o reservas)
    public function articulosDeAlmacen(int $almacenId): Collection
    {
        return Articulo::where('activo', true)->where('retornable', LOPD::Si->value)->orderBy('nombre')->get();
    }

    /**
     * Datos de la vista disponibilidad.indice: un calendario de 4 semanas por artículo.
     * filas: [['articulo', 'hoy' (libres hoy), 'celdas' => [['libres', 'reservas']], 'minimo' (el peor día)]]
     */
    public function datosindice(?int $almacenId, ?int $almacenPorDefecto, ?string $desde, int $dias = 28): array
    {
        $almacenes = Almacen::where('activo', true)->orderBy('nombre')->get();
        $almacen = $almacenes->firstWhere('id', $almacenId ?? $almacenPorDefecto) ?? $almacenes->first();

        // No se puede mirar hacia atrás: las reservas pasadas ya no cuentan
        $inicio = $desde ? Carbon::parse($desde)->startOfDay()->max(today()) : today();
        $fechas = collect(range(0, $dias - 1))->map(fn ($i) => $inicio->copy()->addDays($i));

        $filas = collect();
        if ($almacen) {
            $articulos = $this->articulosDeAlmacen($almacen->id);
            $datos = $this->cargar($almacen->id, $articulos);

            foreach ($articulos as $a) {
                $celdas = $fechas->map(fn ($dia) => [
                    'libres'   => $this->libres($datos, $a->id, $dia),
                    'reservas' => $this->reservasDelDia($datos, $a->id, $dia),
                ])->all();
                $hayAlgo = ($datos['base'][$a->id] ?? 0) > 0 || ! empty($datos['vuelven'][$a->id]) || ! empty($datos['reservas'][$a->id]);

                if ($hayAlgo) {   // fuera los artículos sin stock ni movimiento en este almacén
                    $filas->push([
                        'articulo' => $a,
                        'hoy'      => $this->libres($datos, $a->id, today()),
                        'celdas'   => $celdas,
                        'minimo'   => min(array_column($celdas, 'libres')),
                    ]);
                }
            }
        }

        // Los artículos que se quedan cortos se cuentan con todos; la tabla va por páginas
        $conFalta = $filas->filter(fn ($f) => $f['minimo'] < 0)->count();
        $filas    = Paginacion::coleccion($filas);

        return ['almacenes' => $almacenes, 'almacen' => $almacen, 'desde' => $inicio, 'dias' => $fechas, 'filas' => $filas, 'conFalta' => $conFalta];
    }
}