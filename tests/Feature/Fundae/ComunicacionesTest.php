<?php

namespace Tests\Feature\Fundae;

use App\Models\Enums\Tipo;
use App\Services\ComunicacionFundaeService;
use Tests\Concerns\CreaDatosDePrueba;
use Tests\TestCase;

/**
 * Comunicaciones del grupo a FUNDAE y sus plazos:
 *  - inicio: como mínimo 2 días naturales antes del comienzo;
 *  - si cambian fechas, horario o lugar: con el inicio sin enviar se mueve su plazo; enviado, hay que comunicar una modificación;
 *  - cancelación: solo si el inicio ya se comunicó (si no, se borra lo pendiente);
 *  - finalización: al cerrar el grupo, con plazo hasta el 31 de diciembre de ese año.
 */
class ComunicacionesTest extends TestCase
{
    use CreaDatosDePrueba;

    private ComunicacionFundaeService $comunicaciones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->comunicaciones = app(ComunicacionFundaeService::class);
    }

    private function inicio($curso)
    {
        return $curso->comunicacionesFundae()->where('tipo', Tipo::Inicio->value)->first();
    }

    public function test_al_crear_el_curso_el_inicio_se_comunica_2_dias_antes(): void
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20']);

        $this->comunicaciones->alCrear($curso);

        $this->assertSame('2031-03-08', $this->inicio($curso)->fecha_limite->toDateString());
    }

    public function test_no_se_duplica_el_inicio(): void
    {
        $curso = $this->cursoDePrueba();

        $this->comunicaciones->alCrear($curso);
        $this->comunicaciones->alCrear($curso);

        $this->assertSame(1, $curso->comunicacionesFundae()->where('tipo', Tipo::Inicio->value)->count());
    }

    public function test_si_cambian_las_fechas_antes_de_comunicar_el_inicio_se_mueve_su_plazo(): void
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20']);
        $this->comunicaciones->alCrear($curso);
        $antes = ['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20'];

        $curso->update(['fecha_inicio' => '2031-04-10', 'fecha_fin' => '2031-04-20']);
        $this->comunicaciones->alCambiarCurso($curso->fresh(), $antes);

        $this->assertSame('2031-04-08', $this->inicio($curso)->fecha_limite->toDateString());
        $this->assertSame(0, $curso->comunicacionesFundae()->where('tipo', Tipo::Modificacion->value)->count());
    }

    public function test_si_cambian_las_fechas_con_el_inicio_ya_comunicado_hay_que_comunicar_una_modificacion(): void
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20']);
        $this->comunicaciones->alCrear($curso);
        $this->inicio($curso)->update(['fecha_envio' => today()]);
        $antes = ['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20'];

        $curso->update(['fecha_fin' => '2031-03-25']);
        $this->comunicaciones->alCambiarCurso($curso->fresh(), $antes);

        $modificacion = $curso->comunicacionesFundae()->where('tipo', Tipo::Modificacion->value)->first();
        $this->assertNotNull($modificacion);
        $this->assertSame('2031-03-09', $modificacion->fecha_limite->toDateString());   // el día antes de la fecha afectada
        $this->assertStringContainsString('Fechas', $modificacion->detalle);
    }

    public function test_varios_cambios_van_en_la_misma_modificacion_pendiente(): void
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20', 'hora_inicio' => '09:00:00', 'hora_final' => '14:00:00']);
        $this->comunicaciones->alCrear($curso);
        $this->inicio($curso)->update(['fecha_envio' => today()]);

        $curso->update(['hora_final' => '13:00:00']);
        $this->comunicaciones->alCambiarCurso($curso->fresh(), ['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20', 'hora_inicio' => '09:00', 'hora_final' => '14:00']);
        $curso->update(['aula' => 'Aula nueva']);
        $this->comunicaciones->alCambiarCurso($curso->fresh(), ['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20', 'hora_inicio' => '09:00', 'hora_final' => '13:00', 'aula' => null]);

        $modificaciones = $curso->comunicacionesFundae()->where('tipo', Tipo::Modificacion->value)->get();
        $this->assertCount(1, $modificaciones);
        $this->assertStringContainsString('Horario', $modificaciones->first()->detalle);
        $this->assertStringContainsString('Lugar', $modificaciones->first()->detalle);
    }

    public function test_cancelar_sin_haber_comunicado_el_inicio_no_genera_cancelacion(): void
    {
        $curso = $this->cursoDePrueba();
        $this->comunicaciones->alCrear($curso);

        $this->comunicaciones->alCancelar($curso, 'Faltan alumnos');

        $this->assertSame(0, $curso->comunicacionesFundae()->count());   // el inicio pendiente se borra y no hay nada que cancelar
    }

    public function test_cancelar_con_el_inicio_comunicado_genera_la_cancelacion(): void
    {
        $curso = $this->cursoDePrueba();
        $this->comunicaciones->alCrear($curso);
        $this->inicio($curso)->update(['fecha_envio' => today()]);

        $this->comunicaciones->alCancelar($curso, 'Faltan alumnos');

        $cancelacion = $curso->comunicacionesFundae()->where('tipo', Tipo::Cancelacion->value)->first();
        $this->assertNotNull($cancelacion);
        $this->assertStringContainsString('Faltan alumnos', $cancelacion->detalle);
        $this->assertNotNull($this->inicio($curso), 'El inicio ya enviado se conserva');
    }

    public function test_al_cerrar_la_finalizacion_tiene_plazo_hasta_fin_de_anio(): void
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20']);

        $this->comunicaciones->alCerrar($curso, 8, 10);

        $fin = $curso->comunicacionesFundae()->where('tipo', Tipo::Finalizacion->value)->first();
        $this->assertSame('2031-12-31', $fin->fecha_limite->toDateString());
        $this->assertStringContainsString('8 de 10', $fin->detalle);
    }

    public function test_al_reabrir_desaparece_la_finalizacion_pendiente(): void
    {
        $curso = $this->cursoDePrueba();
        $this->comunicaciones->alCerrar($curso, 8, 10);

        $this->comunicaciones->alReabrir($curso);

        $this->assertSame(0, $curso->comunicacionesFundae()->where('tipo', Tipo::Finalizacion->value)->count());
    }

    public function test_un_curso_cerrado_o_cancelado_ya_no_genera_modificaciones(): void
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20']);
        $this->comunicaciones->alCrear($curso);
        $this->inicio($curso)->update(['fecha_envio' => today()]);
        $curso->update(['cerrado_at' => now()]);

        $curso->update(['fecha_fin' => '2031-03-25']);
        $this->comunicaciones->alCambiarCurso($curso->fresh(), ['fecha_inicio' => '2031-03-10', 'fecha_fin' => '2031-03-20']);

        $this->assertSame(0, $curso->comunicacionesFundae()->where('tipo', Tipo::Modificacion->value)->count());
    }
}
