<?php

namespace Tests\Feature\Fundae;

use App\Services\ComercialService;
use App\Services\CreditoFormativoService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreaDatosDePrueba;
use Tests\TestCase;

/**
 * Crédito de formación de una empresa:
 *  - 1 a 5 trabajadores: 420 € fijos;
 *  - resto: cuota de FP del año anterior × 100 / 75 / 60 / 50 % según la plantilla, y nunca menos de 420 €;
 *  - nueva creación o centro nuevo: 65 € por trabajador incorporado.
 * Y cuánto queda disponible: total − (consumido o lo imputado en cursos) − presupuestos aceptados.
 */
class CreditoFormativoTest extends TestCase
{
    use CreaDatosDePrueba;

    private CreditoFormativoService $creditos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creditos = app(CreditoFormativoService::class);
    }

    public static function casos(): array
    {
        return [
            '3 trabajadores: fijo'                    => [['plantilla_media' => 3, 'cuota_fp_anterior' => 50000], 420.0],
            '5 trabajadores: fijo'                    => [['plantilla_media' => 5, 'cuota_fp_anterior' => 50000], 420.0],
            '3 trabajadores + 2 incorporaciones'      => [['plantilla_media' => 3, 'nuevas_incorporaciones' => 2], 420.0 + 130.0],
            '6 trabajadores: 100 %'                   => [['plantilla_media' => 6, 'cuota_fp_anterior' => 1000], 1000.0],
            '9 trabajadores: 100 %'                   => [['plantilla_media' => 9, 'cuota_fp_anterior' => 1000], 1000.0],
            '10 trabajadores: 75 %'                   => [['plantilla_media' => 10, 'cuota_fp_anterior' => 10000], 7500.0],
            '49 trabajadores: 75 %'                   => [['plantilla_media' => 49, 'cuota_fp_anterior' => 10000], 7500.0],
            '50 trabajadores: 60 %'                   => [['plantilla_media' => 50, 'cuota_fp_anterior' => 10000], 6000.0],
            '249 trabajadores: 60 %'                  => [['plantilla_media' => 249, 'cuota_fp_anterior' => 10000], 6000.0],
            '250 trabajadores: 50 %'                  => [['plantilla_media' => 250, 'cuota_fp_anterior' => 10000], 5000.0],
            'nunca menos de 420 €'                    => [['plantilla_media' => 20, 'cuota_fp_anterior' => 400], 420.0],
            'mínimo + incorporaciones'                => [['plantilla_media' => 20, 'cuota_fp_anterior' => 400, 'nuevas_incorporaciones' => 1], 485.0],
            'plantilla con decimales se redondea'     => [['plantilla_media' => 9.4, 'cuota_fp_anterior' => 1000], 1000.0],
            'nueva creación: 65 € por incorporación'  => [['nueva_creacion' => 'SI', 'nuevas_incorporaciones' => 10], 650.0],
            'nueva creación: como mínimo 420 €'       => [['nueva_creacion' => 'SI', 'nuevas_incorporaciones' => 2], 420.0],
        ];
    }

    #[DataProvider('casos')]
    public function test_importe_del_credito(array $datos, float $esperado): void
    {
        $this->assertSame($esperado, $this->creditos->calcularImporte($datos));
    }

    public function test_sin_cuota_de_fp_no_se_puede_calcular(): void
    {
        $this->assertNull($this->creditos->calcularImporte(['plantilla_media' => 20]));
    }

    public function test_sin_plantilla_usa_los_trabajadores_de_la_empresa(): void
    {
        $empresa = $this->empresaDePrueba(30);   // 30 trabajadores → 75 %

        $this->assertSame(750.0, $this->creditos->calcularImporte(['empresa_id' => $empresa->id, 'cuota_fp_anterior' => 1000]));
    }

    public function test_disponible_descuenta_lo_consumido(): void
    {
        $empresa = $this->empresaDePrueba(20);
        $this->creditoDePrueba($empresa, 2031, 5000, 1200);

        $c = app(ComercialService::class)->credito($empresa, 2031);

        $this->assertTrue($c['registrado']);
        $this->assertSame(5000.0, $c['total']);
        $this->assertSame(3800.0, $c['disponible']);
    }

    public function test_disponible_descuenta_lo_imputado_en_cursos_si_es_mayor(): void
    {
        $empresa = $this->empresaDePrueba(20);
        $this->creditoDePrueba($empresa, 2031, 5000, 100);
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-01', 'fecha_fin' => '2031-03-10']);
        \DB::table('coste')->insert(['curso_id' => $curso->id, 'empresa_id' => $empresa->id,
            'directos' => 800, 'indirectos' => 100, 'organizacion' => 100, 'salariales' => 0]);

        $c = app(ComercialService::class)->credito($empresa, 2031);

        $this->assertSame(1000.0, $c['en_cursos']);
        $this->assertSame(4000.0, $c['disponible']);   // 5000 − max(100 consumido, 1000 en cursos)
    }

    public function test_un_curso_cancelado_no_gasta_credito(): void
    {
        $empresa = $this->empresaDePrueba(20);
        $this->creditoDePrueba($empresa, 2031, 5000);
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-01', 'fecha_fin' => '2031-03-10', 'cancelado_at' => '2031-02-01 10:00:00']);
        \DB::table('coste')->insert(['curso_id' => $curso->id, 'empresa_id' => $empresa->id,
            'directos' => 800, 'indirectos' => 100, 'organizacion' => 100, 'salariales' => 0]);

        $this->assertSame(5000.0, app(ComercialService::class)->credito($empresa, 2031)['disponible']);
    }

    public function test_sin_credito_registrado(): void
    {
        $c = app(ComercialService::class)->credito($this->empresaDePrueba(20), 2031);

        $this->assertFalse($c['registrado']);
        $this->assertSame(0.0, $c['total']);
    }
}
