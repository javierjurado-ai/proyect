<?php

namespace Tests\Feature;

use App\Models\Enums\EstadoRol;
use App\Models\Enums\TipoRol;
use App\Models\Persona;
use App\Services\EstadoRolService;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;


class AltaBajaTest extends TestCase
{
    private EstadoRolService $estados;

    protected function setUp(): void
    {
        parent::setUp();
        $this->estados = app(EstadoRolService::class);
    }

    private function personaConRol(TipoRol $rol): Persona
    {
        return Persona::whereHas('roles', fn ($q) => $q->where('rol.rol', $rol->value))->orderBy('id')->firstOrFail();
    }

    public function test_dar_de_baja_y_de_alta_cambia_solo_el_estado(): void
    {
        $docente = $this->personaConRol(TipoRol::Docente);
        $cursos  = $docente->cursoDocentes()->count();

        $this->estados->darDeBaja($docente, TipoRol::Docente);
        $this->assertSame(EstadoRol::Baja, $this->estados->estado($docente, TipoRol::Docente));
        $this->assertTrue($docente->fresh()->estaDeBajaComo(TipoRol::Docente));

        $this->estados->darDeAlta($docente, TipoRol::Docente);
        $this->assertSame(EstadoRol::Alta, $this->estados->estado($docente, TipoRol::Docente));

        $this->assertModelExists($docente);
        $this->assertSame($cursos, $docente->cursoDocentes()->count());
    }

    public function test_no_se_crea_el_rol_al_dar_de_baja_a_quien_no_lo_tiene(): void
    {
        $alumno = Persona::whereHas('roles', fn ($q) => $q->where('rol.rol', 'ALUMNO'))
            ->whereDoesntHave('roles', fn ($q) => $q->where('rol.rol', 'DOCENTE'))
            ->firstOrFail();

        try {
            $this->estados->darDeBaja($alumno, TipoRol::Docente);
            $this->fail('Debería avisar de que no es docente');
        } catch (\DomainException) {
            $this->assertNull($this->estados->estado($alumno, TipoRol::Docente));
        }
    }

    public function test_el_administrador_da_de_baja_desde_la_ficha(): void
    {
        $this->entrarComo('admin');
        $docente = $this->personaConRol(TipoRol::Docente);

        $this->post(route('docente.baja', $docente))->assertRedirect()->assertSessionHas('ok');
        $this->assertSame(EstadoRol::Baja, $this->estados->estado($docente, TipoRol::Docente));

        $this->post(route('docente.reactivar', $docente))->assertRedirect()->assertSessionHas('ok');
        $this->assertSame(EstadoRol::Alta, $this->estados->estado($docente, TipoRol::Docente));
    }

    public function test_el_comercial_no_puede_dar_de_baja(): void
    {
        $this->entrarComo('comercial');
        $alumno = $this->personaConRol(TipoRol::Alumno);

        $this->post(route('alumno.baja', $alumno))->assertSessionMissing('ok');

        $this->assertSame(EstadoRol::Alta, $this->estados->estado($alumno, TipoRol::Alumno));
    }

    public function test_el_listado_muestra_por_defecto_solo_los_de_alta(): void
    {
        $this->entrarComo('admin');
        $docente = $this->personaConRol(TipoRol::Docente);
        // Con las comillas: así /view/docentes/1 no coincide con /view/docentes/10, /11...
        $enlace  = 'href="' . route('docente.visualizar', $docente) . '"';

        $this->estados->darDeBaja($docente, TipoRol::Docente);

        // Se busca por su DNI/NIE para que salga en la primera página (el listado va de 10 en 10)
        $buscar = urlencode($docente->DNI ?: $docente->NIE);

        $this->get("/view/docentes?buscar={$buscar}")->assertOk()->assertDontSee($enlace, false);
        $this->get("/view/docentes?buscar={$buscar}&situacion=baja")->assertOk()->assertSee($enlace, false);
        $this->get("/view/docentes?buscar={$buscar}&situacion=todos")->assertOk()->assertSee($enlace, false);
    }

    public function test_no_hay_ninguna_ruta_para_borrar_personas(): void
    {
        $borrar = collect(Route::getRoutes())
            ->filter(fn ($r) => in_array('DELETE', $r->methods(), true))
            ->map(fn ($r) => $r->uri())
            ->filter(fn ($uri) => preg_match('#^(view/)?(persona|alumnos?|docentes?|usuarios?)(/|$)#i', $uri))
            ->values()->all();

        $this->assertSame([], $borrar, 'Las personas no se borran (histórico). Rutas DELETE encontradas: ' . implode(', ', $borrar));
    }

    public function test_dar_de_baja_no_toca_otros_roles_de_la_persona(): void
    {
        $persona = Persona::whereHas('roles', fn ($q) => $q->where('rol.rol', 'DOCENTE'))
            ->whereHas('roles', fn ($q) => $q->where('rol.rol', 'ALUMNO'))
            ->orderBy('id')->first();

        if (! $persona) {
            $this->markTestSkipped('En la BD no hay ninguna persona que sea docente y alumno a la vez.');
        }

        $this->estados->darDeBaja($persona, TipoRol::Docente);

        $this->assertSame(EstadoRol::Baja, $this->estados->estado($persona, TipoRol::Docente));
        $this->assertSame(EstadoRol::Alta, $this->estados->estado($persona, TipoRol::Alumno));
    }
}