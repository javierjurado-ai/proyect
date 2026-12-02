<?php

namespace Database\Seeders;

use App\Models\ArticuloSerie;
use App\Models\Empresa;
use App\Models\Enums\EstadoSerie;
use App\Models\Enums\RolEmpresa;
use App\Models\Mantenimiento;
use App\Services\MantenimientoService;
use Database\Seeders\Concerns\AyudasSeeder;
use Database\Seeders\Concerns\PruebasLogistica;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos de prueba de mantenimiento (menú Mantenimiento e historial de cada equipo).
 *
 *   php artisan db:seed --class=MantenimientoSeeder
 *   (o todo junto: php artisan db:seed --class=DatosPruebaLogisticaSeeder)
 *
 * - Revisión periódica: portátiles cada 90 días y proyectores cada 180 (si no tenían).
 *   Los equipos sin revisión reciente salen en "Revisión pendiente".
 * - Dos portátiles revisados hace 30 días (no les toca) y uno reparado en un taller hace 40 días (85 €).
 * - En curso: un portátil reinstalándose (vuelve en 3 días) y otro en un taller externo que se está retrasando.
 * Necesita database/sql/2026_12_01_mantenimiento.sql. Si ya se ejecutó, no hace nada.
 */
class MantenimientoSeeder extends Seeder
{
    use AyudasSeeder, PruebasLogistica;

    public const MARCA = '(prueba)';

    public function run(): void
    {
        if (Mantenimiento::where('descripcion', 'like', '%' . self::MARCA . '%')->exists()) {
            $this->command?->warn('Mantenimiento de prueba: ya estaba creado.');
            return;
        }

        $this->prepararPruebas();
        $this->asegurarUnidades('EQ-PORT', 6, 'PRT-MAN', 'Datos de prueba de mantenimiento');

        DB::table('articulo')->where('codigo', 'EQ-PORT')->whereNull('revision_dias')->update(['revision_dias' => 90]);
        DB::table('articulo')->where('codigo', 'EQ-PROY')->whereNull('revision_dias')->update(['revision_dias' => 180]);

        $servicio = app(MantenimientoService::class);
        $taller = Empresa::conRol(RolEmpresa::Proveedor)->orderBy('id')->first();
        $logista = \Illuminate\Support\Facades\Auth::user()->persona_id;

        $libres = ArticuloSerie::where('articulo_id', $this->articuloId('EQ-PORT'))->where('almacen_id', $this->almacen)
            ->where('estado', EstadoSerie::Disponible->value)->orderBy('numero_serie')->get();

        DB::transaction(function () use ($libres, $servicio, $taller, $logista) {
            // Historial: dos revisiones recientes y una reparación en taller
            foreach ($libres->take(2) as $u) {
                $this->parteCerrado($u, 'REVISION', -30, -30, 'Revisión trimestral ' . self::MARCA, 'Todo correcto', 0, null, $logista);
            }
            $this->parteCerrado($libres[2], 'REPARACION', -45, -40, 'Teclado sin respuesta ' . self::MARCA, 'Cambio de teclado', 85, $taller?->id, $logista);

            // En curso: reinstalación en casa (vuelve en 3 días)
            $servicio->abrir($libres[3], [
                'tipo'           => 'REINSTALACION',
                'descripcion'    => 'Formatear e instalar Office para el próximo curso ' . self::MARCA,
                'fecha_prevista' => $this->fecha(3),
            ]);

            // En curso: en un taller externo, retrasado
            $retrasado = $servicio->abrir($libres[4], [
                'tipo'         => 'REPARACION',
                'descripcion'  => 'No carga la batería ' . self::MARCA,
                'proveedor_id' => $taller?->id,
            ]);
            $retrasado->update(['fecha_inicio' => $this->fecha(-10), 'fecha_prevista' => $this->fecha(-1)]);
        });

        $this->command?->info('Mantenimiento de prueba creado: 2 equipos en curso (uno retrasado), historial y revisiones pendientes.');
    }

    private function parteCerrado(ArticuloSerie $u, string $tipo, int $inicio, int $fin, string $descripcion, string $resultado, float $coste, ?int $taller, int $persona): void
    {
        Mantenimiento::create([
            'articulo_serie_id' => $u->id,
            'tipo'              => $tipo,
            'descripcion'       => $descripcion,
            'fecha_inicio'      => $this->fecha($inicio),
            'fecha_fin'         => $this->fecha($fin),
            'resultado'         => $resultado,
            'coste'             => $coste,
            'proveedor_id'      => $taller,
            'persona_id'        => $persona,
            'cerrado_por'       => $persona,
        ]);
    }
}
