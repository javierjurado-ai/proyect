<?php

namespace Tests\Feature;

use App\Models\AreaProfesional;
use App\Models\Curso;
use App\Models\Enums\EstadoPresupuesto;
use App\Models\Enums\Modalidad;
use App\Models\Formacion;
use App\Models\Presupuesto;
use App\Services\CalendarioCursoService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Calendario día a día: cada día con su horario, turno MIXTO (días concretos a horas distintas)
 * y, en cursos mixtos, qué días son presenciales y cuáles de teleformación.
 */
class CalendarioPorDiaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->entrarComo('admin');
    }

    // Formación mixta de 8 h presenciales + 4 h de teleformación y su presupuesto aceptado
    private function formacionYPresupuesto(): array
    {
        $f = Formacion::create([
            'nombre' => 'Calendario por día (test)', 'codigo_accion' => '98201',
            'objetivos' => 'Objetivos', 'contenidos' => 'Contenidos',
            'modalidad' => 'MIXTA', 'nivel' => 'BASICO',
            'horas_presenciales' => 8, 'horas_teleformacion' => 4, 'horas_totales' => 12, 'activo' => true,
            'area_profesional_id' => AreaProfesional::value('id'),
        ]);
        $centro = DB::table('centro')->whereNotNull('empresa_id')->first();
        $p = Presupuesto::create([
            'empresa_id' => $centro->empresa_id, 'formacion_id' => $f->id, 'numero_alumnos' => 5,
            'modalidad' => 'MIXTA', 'nivel' => 'BASICO', 'horas_totales' => 12, 'horas_teleformacion' => 4,
            'importe_bonificado' => 500, 'fecha_bonificado' => today(), 'estado_presupuesto' => EstadoPresupuesto::Aceptado,
        ]);

        return [$f, $p, $centro];
    }

    private function crearCurso(array $cambios = [])
    {
        [$f, $p, $centro] = $this->formacionYPresupuesto();

        return $this->from(route('curso.crearFormulario'))->post(route('curso.agregarCurso'), $cambios + [
            'presupuesto_id'    => $p->id,
            'formacion_id'      => $f->id,
            'codigo_grupo'      => (string) random_int(100, 999),
            'fecha_inicio'      => '2031-03-03',
            'fecha_fin'         => '2031-03-08',
            'turno'             => 'MIXTO',
            'aula'              => 'Aula ' . uniqid(),
            'tecnico_comunidad' => 'Prueba',
            'modalidad'         => 'MIXTA',
            'horas_presenciales' => 8,
            'horas_teleformacion' => 4,
            'nivel_formacion'   => 0,
            'empresa_id'        => $centro->empresa_id,
            'centro_id'         => $centro->id,
            'calendario_modo'   => 'semana',
            // Lunes y miércoles presenciales con horarios distintos; sábado suelto de teleformación
            'dias' => [
                ['fecha' => '2031-03-03', 'hora_inicio1' => '09:00', 'hora_fin1' => '13:00', 'modalidad' => 'PRESENCIAL'],
                ['fecha' => '2031-03-05', 'hora_inicio1' => '15:00', 'hora_fin1' => '17:00', 'hora_inicio2' => '17:30', 'hora_fin2' => '19:30', 'modalidad' => 'PRESENCIAL'],
                ['fecha' => '2031-03-08', 'hora_inicio1' => '10:00', 'hora_fin1' => '14:00', 'modalidad' => 'TELEFORMACION'],
            ],
        ]);
    }

    public function test_turno_mixto_guarda_cada_dia_con_su_horario_y_su_modalidad(): void
    {
        $this->crearCurso()->assertSessionHasNoErrors()->assertSessionMissing('error');

        $curso = Curso::where('formacion_id', Formacion::where('codigo_accion', '98201')->value('id'))->latest('id')->firstOrFail();
        $dias = $curso->calendario()->orderBy('fecha')->get();

        $this->assertSame('MIXTO', $curso->turno->value);
        $this->assertCount(3, $dias);
        $this->assertSame('09:00', substr($dias[0]->hora_inicio1, 0, 5));
        $this->assertSame('17:30', substr($dias[1]->hora_inicio2, 0, 5));
        $this->assertEquals(4, $dias[1]->horas());
        $this->assertSame(Modalidad::Teleformacion, $dias[2]->modalidad);
        $this->assertTrue($dias[2]->esTeleformacion($curso));
        $this->assertFalse($dias[0]->esTeleformacion($curso));
        // Horario del curso sacado de los días: el inicio más temprano y el fin más tardío
        $this->assertSame('09:00', substr($curso->hora_inicio, 0, 5));
        $this->assertSame('19:30', substr($curso->hora_final, 0, 5));

        // El calendario del curso marca el día de teleformación y reparte las horas
        $this->get(route('curso.visualizar', [$curso, 'pestana' => 'calendario']))
            ->assertOk()
            ->assertSee('dia-teleformacion')
            ->assertSee('de 8 h presenciales', false);

        // Al modificar un día de un curso mixto se elige su modalidad
        $this->get(route('curso.calendario.editarDia', [$curso, $dias[2]]))->assertOk()->assertSee('Modalidad del día');
        $this->put(route('curso.calendario.actualizarDia', [$curso, $dias[2]]), [
            'fecha' => '2031-03-08', 'hora_inicio1' => '10:00', 'hora_fin1' => '14:00', 'modalidad' => 'PRESENCIAL',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($dias[2]->fresh()->esTeleformacion($curso));
    }

    public function test_turno_mixto_sin_dias_no_se_guarda(): void
    {
        $this->crearCurso(['dias' => []])->assertSessionHasErrors('dias');
    }

    public function test_un_dia_que_acaba_antes_de_empezar_no_vale(): void
    {
        $this->crearCurso(['dias' => [['fecha' => '2031-03-03', 'hora_inicio1' => '13:00', 'hora_fin1' => '09:00']]])
            ->assertSessionHasErrors('dias.0.hora_fin1');
    }

    public function test_un_dia_fuera_de_las_fechas_del_curso_no_vale(): void
    {
        $this->crearCurso(['dias' => [['fecha' => '2031-04-01', 'hora_inicio1' => '09:00', 'hora_fin1' => '13:00']]])
            ->assertSessionHasErrors('dias.0.fecha');
    }

    public function test_el_segundo_tramo_va_despues_del_primero(): void
    {
        $this->crearCurso(['dias' => [['fecha' => '2031-03-03', 'hora_inicio1' => '09:00', 'hora_fin1' => '13:00', 'hora_inicio2' => '12:00', 'hora_fin2' => '14:00']]])
            ->assertSessionHasErrors('dias.0.hora_inicio2');
    }

    public function test_en_un_curso_no_mixto_la_modalidad_del_dia_no_se_guarda(): void
    {
        $curso = new Curso(['modalidad' => 'PRESENCIAL']);
        $curso->id = 0;
        $servicio = app(CalendarioCursoService::class);

        // Sin BD: solo se comprueba cómo se preparan las filas
        $this->assertSame(['09:00', '19:30'], $servicio->horarioDeLosDias([
            ['hora_inicio1' => '10:00', 'hora_fin1' => '13:00'],
            ['hora_inicio1' => '09:00', 'hora_fin1' => '12:00', 'hora_inicio2' => '17:00', 'hora_fin2' => '19:30'],
        ]));
        $this->assertFalse((new \App\Models\CursoCalendario(['modalidad' => null]))->esTeleformacion($curso));
    }
}
