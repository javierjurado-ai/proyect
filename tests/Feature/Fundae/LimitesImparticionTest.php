<?php

namespace Tests\Feature\Fundae;

use App\Services\LimitesImparticionService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreaDatosDePrueba;
use Tests\TestCase;

/**
 * Límites de impartición de FUNDAE:
 *  - una acción dura como mínimo 2 horas;
 *  - como mucho 8 horas al día, salvo que toda la acción sea una sola jornada;
 *  - 30 participantes por grupo en presencial y mixta; 80 por tutor en teleformación.
 */
class LimitesImparticionTest extends TestCase
{
    use CreaDatosDePrueba;

    private LimitesImparticionService $limites;

    protected function setUp(): void
    {
        parent::setUp();
        $this->limites = app(LimitesImparticionService::class);
    }

    public function test_horas_totales_segun_la_modalidad(): void
    {
        $presencial = $this->cursoDePrueba(['modalidad' => 'PRESENCIAL', 'horas_presenciales' => 20, 'horas_teleformacion' => 15]);
        $tele = $this->cursoDePrueba(['modalidad' => 'TELEFORMACION', 'horas_presenciales' => 20, 'horas_teleformacion' => 15]);
        $mixta = $this->cursoDePrueba(['modalidad' => 'MIXTA', 'horas_presenciales' => 20, 'horas_teleformacion' => 15]);

        // Las horas que no son de su modalidad no cuentan
        $this->assertSame(20.0, $this->limites->horasTotales($presencial));
        $this->assertSame(15.0, $this->limites->horasTotales($tele));
        $this->assertSame(35.0, $this->limites->horasTotales($mixta));
    }

    public function test_menos_de_2_horas_no_es_una_accion_formativa(): void
    {
        $this->expectException(\DomainException::class);
        $this->limites->comprobarDuracion($this->cursoDePrueba(['horas_presenciales' => 1.5]));
    }

    public function test_2_horas_justas_valen(): void
    {
        $this->limites->comprobarDuracion($this->cursoDePrueba(['horas_presenciales' => 2]));
        $this->addToAssertionCount(1);
    }

    public function test_no_mas_de_8_horas_al_dia(): void
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-02', 'fecha_fin' => '2031-03-04']);
        $this->sesionDePrueba($curso, '2031-03-02', '08:00', '17:00');   // 9 h

        $this->expectException(\DomainException::class);
        $this->limites->comprobarCalendario($curso);
    }

    public function test_8_horas_justas_valen(): void
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-02', 'fecha_fin' => '2031-03-04']);
        $this->sesionDePrueba($curso, '2031-03-02', '08:00', '16:00');

        $this->limites->comprobarCalendario($curso);
        $this->assertSame([], $this->limites->problemas($curso));
    }

    public function test_si_toda_la_accion_es_una_jornada_puede_pasar_de_8_horas(): void
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-02', 'fecha_fin' => '2031-03-02']);
        $this->sesionDePrueba($curso, '2031-03-02', '08:00', '18:00');   // 10 h en un único día

        $this->limites->comprobarCalendario($curso);
        $this->addToAssertionCount(1);
    }

    public function test_30_plazas_en_presencial(): void
    {
        $curso = $this->cursoDePrueba(['modalidad' => 'PRESENCIAL']);

        $this->assertSame(30, $this->limites->plazas($curso)['maximo']);

        $this->alumnosDePrueba($curso, $this->empresaDePrueba(), 29);
        $this->limites->comprobarPlazas($curso, 1);        // el 30 cabe

        $this->expectException(\DomainException::class);
        $this->limites->comprobarPlazas($curso, 2);        // el 31 no
    }

    public function test_mixta_cuenta_como_presencial(): void
    {
        $this->assertSame(30, $this->limites->plazas($this->cursoDePrueba(['modalidad' => 'MIXTA', 'horas_teleformacion' => 5]))['maximo']);
    }

    public function test_80_por_tutor_en_teleformacion(): void
    {
        $curso = $this->cursoDePrueba(['modalidad' => 'TELEFORMACION', 'horas_presenciales' => null, 'horas_teleformacion' => 20]);
        $this->assertSame(80, $this->limites->plazas($curso)['maximo']);   // sin tutor todavía: como si hubiera uno

        foreach (DB::table('curso_docente')->select('persona_id')->distinct()->limit(2)->pluck('persona_id') as $docente) {
            DB::table('curso_docente')->insert([
                'numero_horas' => 20, 'persona_id' => $docente, 'empresa_id' => DB::table('empresa')->min('id'),
                'curso_id' => $curso->id, 'catagoria' => 'AUTONOMO', 'tipo_contrato' => 'OBRA Y SERVICIO', 'IBAN' => 'ES00',
                'fecha_inicio' => $curso->fecha_inicio, 'fecha_fin' => $curso->fecha_fin,
            ]);
        }

        $this->assertSame(160, $this->limites->plazas($curso)['maximo']);   // 2 tutores
    }

    public function test_problemas_lista_todo_lo_que_no_cumple(): void
    {
        $curso = $this->cursoDePrueba(['fecha_inicio' => '2031-03-02', 'fecha_fin' => '2031-03-04', 'horas_presenciales' => 1]);
        $this->sesionDePrueba($curso, '2031-03-02', '08:00', '18:00');

        $this->assertCount(2, $this->limites->problemas($curso));   // dura poco y una sesión de 10 h
    }
}
