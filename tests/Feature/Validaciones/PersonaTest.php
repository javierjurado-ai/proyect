<?php

namespace Tests\Feature\Validaciones;

use App\Models\Persona;
use Tests\Concerns\DocumentosDePrueba;
use Tests\TestCase;

/** Formulario de persona: DNI o NIE (solo uno), formato, que no se repita, fecha de nacimiento y email */
class PersonaTest extends TestCase
{
    use DocumentosDePrueba;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entrarComo('admin');
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'nombre'                  => 'Prueba',
            'primer_apellido'         => 'Test',
            'fecha_nacimiento'        => '1990-05-10',
            'genero'                  => 'MUJER',
            'nacionalidad'            => 'Española',
            'telefono'                => '600000000',
            'direccion'               => 'Calle de prueba 1',
            'email'                   => 'prueba@test.test',
            'numero_seguridad_social' => '280000000000',
            'LOPD'                    => 'SI',
        ], $cambios);
    }

    private function guardar(array $cambios)
    {
        return $this->from(route('persona.crearPersona'))->post(route('persona.formularioPersona'), $this->datos($cambios));
    }

    public function test_con_un_dni_valido_se_guarda(): void
    {
        $dni = $this->dniValido();

        $this->guardar(['DNI' => $dni])->assertSessionHasNoErrors();
        $this->assertTrue(Persona::where('DNI', $dni)->exists());
    }

    public function test_con_un_nie_valido_se_guarda(): void
    {
        $nie = $this->nieValido();

        $this->guardar(['NIE' => $nie])->assertSessionHasNoErrors();
        $this->assertTrue(Persona::where('NIE', $nie)->exists());
    }

    public function test_el_dni_en_minusculas_se_guarda_en_mayusculas(): void
    {
        $dni = $this->dniValido();

        $this->guardar(['DNI' => ' ' . strtolower($dni) . ' '])->assertSessionHasNoErrors();
        $this->assertTrue(Persona::where('DNI', $dni)->exists());
    }

    public function test_hace_falta_dni_o_nie(): void
    {
        $this->guardar([])->assertSessionHasErrors(['DNI', 'NIE']);
    }

    public function test_no_se_pueden_poner_los_dos(): void
    {
        $this->guardar(['DNI' => $this->dniValido(), 'NIE' => $this->nieValido()])->assertSessionHasErrors('DNI');
    }

    public function test_formato_de_dni_incorrecto(): void
    {
        foreach (['1234567Z', '123456789', 'Z1234567A', '12345678-Z'] as $mal) {
            $this->guardar(['DNI' => $mal])->assertSessionHasErrors('DNI');
        }
    }

    public function test_formato_de_nie_incorrecto(): void
    {
        foreach (['A1234567L', 'X123456L', 'X12345678L'] as $mal) {
            $this->guardar(['NIE' => $mal])->assertSessionHasErrors('NIE');
        }
    }

    public function test_un_dni_que_ya_existe_no_se_repite(): void
    {
        $existente = Persona::whereNotNull('DNI')->value('DNI');

        $this->guardar(['DNI' => $existente])->assertSessionHasErrors('DNI');
    }

    public function test_la_fecha_de_nacimiento_no_puede_ser_futura(): void
    {
        $this->guardar(['DNI' => $this->dniValido(), 'fecha_nacimiento' => today()->addDay()->toDateString()])
            ->assertSessionHasErrors('fecha_nacimiento');
    }

    public function test_email_incorrecto(): void
    {
        $this->guardar(['DNI' => $this->dniValido(), 'email' => 'esto-no-es-un-email'])->assertSessionHasErrors('email');
    }

    public function test_campos_obligatorios(): void
    {
        $this->from(route('persona.crearPersona'))->post(route('persona.formularioPersona'), [])
            ->assertSessionHasErrors(['nombre', 'primer_apellido', 'fecha_nacimiento', 'genero', 'email', 'numero_seguridad_social', 'LOPD']);
    }

    public function test_la_letra_del_dni_tiene_que_ser_la_correcta(): void
    {
        $this->guardar(['DNI' => $this->dniConLetraMal($this->dniValido())])->assertSessionHasErrors('DNI');
    }

    public function test_la_letra_del_nie_tiene_que_ser_la_correcta(): void
    {
        // La letra correcta de X1234567 es la L
        $this->guardar(['NIE' => 'X1234567T'])->assertSessionHasErrors(['NIE' => 'La letra del NIE no es correcta.']);
    }
}
