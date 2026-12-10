<?php

namespace Tests;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * Base de todos los tests.
 * La BD de pruebas ya viene creada y con los datos de los seeders (tests/bootstrap.php);
 * cada test va en una transacción que se deshace al terminar.
 */
abstract class TestCase extends BaseTestCase
{
    use DatabaseTransactions;

    /** Usuarios que crean los seeders, uno por rol (contraseña: la del seeder; aquí no hace falta) */
    public const USUARIOS = ['admin', 'coordinador', 'comercial', 'logista'];

    /** Entra en la aplicación con uno de los usuarios de los seeders. */
    protected function entrarComo(string $usuario): Usuario
    {
        $u = Usuario::where('usuario', $usuario)->firstOrFail();
        $this->actingAs($u);

        return $u;
    }
}
