<?php

namespace Database\Seeders;

use App\Models\PeticionesLogistica;
use App\Services\DisponibilidadService;
use Database\Seeders\Concerns\AyudasSeeder;
use Database\Seeders\Concerns\PruebasLogistica;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Datos de prueba de reservas por fechas (menú Disponibilidad y aviso en la ficha del pedido).
 *
 *   php artisan db:seed --class=ReservasSeeder
 *   (o todo junto: php artisan db:seed --class=DatosPruebaLogisticaSeeder)
 *
 * Pedidos pendientes en el Almacén central Madrid, con fechas desde hoy, pensados para que:
 *   R0  Servido: 1 portátil fuera que vuelve dentro de 8 días (libera material a partir de ahí).
 *   R1  Los portátiles que quedan libres del día +6 al +11 ┐ se solapan del +9 al +11:
 *   R2  2 portátiles del día +9 al +15                    ┘ a los dos les faltan portátiles.
 *   R3  Los portátiles libres del día +18 al +22: no coincide con nadie, llega justo.
 *   R4  Un proyector más de los libres, del +4 al +8: falta 1 aunque no choque con nadie.
 *   R5  Los kits EPI libres del +7 al +13, menos 1 ┐ se solapan del +11 al +13:
 *   R6  4 kits EPI del +11 al +16                  ┘ entre los dos piden 3 más de los que hay.
 * Las cantidades se calculan con lo que ya hubiera reservado, así los conflictos son solo estos.
 *   R7  Material fungible (cuadernos): no se reserva por fechas, nunca avisa.
 * Si ya se ejecutó, no hace nada.
 */
class ReservasSeeder extends Seeder
{
    use AyudasSeeder, PruebasLogistica;

    public const MARCA = 'Datos de prueba de reservas';

    // Mínimo de libres entre dos días (desde hoy), con el mismo cálculo que la pantalla
    private function libresMinimos(string $codigo, int $desde, int $hasta): int
    {
        $disponibilidad = app(DisponibilidadService::class);
        $articulo = \App\Models\Articulo::where('codigo', $codigo)->firstOrFail();
        $datos = $disponibilidad->cargar($this->almacen, collect([$articulo]));

        return collect(range($desde, $hasta))
            ->map(fn ($d) => $disponibilidad->libres($datos, $articulo->id, today()->addDays($d)))
            ->min();
    }

    public function run(): void
    {
        if ($this->yaCreado(self::MARCA)) {
            $this->command?->warn('Reservas de prueba: ya estaban creadas.');
            return;
        }

        $this->prepararPruebas();
        $cursos = $this->cursosParaPruebas()->values();
        if ($cursos->count() < 3) {
            throw new RuntimeException('Hacen falta al menos 3 cursos con empresas cliente: ejecuta antes CursoSeeder.');
        }
        [$c1, $c2, $c3] = [$cursos[0], $cursos[1], $cursos[2]];

        $this->asegurarUnidades('EQ-PORT', 4, 'PRT-RES', self::MARCA);
        $this->asegurarUnidades('EQ-PROY', 1, 'PRY-RES', self::MARCA);
        $this->asegurarStock('OT-EPI', 6, self::MARCA);

        $creados = DB::transaction(function () use ($c1, $c2, $c3) {
            $m = self::MARCA;

            // R0: sale 1 portátil y vuelve el día +8
            $r0 = $this->crearPedido($c3, "$m (R0): fuera, vuelve en 8 días", 0, 8, ['EQ-PORT' => 1], -1);
            $this->servir($r0, 0);

            // Cada uno pide lo que queda libre en sus fechas (contando los pedidos que ya hubiera),
            // así los únicos conflictos son los que se provocan aquí
            $r1 = $this->crearPedido($c1, "$m (R1): solo cabría, pero choca con R2", 6, 11, ['EQ-PORT' => max(1, $this->libresMinimos('EQ-PORT', 6, 11))]);
            $r2 = $this->crearPedido($c2, "$m (R2): choca con R1", 9, 15, ['EQ-PORT' => 2]);
            $r3 = $this->crearPedido($c3, "$m (R3): no coincide con nadie, llega", 18, 22, ['EQ-PORT' => max(1, $this->libresMinimos('EQ-PORT', 18, 22))]);
            $r4 = $this->crearPedido($c1, "$m (R4): piden un proyector más de los que hay", 4, 8, ['EQ-PROY' => max(0, $this->libresMinimos('EQ-PROY', 4, 8)) + 1]);
            $r5 = $this->crearPedido($c2, "$m (R5): solo cabría, pero choca con R6", 7, 13, ['OT-EPI' => max(1, $this->libresMinimos('OT-EPI', 7, 13) - 1)]);
            $r6 = $this->crearPedido($c3, "$m (R6): choca con R5", 11, 16, ['OT-EPI' => 4]);
            $r7 = $this->crearPedido($c1, "$m (R7): fungible, no se reserva", 6, 11, ['FU-CUAD' => 500]);

            return [$r0, $r1, $r2, $r3, $r4, $r5, $r6, $r7];
        });

        // Resumen con el mismo cálculo que la pantalla
        $disponibilidad = app(DisponibilidadService::class);
        foreach ($creados as $p) {
            $p = PeticionesLogistica::with('peticionProductos.articulo', 'curso')->find($p->id);
            $falta = array_sum(array_column($disponibilidad->comprobar($p), 'falta'));
            $estado = $p->estado->value === 'PENDIENTE' ? ($falta ? "faltan $falta" : 'llega') : strtolower($p->estado->value);
            $this->command?->line(sprintf('  #%d %s → %s', $p->id, str_replace(self::MARCA . ' ', '', $p->observaciones), $estado));
        }
        $this->command?->info('Reservas de prueba creadas: mira el menú Disponibilidad y la lista de Pedidos.');
    }
}
