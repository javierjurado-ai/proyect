<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Inicio y cierre de sesión */
class LoginTest extends TestCase
{
    private function usuarioConClave(string $usuario, string $clave): Usuario
    {
        $u = Usuario::where('usuario', $usuario)->firstOrFail();
        $u->forceFill(['contrasena' => Hash::make($clave)])->save();

        return $u;
    }

    public function test_con_la_contrasena_correcta_entra(): void
    {
        $u = $this->usuarioConClave('coordinador', 'clave-de-prueba');

        $this->postJson('/persona/iniciarSesion', ['usuario' => 'coordinador', 'contrasena' => 'clave-de-prueba'])
            ->assertOk()
            ->assertJsonStructure(['redirect']);

        $this->assertAuthenticatedAs($u);
    }

    public function test_con_la_contrasena_mal_no_entra(): void
    {
        $this->usuarioConClave('coordinador', 'clave-de-prueba');

        $this->postJson('/persona/iniciarSesion', ['usuario' => 'coordinador', 'contrasena' => 'otra'])
            ->assertStatus(401);

        $this->assertGuest();
    }

    public function test_un_usuario_que_no_existe_no_entra(): void
    {
        $this->postJson('/persona/iniciarSesion', ['usuario' => 'nadie', 'contrasena' => 'x'])->assertStatus(401);

        $this->assertGuest();
    }

    public function test_los_dos_campos_son_obligatorios(): void
    {
        $this->postJson('/persona/iniciarSesion', [])->assertStatus(422)->assertJsonValidationErrors(['usuario', 'contrasena']);
    }

    public function test_cerrar_sesion_vuelve_al_login(): void
    {
        $this->entrarComo('admin');

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_un_usuario_dado_de_baja_no_puede_entrar(): void
    {
        $this->markTestSkipped('PENDIENTE: el login no mira usuario.estado_usuario; un usuario en BAJA puede entrar. '
            . 'Quitad esta línea cuando AuthController::iniciarSesion lo compruebe.');

        $u = $this->usuarioConClave('comercial', 'clave-de-prueba');
        $u->forceFill(['estado_usuario' => 'BAJA'])->save();

        $this->postJson('/persona/iniciarSesion', ['usuario' => 'comercial', 'contrasena' => 'clave-de-prueba'])
            ->assertStatus(401);
        $this->assertGuest();
    }
}
