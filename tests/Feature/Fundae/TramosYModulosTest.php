<?php

namespace Tests\Feature\Fundae;

use App\Services\ComercialService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Parámetros de FUNDAE (config/fundae.php) tal como los aplica la aplicación:
 * módulos económicos, cofinanciación privada y límite de costes de organización por plantilla.
 *
 * Si FUNDAE cambia algún importe o tramo, se cambia config/fundae.php y estos tests con él.
 */
class TramosYModulosTest extends TestCase
{
    private ComercialService $comercial;

    protected function setUp(): void
    {
        parent::setUp();
        $this->comercial = app(ComercialService::class);
    }

    public function test_modulo_economico_por_participante_y_hora(): void
    {
        $this->assertSame(9.0, $this->comercial->modulo('PRESENCIAL', 'BASICO'));
        $this->assertSame(13.0, $this->comercial->modulo('PRESENCIAL', 'SUPERIOR'));
        $this->assertSame(7.5, $this->comercial->modulo('TELEFORMACION', 'BASICO'));
        $this->assertSame(7.5, $this->comercial->modulo('TELEFORMACION', 'SUPERIOR'));
        // Sin nivel: básico
        $this->assertSame(9.0, $this->comercial->modulo('PRESENCIAL', null));
    }

    public function test_maximo_por_modulos_presencial_y_teleformacion(): void
    {
        // 10 alumnos × 20 h × 9 €
        $this->assertSame(1800.0, $this->comercial->maximoModulos(10, 20, 'PRESENCIAL', 'BASICO'));
        // 10 alumnos × 20 h × 13 €
        $this->assertSame(2600.0, $this->comercial->maximoModulos(10, 20, 'PRESENCIAL', 'SUPERIOR'));
        // 4 alumnos × 30 h × 7,50 €
        $this->assertSame(900.0, $this->comercial->maximoModulos(4, 30, 'TELEFORMACION', 'BASICO'));
        $this->assertSame(0.0, $this->comercial->maximoModulos(0, 30, 'PRESENCIAL', 'BASICO'));
    }

    public function test_maximo_por_modulos_mixta_separa_presencial_y_teleformacion(): void
    {
        // 20 h, de ellas 8 de teleformación: 12 × 9 + 8 × 7,50 = 168 € por alumno → × 5 alumnos
        $this->assertSame(840.0, $this->comercial->maximoModulos(5, 20, 'MIXTA', 'BASICO', 8));
        // Las horas de teleformación nunca pasan de las totales
        $this->assertSame(5 * 20 * 7.5, $this->comercial->maximoModulos(5, 20, 'MIXTA', 'BASICO', 50));
    }

    public static function cofinanciacion(): array
    {
        return [
            '1 trabajador'    => [1, 0.0],
            '5 trabajadores'  => [5, 0.0],
            '6 trabajadores'  => [6, 5.0],
            '9 trabajadores'  => [9, 5.0],
            '10 trabajadores' => [10, 10.0],
            '49 trabajadores' => [49, 10.0],
            '50 trabajadores' => [50, 20.0],
            '249 trabajadores'=> [249, 20.0],
            '250 trabajadores'=> [250, 40.0],
            '5000 trabajadores'=> [5000, 40.0],
        ];
    }

    #[DataProvider('cofinanciacion')]
    public function test_cofinanciacion_privada_minima_por_plantilla(int $trabajadores, float $pct): void
    {
        $this->assertSame($pct, $this->comercial->cofinanciacionPct($trabajadores));
    }

    public function test_sin_plantilla_no_se_sabe_la_cofinanciacion(): void
    {
        $this->assertNull($this->comercial->cofinanciacionPct(null));
    }

    public static function organizacion(): array
    {
        return [
            '1 trabajador'    => [1, 20.0],
            '5 trabajadores'  => [5, 20.0],
            '6 trabajadores'  => [6, 15.0],
            '9 trabajadores'  => [9, 15.0],
            '10 trabajadores' => [10, 10.0],
            '300 trabajadores'=> [300, 10.0],
            'sin plantilla'   => [null, 10.0],   // si no se sabe, el más restrictivo
        ];
    }

    #[DataProvider('organizacion')]
    public function test_limite_de_costes_de_organizacion_por_plantilla(?int $trabajadores, float $pct): void
    {
        $this->assertSame($pct, $this->comercial->organizacionMaximaPct($trabajadores));
    }

    public function test_reparto_por_defecto_suma_el_total_y_respeta_los_limites(): void
    {
        foreach ([[1000, 5], [1000, 20], [1234.56, 300], [999.99, null]] as [$total, $trabajadores]) {
            $d = $this->comercial->desglosePorDefecto($total, $trabajadores);

            $this->assertEqualsWithDelta($total, $d['directos'] + $d['indirectos'] + $d['organizacion'], 0.001, "El reparto de $total no suma el total");
            $this->assertLessThanOrEqual($total * 0.10 + 0.005, $d['indirectos'], 'Los indirectos no pueden pasar del 10 %');
            $this->assertLessThanOrEqual(
                $total * $this->comercial->organizacionMaximaPct($trabajadores) / 100 + 0.005,
                $d['organizacion'],
                'La organización no puede pasar del límite de la plantilla'
            );
        }
    }
}
