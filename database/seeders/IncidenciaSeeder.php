<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\AyudasSeeder;
use Database\Seeders\Concerns\PruebasLogistica;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Datos de prueba de incidencias en la devolución.
 *
 *   php artisan db:seed --class=IncidenciaSeeder
 *   (o todo junto: php artisan db:seed --class=DatosPruebaLogisticaSeeder)
 *
 * Necesita database/sql/2026_12_01_incidencias.sql y 2026_12_01_mantenimiento.sql
 * (los equipos dañados abren su parte de mantenimiento). Si ya se ejecutó, no hace nada.
 *
 * Tres pedidos en el Almacén central Madrid:
 *   A. Curso con varias empresas, devuelto con 4 incidencias:
 *      portátil dañado (en reparación), portátil perdido (cargo 450 €),
 *      kit EPI dañado sin arreglo (baja, cargo 25 €) y kit EPI incompleto.
 *   B. Curso de una empresa, devuelto: proyector incompleto (en reparación) y un ratón perdido.
 *   C. Servido y SIN devolver, con la devolución atrasada: para probar el formulario a mano.
 */
class IncidenciaSeeder extends Seeder
{
    use AyudasSeeder, PruebasLogistica;

    public const MARCA = 'Datos de prueba de incidencias';

    public function run(): void
    {
        if ($this->yaCreado(self::MARCA)) {
            $this->command?->warn('Incidencias de prueba: ya estaban creadas.');
            return;
        }

        $this->prepararPruebas();
        $cursos = $this->cursosParaPruebas();
        $varias = $cursos->first(fn ($c) => $c->empresas->count() > 1);
        $una = $cursos->first(fn ($c) => $c->empresas->count() === 1);
        if (! $varias || ! $una) {
            throw new RuntimeException('Hacen falta cursos con una y con varias empresas cliente: ejecuta antes CursoSeeder.');
        }

        $this->asegurarUnidades('EQ-PORT', 5, 'PRT-INC', self::MARCA);
        $this->asegurarUnidades('EQ-PROY', 1, 'PRY-INC', self::MARCA);
        $this->asegurarStock('OT-EPI', 6, self::MARCA);
        $this->asegurarStock('EQ-RATON', 2, self::MARCA);

        DB::transaction(function () use ($varias, $una) {
            // A. Varias empresas: 4 incidencias, dos con cargo a empresas distintas
            $empresas = $varias->empresas->pluck('id')->values();
            $a = $this->crearPedido($varias, self::MARCA . ' (A): devuelto con 4 incidencias', -18, -3, ['EQ-PORT' => 3, 'OT-EPI' => 4], -20);
            $this->servir($a, -18, ['transportista' => 'Furgoneta propia']);
            [$port, $epi] = [$this->lineaDe($a, 'EQ-PORT'), $this->lineaDe($a, 'OT-EPI')];
            $u = $this->unidadesServidas($a, 'EQ-PORT');
            $this->devolver($a, -2, [
                ['peticion_producto_id' => $port->id, 'cantidad' => 2],
                ['peticion_producto_id' => $epi->id, 'cantidad' => 4],
            ], [
                ['peticion_producto_id' => $port->id, 'tipo' => 'DANADO', 'articulo_serie_id' => $u[0], 'descripcion' => 'Pantalla rota, se cayó de la mesa'],
                ['peticion_producto_id' => $port->id, 'tipo' => 'PERDIDO', 'articulo_serie_id' => $u[2], 'descripcion' => 'No apareció al recoger el aula',
                    'importe_cargo' => 450, 'empresa_id' => $empresas[0]],
                ['peticion_producto_id' => $epi->id, 'tipo' => 'DANADO', 'cantidad' => 1, 'baja' => true, 'descripcion' => 'Casco agrietado',
                    'importe_cargo' => 25, 'empresa_id' => $empresas[1]],
                ['peticion_producto_id' => $epi->id, 'tipo' => 'INCOMPLETO', 'cantidad' => 1, 'descripcion' => 'Faltan las gafas'],
            ]);

            // B. Una empresa: proyector incompleto (a reparación) y un ratón perdido sin cargo
            $b = $this->crearPedido($una, self::MARCA . ' (B): proyector a reparar y ratón perdido', -14, -1, ['EQ-PROY' => 1, 'EQ-RATON' => 2], -15);
            $this->servir($b, -14);
            [$proy, $raton] = [$this->lineaDe($b, 'EQ-PROY'), $this->lineaDe($b, 'EQ-RATON')];
            $this->devolver($b, -1, [
                ['peticion_producto_id' => $proy->id, 'cantidad' => 1],
                ['peticion_producto_id' => $raton->id, 'cantidad' => 1],
            ], [
                ['peticion_producto_id' => $proy->id, 'tipo' => 'INCOMPLETO', 'articulo_serie_id' => $this->unidadesServidas($b, 'EQ-PROY')[0],
                    'descripcion' => 'Falta el mando a distancia'],
                ['peticion_producto_id' => $raton->id, 'tipo' => 'PERDIDO', 'cantidad' => 1],
            ]);

            // C. Servido y sin devolver (atrasado): para declarar incidencias desde la pantalla
            $c = $this->crearPedido($varias, self::MARCA . ' (C): sin devolver, prueba aquí el formulario', -9, -2, ['EQ-PORT' => 2, 'OT-EPI' => 2], -10);
            $this->servir($c, -9);
        });

        $this->command?->info('Incidencias de prueba creadas (pedidos A, B y C).');
    }
}
