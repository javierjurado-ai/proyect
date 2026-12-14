<?php

namespace Tests\Feature\Validaciones;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreaDatosDePrueba;
use Tests\TestCase;

/** Formulario del curso y de sus participantes: fechas, horas, horarios y datos obligatorios */
class CursoTest extends TestCase
{
    use CreaDatosDePrueba;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entrarComo('admin');
    }

    /* ---------------- Curso ---------------- */

    private function crearCurso(array $cambios)
    {
        return $this->from(route('curso.crearFormulario'))->post(route('curso.agregarCurso'), $cambios + [
            'formacion_id'      => DB::table('formacion')->min('id'),
            'codigo_grupo'      => 'T' . uniqid(),
            'fecha_inicio'      => '2031-03-02',
            'fecha_fin'         => '2031-03-20',
            'hora_inicio'       => '09:00',
            'hora_final'        => '14:00',
            'turno'             => 'MAÑANA',
            'aula'              => 'Aula 1',
            'tecnico_comunidad' => 'Prueba',
            'modalidad'         => 'PRESENCIAL',
        ]);
    }

    public function test_la_fecha_de_fin_no_puede_ser_anterior_al_inicio(): void
    {
        $this->crearCurso(['fecha_inicio' => '2031-03-20', 'fecha_fin' => '2031-03-02'])->assertSessionHasErrors('fecha_fin');
    }

    public function test_la_hora_final_tiene_que_ser_posterior_a_la_de_inicio(): void
    {
        $this->crearCurso(['hora_inicio' => '14:00', 'hora_final' => '09:00'])->assertSessionHasErrors('hora_final');
        $this->crearCurso(['hora_inicio' => '09:00', 'hora_final' => '09:00'])->assertSessionHasErrors('hora_final');
    }

    public function test_las_horas_no_pueden_ser_negativas(): void
    {
        $this->crearCurso(['horas_presenciales' => -5])->assertSessionHasErrors('horas_presenciales');
        $this->crearCurso(['horas_teleformacion' => -1])->assertSessionHasErrors('horas_teleformacion');
    }

    public function test_el_aula_es_obligatoria_salvo_en_teleformacion(): void
    {
        $this->crearCurso(['aula' => ''])->assertSessionHasErrors('aula');
        $this->crearCurso(['aula' => '', 'modalidad' => 'TELEFORMACION'])->assertSessionDoesntHaveErrors('aula');
    }

    public function test_la_accion_formativa_es_obligatoria(): void
    {
        $this->crearCurso(['formacion_id' => null])->assertSessionHasErrors('formacion_id');
    }

    public function test_no_se_repite_el_grupo_de_una_misma_accion(): void
    {
        $existente = DB::table('curso')->first(['formacion_id', 'codigo_grupo']);

        $this->crearCurso(['formacion_id' => $existente->formacion_id, 'codigo_grupo' => $existente->codigo_grupo])
            ->assertSessionHasErrors('codigo_grupo');
    }

    public function test_el_centro_tiene_que_ser_de_la_empresa(): void
    {
        $centro = DB::table('centro')->whereNotNull('empresa_id')->first();
        $otraEmpresa = DB::table('empresa')->where('id', '!=', $centro->empresa_id)->value('id');

        $this->crearCurso(['empresa_id' => $otraEmpresa, 'centro_id' => $centro->id])->assertSessionHasErrors('centro_id');
    }

    /* ---------------- Docentes ---------------- */

    private function asignarDocente($curso, array $cambios)
    {
        $docente = DB::table('rol_persona')->join('rol', 'rol.id', '=', 'rol_persona.rol_id')
            ->where('rol.rol', 'DOCENTE')->value('rol_persona.persona_id');

        return $this->from(route('curso.visualizar', $curso))->post(route('curso.docente.guardarDocente', $curso), ['docentes' => [$cambios + [
            'persona_id'     => $docente,
            'empresa_id'     => DB::table('empresa')->min('id'),
            'catagoria'      => 'AUTONOMO',
            'tipo_contrato'  => 'OBRA Y SERVICIO',
            'convenio'       => 'FORMACION NO REGLADA',
            'IBAN'           => 'ES9121000418450200051332',
            'numero_horas'   => 10,
            'fecha_inicio'   => $curso->fecha_inicio->toDateString(),
            'fecha_fin'      => $curso->fecha_fin->toDateString(),
            'horario_dias'   => 'LUNES,MIERCOLES',
            'horario_inicio' => '09:00',
            'horario_fin'    => '14:00',
        ]]]);
    }

    public function test_docente_fecha_de_fin_anterior_al_inicio(): void
    {
        $curso = $this->cursoDePrueba();

        $this->asignarDocente($curso, ['fecha_inicio' => $curso->fecha_fin->toDateString(), 'fecha_fin' => $curso->fecha_inicio->toDateString()])
            ->assertSessionHasErrors('docentes.0.fecha_fin');
    }

    public function test_docente_horario_que_acaba_antes_de_empezar(): void
    {
        $this->asignarDocente($this->cursoDePrueba(), ['horario_inicio' => '14:00', 'horario_fin' => '09:00'])
            ->assertSessionHasErrors('docentes.0.horario_fin');
    }

    public function test_docente_dias_del_horario_no_validos(): void
    {
        $this->asignarDocente($this->cursoDePrueba(), ['horario_dias' => 'LUNES,FESTIVO'])->assertSessionHasErrors('docentes.0.horario_dias');
        $this->asignarDocente($this->cursoDePrueba(), ['horario_dias' => ''])->assertSessionHasErrors('docentes.0.horario_dias');
    }

    public function test_docente_horas_negativas(): void
    {
        $this->asignarDocente($this->cursoDePrueba(), ['numero_horas' => -1])->assertSessionHasErrors('docentes.0.numero_horas');
    }

    public function test_docente_tipo_de_trabajador_no_valido(): void
    {
        $this->asignarDocente($this->cursoDePrueba(), ['catagoria' => 'BECARIO'])->assertSessionHasErrors('docentes.0.catagoria');
    }

    public function test_docente_fuera_de_las_fechas_del_curso(): void
    {
        $curso = $this->cursoDePrueba();
        $this->asignarDocente($curso, ['fecha_inicio' => $curso->fecha_inicio->copy()->subDays(10)->toDateString()])
            ->assertSessionHasErrors('docentes.0.fecha_inicio');
        $this->asignarDocente($curso, ['fecha_fin' => $curso->fecha_fin->copy()->addDay()->toDateString()])
            ->assertSessionHasErrors('docentes.0.fecha_fin');
    }

    public function test_docente_solo_en_una_parte_del_curso(): void
    {
        $curso = $this->cursoDePrueba();

        $this->asignarDocente($curso, [
            'fecha_inicio' => $curso->fecha_inicio->copy()->addDay()->toDateString(),
            'fecha_fin'    => $curso->fecha_fin->copy()->subDay()->toDateString(),
        ])->assertSessionDoesntHaveErrors(['docentes.0.fecha_inicio', 'docentes.0.fecha_fin']);
    }

    public function test_docente_iban_no_valido(): void
    {
        // Sin formato, con una cifra cambiada, español corto y con letras en la cuenta
        foreach (['4234', 'ES9121000418450200051333', 'ES912100041845020005133', 'ES91210004184502000513AB'] as $mal) {
            $this->asignarDocente($this->cursoDePrueba(), ['IBAN' => $mal])->assertSessionHasErrors('docentes.0.IBAN');
        }
    }

    public function test_docente_iban_con_espacios_y_minusculas_se_guarda_limpio(): void
    {
        $curso = $this->cursoDePrueba();

        $this->asignarDocente($curso, ['IBAN' => 'es91 2100 0418 4502 0005 1332'])->assertSessionHasNoErrors();
        $this->assertSame('ES9121000418450200051332', DB::table('curso_docente')->where('curso_id', $curso->id)->value('IBAN'));
    }

    public function test_docente_iban_extranjero_valido(): void
    {
        $this->asignarDocente($this->cursoDePrueba(), ['IBAN' => 'GB82 WEST 1234 5698 7654 32'])
            ->assertSessionDoesntHaveErrors('docentes.0.IBAN');
    }

    /* ---------------- Alumnos ---------------- */

    private function matricular($curso, array $cambios)
    {
        return $this->from(route('curso.visualizar', $curso))->post(route('curso.alumno.guardarAlumno', $curso), ['alumnos' => [$cambios + [
            'persona_id'                            => DB::table('persona')->min('id'),
            'empresa_id'                            => DB::table('empresa')->min('id'),
            'jornada_laboral'                       => 'SI',
            'categoria_profesional'                 => 'TECNICO',
            'erte'                                  => 'NO',
            'fijo_discontinuo'                      => 'NO',
            'nivel_estudio'                         => 'ESO_EGB',
            'diploma'                               => 'NO',
            'certificado_discapacidad'              => 'NO',
            'certificado_afectado_terrorismo'       => 'NO',
            'certificado_afectado_violencia_genero' => 'NO',
        ]]]);
    }

    public function test_alumno_con_mas_horas_en_jornada_que_el_curso(): void
    {
        $curso = $this->cursoDePrueba(['horas_presenciales' => 10]);

        $this->matricular($curso, ['horas_en_jornada' => 25])->assertSessionHas('error');
        $this->assertSame(0, DB::table('curso_alumno')->where('curso_id', $curso->id)->count());
    }

    public function test_alumno_grupo_de_cotizacion_entre_1_y_11(): void
    {
        $this->matricular($this->cursoDePrueba(), ['grupo_cotizacion' => 12])->assertSessionHasErrors('alumnos.0.grupo_cotizacion');
        $this->matricular($this->cursoDePrueba(), ['grupo_cotizacion' => 0])->assertSessionHasErrors('alumnos.0.grupo_cotizacion');
    }

    public function test_alumno_valores_no_validos(): void
    {
        $this->matricular($this->cursoDePrueba(), ['nivel_estudio' => 'MASTER_UNIVERSO'])->assertSessionHasErrors('alumnos.0.nivel_estudio');
        $this->matricular($this->cursoDePrueba(), ['erte' => 'QUIZAS'])->assertSessionHasErrors('alumnos.0.erte');
    }

    public function test_alumno_valido_se_matricula(): void
    {
        $curso = $this->cursoDePrueba(['horas_presenciales' => 10]);

        $this->matricular($curso, ['horas_en_jornada' => 10])->assertSessionHasNoErrors()->assertSessionHas('ok');
        $this->assertSame(1, DB::table('curso_alumno')->where('curso_id', $curso->id)->count());
    }

    public function test_no_se_puede_matricular_dos_veces_a_la_misma_persona_a_la_vez(): void
    {
        $curso = $this->cursoDePrueba();
        $persona = DB::table('persona')->min('id');
        $alumno = fn () => [
            'persona_id' => $persona, 'empresa_id' => DB::table('empresa')->min('id'), 'jornada_laboral' => 'SI',
            'categoria_profesional' => 'TECNICO', 'erte' => 'NO', 'fijo_discontinuo' => 'NO', 'nivel_estudio' => 'ESO_EGB',
            'diploma' => 'NO', 'certificado_discapacidad' => 'NO', 'certificado_afectado_terrorismo' => 'NO',
            'certificado_afectado_violencia_genero' => 'NO',
        ];

        $this->from(route('curso.visualizar', $curso))
            ->post(route('curso.alumno.guardarAlumno', $curso), ['alumnos' => [$alumno(), $alumno()]])
            ->assertSessionHasErrors('alumnos.0.persona_id');
    }
}
