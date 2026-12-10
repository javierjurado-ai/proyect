<?php

namespace Tests\Feature\Fundae;

use App\Services\BonificacionService;
use Tests\Concerns\CreaDatosDePrueba;
use Tests\TestCase;

/**
 * Cuánto se puede bonificar una empresa en un curso. Lo bonificable es el menor de:
 *  - el coste declarable (indirectos ≤ 10 % y organización ≤ su % según plantilla),
 *  - el máximo por módulos (alumnos × horas × módulo),
 *  - lo que permite la cofinanciación privada,
 *  - el crédito disponible de la empresa.
 */
class BonificacionTest extends TestCase
{
    use CreaDatosDePrueba;

    private BonificacionService $bonificacion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bonificacion = app(BonificacionService::class);
    }

    /** Curso presencial básico de 2031 con $alumnos alumnos de una empresa de $trabajadores trabajadores */
    private function escenario(int $horas, int $alumnos, ?int $trabajadores = 20, array $curso = []): array
    {
        $empresa = $this->empresaDePrueba($trabajadores);
        $c = $this->cursoDePrueba($curso + ['fecha_inicio' => '2031-03-02', 'fecha_fin' => '2031-03-20', 'horas_presenciales' => $horas]);
        $this->alumnosDePrueba($c, $empresa, $alumnos);

        return [$c, $empresa];
    }

    public function test_limitado_por_modulos(): void
    {
        [$curso, $empresa] = $this->escenario(horas: 10, alumnos: 4);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 100, 'organizacion' => 100]);

        $this->assertSame(1000.0, $r['coste']);
        $this->assertSame(360.0, $r['maximo_modulos']);       // 4 alumnos × 10 h × 9 €
        $this->assertSame(360.0, $r['bonificable']);
        $this->assertContains('modulos', $r['limitado_por']);
        $this->assertSame(640.0, $r['a_cargo_empresa']);
    }

    public function test_limitado_por_cofinanciacion(): void
    {
        // 20 trabajadores → la empresa paga al menos el 10 %
        [$curso, $empresa] = $this->escenario(horas: 100, alumnos: 4);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 100, 'organizacion' => 100]);

        $this->assertSame(10.0, $r['cofinanciacion']);
        $this->assertSame(900.0, $r['tope_cofinanciacion']);
        $this->assertSame(900.0, $r['bonificable']);
        $this->assertContains('cofinanciacion', $r['limitado_por']);
    }

    public function test_los_salariales_cuentan_para_la_cofinanciacion(): void
    {
        [$curso, $empresa] = $this->escenario(horas: 100, alumnos: 4);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 100, 'organizacion' => 100, 'salariales' => 500]);

        // (1000 + 500 salariales) × 90 % = 1350 > 1000 de coste: ya no limita la cofinanciación
        $this->assertSame(1350.0, $r['tope_cofinanciacion']);
        $this->assertSame(1000.0, $r['bonificable']);
        $this->assertNotContains('cofinanciacion', $r['limitado_por']);
    }

    public function test_una_empresa_de_5_trabajadores_no_cofinancia(): void
    {
        [$curso, $empresa] = $this->escenario(horas: 100, alumnos: 4, trabajadores: 5);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 100, 'organizacion' => 100]);

        $this->assertSame(0.0, $r['cofinanciacion']);
        $this->assertSame(1000.0, $r['bonificable']);
    }

    public function test_limitado_por_credito_disponible(): void
    {
        [$curso, $empresa] = $this->escenario(horas: 100, alumnos: 4);
        $this->creditoDePrueba($empresa, 2031, 500);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 100, 'organizacion' => 100]);

        $this->assertSame(500.0, $r['bonificable']);
        $this->assertContains('credito', $r['limitado_por']);
    }

    public function test_indirectos_de_mas_se_recortan_y_avisa(): void
    {
        [$curso, $empresa] = $this->escenario(horas: 100, alumnos: 4, trabajadores: 5);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 700, 'indirectos' => 200, 'organizacion' => 100]);

        // Indirectos como mucho el 10 % del coste declarado (que a su vez baja al recortarlos)
        $declarable = $r['declarable'];
        $this->assertLessThanOrEqual($declarable['total'] * 0.10 + 0.01, $declarable['indirectos']);
        $this->assertGreaterThan(0, $r['exceso']['indirectos']);
        $this->assertNotEmpty($r['errores']);
        $this->assertContains('limites', $r['limitado_por']);
        $this->assertLessThan($r['coste'], $r['bonificable']);
    }

    public function test_organizacion_de_mas_segun_plantilla(): void
    {
        // 20 trabajadores → organización como mucho el 10 %
        [$curso, $empresa] = $this->escenario(horas: 100, alumnos: 4, trabajadores: 20);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 50, 'organizacion' => 150]);

        $this->assertSame(10.0, $r['organizacion_max']);
        $this->assertLessThanOrEqual($r['declarable']['total'] * 0.10 + 0.01, $r['declarable']['organizacion']);
        $this->assertGreaterThan(0, $r['exceso']['organizacion']);
    }

    public function test_dentro_de_todos_los_limites_se_bonifica_todo(): void
    {
        [$curso, $empresa] = $this->escenario(horas: 100, alumnos: 4, trabajadores: 5);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 100, 'organizacion' => 100]);

        $this->assertSame(1000.0, $r['bonificable']);
        $this->assertSame([], $r['limitado_por']);
        $this->assertSame([], $r['errores']);
        $this->assertSame(0.0, $r['a_cargo_empresa']);
    }

    public function test_sin_alumnos_de_la_empresa_no_se_bonifica_nada(): void
    {
        [$curso, $empresa] = $this->escenario(horas: 100, alumnos: 0);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 100, 'organizacion' => 100]);

        $this->assertSame(0.0, $r['bonificable']);
        $this->assertNotEmpty($r['avisos']);
    }

    public function test_al_cerrar_solo_cuentan_los_que_finalizan(): void
    {
        $empresa = $this->empresaDePrueba(5);
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-02', 'fecha_fin' => '2031-03-20', 'horas_presenciales' => 10]);
        $this->alumnosDePrueba($curso, $empresa, 4);
        \DB::table('curso_alumno')->where('curso_id', $curso->id)->limit(1)->update(['finalizado' => 'SI']);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 100, 'organizacion' => 100], soloFinalizados: true);

        $this->assertSame(1, $r['alumnos']);
        $this->assertSame(90.0, $r['bonificable']);   // 1 alumno × 10 h × 9 €
    }

    public function test_nivel_superior_usa_el_modulo_de_13_euros(): void
    {
        [$curso, $empresa] = $this->escenario(horas: 10, alumnos: 2, trabajadores: 5, curso: ['nivel_formacion' => 1]);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 100, 'organizacion' => 100]);

        $this->assertSame(260.0, $r['maximo_modulos']);   // 2 × 10 h × 13 €
    }

    public function test_teleformacion_usa_el_modulo_de_7_50(): void
    {
        [$curso, $empresa] = $this->escenario(horas: 0, alumnos: 2, trabajadores: 5,
            curso: ['modalidad' => 'TELEFORMACION', 'horas_presenciales' => null, 'horas_teleformacion' => 20]);

        $r = $this->bonificacion->calcular($curso, $empresa, ['directos' => 800, 'indirectos' => 100, 'organizacion' => 100]);

        $this->assertSame(300.0, $r['maximo_modulos']);   // 2 × 20 h × 7,50 €
    }
}
