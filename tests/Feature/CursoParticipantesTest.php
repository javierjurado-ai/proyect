<?php

namespace Tests\Feature;

use App\Models\Curso;
use App\Models\Enums\TipoRol;
use App\Models\Persona;
use App\Services\CursoService;
use App\Services\EstadoRolService;
use Tests\TestCase;

/**
 * Quién se puede añadir a un curso:
 *  - a un curso terminado o cancelado no se añade nadie;
 *  - una persona de baja (como alumno o como docente) no aparece para añadirla.
 */
class CursoParticipantesTest extends TestCase
{
    private CursoService $cursos;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cursos  = app(CursoService::class);
        $this->adminId = $this->entrarComo('admin')->persona_id;
    }

    /** Curso que todavía no ha empezado (admite participantes); si se indica, uno en el que no esté esa persona */
    private function cursoAbierto(?Persona $sinPersona = null): Curso
    {
        $curso = Curso::when($sinPersona, fn ($q) => $q
                ->whereDoesntHave('docentes', fn ($d) => $d->where('persona_id', $sinPersona->id))
                ->whereDoesntHave('alumnos', fn ($a) => $a->where('persona_id', $sinPersona->id)))
            ->orderBy('id')->firstOrFail();
        $curso->update(['fecha_inicio' => today()->addDays(10), 'fecha_fin' => today()->addDays(20),
            'cerrado_at' => null, 'cancelado_at' => null]);

        return $curso->fresh();
    }

    /** Primera persona que tiene ese rol */
    private function personaConRol(TipoRol $rol): Persona
    {
        return Persona::whereHas('roles', fn ($q) => $q->where('rol.rol', $rol->value))->orderBy('id')->firstOrFail();
    }

    private function idsDisponibles(array $datos): array
    {
        return collect($datos['personasDisponibles'])->pluck('id')->all();
    }

    public function test_a_un_curso_finalizado_no_se_anade_nadie(): void
    {
        $curso = $this->cursoAbierto();
        $curso->update(['fecha_inicio' => today()->subDays(20), 'fecha_fin' => today()->subDays(2)]);

        $this->expectException(\DomainException::class);
        $this->cursos->datosAgregarAlumnos($curso->fresh(), $this->adminId);
    }

    public function test_a_un_curso_cerrado_no_se_anaden_docentes(): void
    {
        $curso = $this->cursoAbierto();
        $curso->update(['cerrado_at' => now()]);

        $this->expectException(\DomainException::class);
        $this->cursos->datosAgregarDocentes($curso->fresh(), $this->adminId);
    }

    public function test_a_un_curso_cancelado_no_se_matricula_nadie(): void
    {
        $curso = $this->cursoAbierto();
        $curso->update(['cancelado_at' => now(), 'motivo_cancelacion' => 'Prueba']);

        $this->expectException(\DomainException::class);
        $this->cursos->matricularAlumnos($curso->fresh(), [], $this->adminId);
    }

    public function test_a_un_curso_que_no_ha_empezado_si_se_anade_gente(): void
    {
        $datos = $this->cursos->datosAgregarAlumnos($this->cursoAbierto(), $this->adminId);

        $this->assertArrayHasKey('personasDisponibles', $datos);
    }

    public function test_un_docente_de_baja_no_aparece_para_anadirlo(): void
    {
        $docente = $this->personaConRol(TipoRol::Docente);
        $curso   = $this->cursoAbierto($docente);

        $this->assertContains($docente->id, $this->idsDisponibles($this->cursos->datosAgregarDocentes($curso, $this->adminId)));

        app(EstadoRolService::class)->darDeBaja($docente, TipoRol::Docente);
        $this->assertNotContains($docente->id, $this->idsDisponibles($this->cursos->datosAgregarDocentes($curso, $this->adminId)));

        app(EstadoRolService::class)->darDeAlta($docente, TipoRol::Docente);
        $this->assertContains($docente->id, $this->idsDisponibles($this->cursos->datosAgregarDocentes($curso, $this->adminId)));
    }

    public function test_un_alumno_de_baja_no_aparece_para_anadirlo(): void
    {
        $alumno = $this->personaConRol(TipoRol::Alumno);
        $curso  = $this->cursoAbierto($alumno);

        app(EstadoRolService::class)->darDeBaja($alumno, TipoRol::Alumno);

        $this->assertNotContains($alumno->id, $this->idsDisponibles($this->cursos->datosAgregarAlumnos($curso, $this->adminId)));
    }

    public function test_de_baja_como_docente_no_impide_ser_alumno(): void
    {
        $docente = $this->personaConRol(TipoRol::Docente);
        $curso   = $this->cursoAbierto($docente);

        app(EstadoRolService::class)->darDeBaja($docente, TipoRol::Docente);

        // La baja es del rol de docente: como alumno se le puede seguir añadiendo
        $this->assertContains($docente->id, $this->idsDisponibles($this->cursos->datosAgregarAlumnos($curso, $this->adminId)));
    }
}
