<?php

namespace Tests\Feature;

use App\Models\AreaProfesional;
use App\Models\Empresa;
use App\Models\Formacion;
use App\Models\Presupuesto;
use Tests\TestCase;

/** El comercial ajusta modalidad, nivel y horas a lo que pide el cliente: se guarda en el presupuesto, la formación no cambia */
class PresupuestoDatosEditablesTest extends TestCase
{
    private function formacion(): Formacion
    {
        return Formacion::create([
            'nombre' => 'Formación editable (test)', 'codigo_accion' => '98101',
            'objetivos' => 'O', 'contenidos' => 'C',
            'modalidad' => 'PRESENCIAL', 'nivel' => 'BASICO',
            'horas_presenciales' => 30, 'horas_totales' => 30, 'activo' => true,
            'area_profesional_id' => AreaProfesional::value('id'),
        ]);
    }

    private function datos(Formacion $f, array $cambios = []): array
    {
        return $cambios + [
            'empresa_id' => Empresa::value('id'), 'formacion_id' => $f->id,
            'modalidad' => 'PRESENCIAL', 'nivel' => 'BASICO', 'horas_totales' => 30,
            'numero_alumnos' => 10, 'importe_bonificado' => 1000,
            'coste_directos' => 800, 'coste_indirectos' => 100, 'coste_organizacion' => 100,
            'fecha_bonificado' => today()->toDateString(),
        ];
    }

    public function test_el_comercial_cambia_las_horas_y_se_guardan_en_el_presupuesto(): void
    {
        $f = $this->formacion();
        $this->entrarComo('comercial');

        $this->post(route('presupuesto.crearPresupuesto'), $this->datos($f, ['horas_totales' => 12]))
            ->assertSessionHasNoErrors();

        $p = Presupuesto::where('formacion_id', $f->id)->latest('id')->firstOrFail();
        $this->assertEquals(12, $p->horas_totales);
        $this->assertEquals(30, $f->fresh()->horas_totales); // la formación no cambia
    }

    public function test_mixta_guarda_las_horas_de_teleformacion(): void
    {
        $f = $this->formacion();
        $this->entrarComo('comercial');

        $this->post(route('presupuesto.crearPresupuesto'), $this->datos($f, [
            'modalidad' => 'MIXTA', 'nivel' => 'SUPERIOR', 'horas_totales' => 40, 'horas_teleformacion' => 25,
        ]))->assertSessionHasNoErrors();

        $p = Presupuesto::where('formacion_id', $f->id)->latest('id')->firstOrFail();
        $this->assertSame('MIXTA', $p->modalidad->value);
        $this->assertSame('SUPERIOR', $p->nivel->value);
        $this->assertEquals(25, $p->horas_teleformacion);
        $this->assertSame('PRESENCIAL', $f->fresh()->modalidad->value);
    }
}
