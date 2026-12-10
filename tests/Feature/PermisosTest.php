<?php

namespace Tests\Feature;

use App\Models\Rol;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Cada rol solo entra en lo suyo.
 * Las rutas con middleware rol:X,Y rechazan (redirigen al inicio o dan 403) a quien no tiene ninguno de esos roles.
 */
class PermisosTest extends TestCase
{
    public static function roles(): array
    {
        return array_combine(self::USUARIOS, array_map(fn ($u) => [$u], self::USUARIOS));
    }

    #[DataProvider('roles')]
    public function test_no_entra_en_secciones_de_otros_roles(string $usuario): void
    {
        $roles = Rol::dePersona($this->entrarComo($usuario)->persona_id)->all();
        $colados = [];

        foreach (Route::getRoutes() as $ruta) {
            $listas = $this->rolesDeLaRuta($ruta->gatherMiddleware());
            // Hay que pasar todos los rol: de la ruta (grupos dentro de grupos); se busca uno que no pase
            $noPasa = collect($listas)->first(fn ($lista) => ! array_intersect($roles, $lista));

            if (! in_array('GET', $ruta->methods(), true) || $noPasa === null || str_contains($ruta->uri(), '{')) {
                continue;
            }
            $permitidos = $noPasa;

            $codigo = $this->get('/' . $ruta->uri())->getStatusCode();
            if ($codigo === 200) {
                $colados[] = '/' . $ruta->uri() . '  (solo ' . implode(', ', $permitidos) . ')';
            }
        }

        $this->assertSame([], $colados, "«{$usuario}» entra en páginas que no son de su rol:\n" . implode("\n", $colados));
    }

    public function test_el_comercial_no_ve_alumnos_ni_docentes(): void
    {
        $this->entrarComo('comercial');

        foreach (['/view/alumnos', '/view/docentes'] as $url) {
            $this->assertNotSame(200, $this->get($url)->getStatusCode(), "El comercial no debería entrar en {$url}");
        }
    }

    // (Empresas sí: el logista ve sus proveedores)
    public function test_el_logista_no_ve_presupuestos_cursos_ni_usuarios(): void
    {
        $this->entrarComo('logista');

        foreach (['/view/listadoPresupuesto', '/view/formulario/crearTablaCurso', '/view/persona'] as $url) {
            $this->assertNotSame(200, $this->get($url)->getStatusCode(), "El logista no debería entrar en {$url}");
        }
    }

    public function test_usuarios_solo_para_administrador_y_coordinador(): void
    {
        foreach (['comercial', 'logista'] as $usuario) {
            $this->entrarComo($usuario);
            $this->assertNotSame(200, $this->get('/view/persona')->getStatusCode(), "«{$usuario}» no debería entrar en Usuarios");
        }

        foreach (['admin', 'coordinador'] as $usuario) {
            $this->entrarComo($usuario);
            $this->get('/view/persona')->assertOk();
        }
    }

    /** Listas de roles de cada middleware rol:X,Y de la ruta (vacío si no limita por rol) */
    private function rolesDeLaRuta(array $middleware): array
    {
        $listas = [];
        foreach ($middleware as $m) {
            if (is_string($m) && str_starts_with($m, 'rol:')) {
                $listas[] = array_map('strtoupper', explode(',', substr($m, 4)));
            }
        }

        return $listas;
    }
}
