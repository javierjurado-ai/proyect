<?php

namespace Tests\Feature;

use App\Models\AreaProfesional;
use App\Models\Enums\EstadoPresupuesto;
use App\Models\Formacion;
use App\Models\Presupuesto;
use App\Services\CursoService;
use Tests\TestCase;

/**
 * El curso se crea con lo que pidió el cliente en el presupuesto (modalidad, nivel y horas).
 * Si no coincide con la formación, va a una acción formativa con esos datos; la original no cambia (FUNDAE).
 */
class CursoDesdePresupuestoTest extends TestCase
{
    private CursoService $cursos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cursos = app(CursoService::class);
    }

    private function formacion(): Formacion
    {
        return Formacion::create([
            'nombre'              => 'Excel avanzado (test)',
            'codigo_accion'       => '98001',
            'objetivos'           => 'Objetivos de prueba',
            'contenidos'          => 'Contenidos de prueba',
            'modalidad'           => 'PRESENCIAL',
            'nivel'               => 'BASICO',
            'horas_presenciales'  => 30,
            'horas_teleformacion' => null,
            'horas_totales'       => 30,
            'activo'              => true,
            'area_profesional_id' => AreaProfesional::value('id'),
        ]);
    }

    private function presupuesto(Formacion $f, string $modalidad, float $horas, float $tele = 0, string $nivel = 'BASICO'): Presupuesto
    {
        return Presupuesto::create([
            'formacion_id'        => $f->id,
            'numero_alumnos'      => 10,
            'modalidad'           => $modalidad,
            'nivel'               => $nivel,
            'horas_totales'       => $horas,
            'horas_teleformacion' => $tele,
            'importe_bonificado'  => 1000,
            'fecha_bonificado'    => today(),
            'estado_presupuesto'  => EstadoPresupuesto::Aceptado,
        ]);
    }

    public function test_si_coincide_con_la_formacion_se_usa_la_misma(): void
    {
        $f = $this->formacion();

        $accion = $this->cursos->accionParaPresupuesto($f, $this->presupuesto($f, 'PRESENCIAL', 30));

        $this->assertSame($f->id, $accion->id);
    }

    public function test_con_otras_horas_se_crea_una_accion_con_los_datos_del_presupuesto(): void
    {
        $f = $this->formacion();

        $accion = $this->cursos->accionParaPresupuesto($f, $this->presupuesto($f, 'PRESENCIAL', 20));

        $this->assertNotSame($f->id, $accion->id);
        $this->assertSame($f->nombre, $accion->nombre);
        $this->assertSame('Contenidos de prueba', $accion->contenidos);
        $this->assertEquals(20, $accion->horas_presenciales);
        $this->assertNotSame($f->codigo_accion, $accion->codigo_accion);
        $this->assertTrue((int) $accion->codigo_accion > 98001);
    }

    public function test_la_formacion_original_no_cambia(): void
    {
        $f = $this->formacion();

        $this->cursos->accionParaPresupuesto($f, $this->presupuesto($f, 'MIXTA', 40, 25, 'SUPERIOR'));

        $f->refresh();
        $this->assertSame('PRESENCIAL', $f->modalidad->value);
        $this->assertSame('BASICO', $f->nivel->value);
        $this->assertEquals(30, $f->horas_presenciales);
    }

    public function test_mixta_reparte_las_horas(): void
    {
        $f = $this->formacion();

        $accion = $this->cursos->accionParaPresupuesto($f, $this->presupuesto($f, 'MIXTA', 40, 25, 'SUPERIOR'));

        $this->assertSame('MIXTA', $accion->modalidad->value);
        $this->assertSame('SUPERIOR', $accion->nivel->value);
        $this->assertEquals(15, $accion->horas_presenciales);
        $this->assertEquals(25, $accion->horas_teleformacion);
    }

    public function test_dos_presupuestos_iguales_reutilizan_la_misma_accion(): void
    {
        $f = $this->formacion();

        $a = $this->cursos->accionParaPresupuesto($f, $this->presupuesto($f, 'PRESENCIAL', 20));
        $b = $this->cursos->accionParaPresupuesto($f, $this->presupuesto($f, 'PRESENCIAL', 20));

        $this->assertSame($a->id, $b->id);
    }

    public function test_el_formulario_del_curso_lleva_los_datos_del_presupuesto(): void
    {
        $f = $this->formacion();
        $p = $this->presupuesto($f, 'PRESENCIAL', 20);
        $admin = $this->entrarComo('admin');

        $datos = collect($this->cursos->datosDesplegables($admin->persona_id)['presupuestosFormacion'])->firstWhere('id', $p->id);

        $this->assertSame('PRESENCIAL', $datos['accion']['modalidad']);
        $this->assertEquals(20, $datos['accion']['horas_presenciales']);
    }

    public function test_al_editar_su_presupuesto_sigue_en_el_desplegable(): void
    {
        $f = $this->formacion();
        $p = $this->presupuesto($f, 'PRESENCIAL', 20);
        $accion = $this->cursos->accionParaPresupuesto($f, $p);
        $admin = $this->entrarComo('admin');

        $curso = new \App\Models\Curso(['formacion_id' => $accion->id, 'presupuesto_id' => $p->id]);
        $curso->id = 999999;

        $datos = collect($this->cursos->datosDesplegables($admin->persona_id, $curso)['presupuestosFormacion'])->firstWhere('id', $p->id);

        $this->assertSame($accion->id, $datos['formacion_id']);
    }
}
