<?php

namespace Tests\Feature;

use App\Models\Curso;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreaDatosDePrueba;
use Tests\TestCase;

/**
 * Horario del docente fecha a fecha en "Agregar docentes": se guardan las sesiones exactas (docente_sesion),
 * el resumen semanal (docente_calendario) y no se deja asignar si choca con otro curso.
 *
 * Curso A: lunes 3, martes 4, miércoles 5 y martes 11 de marzo de 2031.
 * Curso B: martes 4 y martes 11 de 10:00 a 12:00; el docente solo da el martes 4.
 */
class HorarioDocentePorFechaTest extends TestCase
{
    use CreaDatosDePrueba;

    private int $docente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entrarComo('admin');

        $this->docente = (int) DB::table('rol_persona')->join('rol', 'rol.id', '=', 'rol_persona.rol_id')
            ->where('rol.rol', 'DOCENTE')->value('rol_persona.persona_id');
    }

    private function cursoA(): Curso
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-03', 'fecha_fin' => '2031-03-11']);
        foreach (['2031-03-03', '2031-03-04', '2031-03-05', '2031-03-11'] as $fecha) {
            $this->sesionDePrueba($curso, $fecha, '09:00:00', '14:00:00');
        }

        return $curso;
    }

    private function cursoB(): Curso
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-04', 'fecha_fin' => '2031-03-11']);
        $this->sesionDePrueba($curso, '2031-03-04', '10:00:00', '12:00:00');
        $this->sesionDePrueba($curso, '2031-03-11', '10:00:00', '12:00:00');

        return $curso;
    }

    /** @param array $sesiones [fecha => [[ini, fin], …]] */
    private function asignar(Curso $curso, array $sesiones, array $cambios = [])
    {
        $json = json_encode(array_map(fn ($f, $t) => ['fecha' => $f, 'tramos' => $t], array_keys($sesiones), $sesiones));

        return $this->from(route('curso.docente.agregarDocente', $curso))->post(route('curso.docente.guardarDocente', $curso), ['docentes' => [$cambios + [
            'persona_id'     => $this->docente,
            'empresa_id'     => DB::table('empresa')->min('id'),
            'catagoria'      => 'AUTONOMO',
            'tipo_contrato'  => 'OBRA Y SERVICIO',
            'convenio'       => 'FORMACION NO REGLADA',
            'IBAN'           => 'ES9121000418450200051332',
            'numero_horas'   => 10,
            'fecha_inicio'   => $curso->fecha_inicio->toDateString(),
            'fecha_fin'      => $curso->fecha_fin->toDateString(),
            // Resumen semanal que manda la pantalla (lo que se valida de siempre)
            'horario_dias'   => 'LUNES,MARTES,MIERCOLES',
            'horario_inicio' => '09:00',
            'horario_fin'    => '14:00',
            'sesiones'       => $json,
        ]]]);
    }

    private function sesionesGuardadas(Curso $curso): array
    {
        return DB::table('docente_sesion')
            ->join('curso_docente', 'curso_docente.id', '=', 'docente_sesion.curso_docente_id')
            ->where('curso_docente.curso_id', $curso->id)
            ->orderBy('fecha')->orderBy('docente_sesion.hora_inicio')
            ->get(['fecha', 'docente_sesion.hora_inicio', 'docente_sesion.hora_fin'])
            ->map(fn ($s) => $s->fecha . ' ' . substr($s->hora_inicio, 0, 5) . '-' . substr($s->hora_fin, 0, 5))
            ->all();
    }

    public function test_guarda_las_sesiones_exactas_y_el_resumen_semanal(): void
    {
        $curso = $this->cursoA();

        $this->asignar($curso, [
            '2031-03-03' => [['09:00', '11:00']],
            '2031-03-05' => [['09:00', '10:00'], ['12:00', '14:00']],
        ])->assertSessionHasNoErrors()->assertRedirect(route('curso.visualizar', $curso));

        $this->assertSame(['2031-03-03 09:00-11:00', '2031-03-05 09:00-10:00', '2031-03-05 12:00-14:00'], $this->sesionesGuardadas($curso));

        $semana = DB::table('docente_calendario')
            ->join('curso_docente', 'curso_docente.id', '=', 'docente_calendario.curso_docente_id')
            ->where('curso_docente.curso_id', $curso->id)->orderBy('dia_semana')
            ->get(['dia_semana', 'docente_calendario.hora_inicio', 'docente_calendario.hora_fin'])
            ->map(fn ($d) => $d->dia_semana . ' ' . substr($d->hora_inicio, 0, 5) . '-' . substr($d->hora_fin, 0, 5))->all();
        $this->assertSame(['LUNES 09:00-11:00', 'MIERCOLES 09:00-14:00'], $semana);
    }

    public function test_no_deja_asignar_si_una_sesion_choca_con_otro_curso(): void
    {
        $b = $this->cursoB();
        $this->asignar($b, ['2031-03-04' => [['10:00', '12:00']]], ['horario_dias' => 'MARTES', 'horario_inicio' => '10:00', 'horario_fin' => '12:00'])
            ->assertSessionHasNoErrors();

        $a = $this->cursoA();
        $this->asignar($a, ['2031-03-03' => [['09:00', '14:00']], '2031-03-04' => [['09:00', '14:00']]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'ya tiene clase a esa hora') && str_contains($m, '04/03'));

        $this->assertSame([], $this->sesionesGuardadas($a));
        $this->assertFalse(DB::table('curso_docente')->where('curso_id', $a->id)->exists());
    }

    public function test_sin_la_sesion_que_choca_si_se_asigna(): void
    {
        $b = $this->cursoB();
        $this->asignar($b, ['2031-03-04' => [['10:00', '12:00']]])->assertSessionHasNoErrors();

        $a = $this->cursoA();
        // El martes 4 da solo la primera hora (09:00–10:00): no se pisa con B (10:00–12:00)
        $this->asignar($a, ['2031-03-03' => [['09:00', '14:00']], '2031-03-04' => [['09:00', '10:00']]])
            ->assertSessionHasNoErrors();

        $this->assertSame(['2031-03-03 09:00-14:00', '2031-03-04 09:00-10:00'], $this->sesionesGuardadas($a));
    }

    public function test_los_choques_se_miran_con_las_sesiones_exactas_y_no_con_el_resumen_semanal(): void
    {
        // En B solo da el martes 4, aunque su resumen semanal diga "MARTES 10:00–12:00"
        $b = $this->cursoB();
        $this->asignar($b, ['2031-03-04' => [['10:00', '12:00']]])->assertSessionHasNoErrors();

        // El martes 11 está libre: B tiene clase, pero él no la da
        $a = $this->cursoA();
        $this->asignar($a, ['2031-03-11' => [['09:00', '14:00']]])->assertSessionHasNoErrors();

        $this->assertSame(['2031-03-11 09:00-14:00'], $this->sesionesGuardadas($a));
    }

    public function test_no_puede_dar_clase_fuera_del_horario_del_curso(): void
    {
        $curso = $this->cursoA();

        $this->asignar($curso, ['2031-03-03' => [['08:00', '10:00']]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'fuera de ese horario'));
        $this->assertSame([], $this->sesionesGuardadas($curso));
    }

    public function test_solo_fechas_que_son_sesiones_del_curso_y_dentro_de_sus_fechas(): void
    {
        $curso = $this->cursoA();

        $this->asignar($curso, ['2031-03-06' => [['09:00', '10:00']]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'no es un día de clase'));

        $this->asignar($curso, ['2031-03-11' => [['09:00', '10:00']]], ['fecha_fin' => '2031-03-05'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'fuera de las fechas del docente'));

        $this->assertSame([], $this->sesionesGuardadas($curso));
    }

    public function test_horas_y_tramos_que_no_cuadran(): void
    {
        $curso = $this->cursoA();

        $this->asignar($curso, ['2031-03-03' => [['11:00', '10:00']]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'posterior a la de inicio'));
        $this->asignar($curso, ['2031-03-03' => [['09:00', '11:00'], ['10:00', '12:00']]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'se pisan'));
        $this->asignar($curso, [])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'al menos una sesión'));
        $this->post(route('curso.docente.guardarDocente', $curso), ['docentes' => [['sesiones' => 'esto no es json']]])
            ->assertSessionHasErrors('docentes.0.sesiones');
    }

    public function test_sin_sesiones_sigue_valiendo_el_horario_semanal(): void
    {
        $curso = $this->cursoA();

        $this->asignar($curso, [], ['sesiones' => null])->assertSessionHasNoErrors();

        $this->assertTrue(DB::table('curso_docente')->where('curso_id', $curso->id)->exists());
        $this->assertSame([], $this->sesionesGuardadas($curso));
    }
}
