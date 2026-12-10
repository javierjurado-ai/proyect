<?php

/*
|--------------------------------------------------------------------------
| Base de datos de los tests
|--------------------------------------------------------------------------
| Por defecto los tests usan la misma BD que la aplicación (DB_DATABASE del .env) y NO borran nada:
| cada test va dentro de una transacción (DatabaseTransactions) que se deshace al terminar.
|
| Si la BD se llama ...._test (por ejemplo, poniendo DB_DATABASE=cursos_bonificados_test en phpunit.xml),
| se trata como BD de usar y tirar: se crea si no existe, se vacía, se crea con tests/bd/estructura.sql
| y se llena con los seeders. Solo se borra una BD cuyo nombre termine en _test.
*/

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$conexion = config('database.default');
$cfg      = config("database.connections.$conexion");
$nombre   = (string) ($cfg['database'] ?? '');

if (! str_ends_with($nombre, '_test')) {
    // BD de trabajo: se usa tal cual, sin tocar nada (cada test se deshace al acabar)
    fwrite(STDOUT, "\nTests contra la BD «{$nombre}» (sin borrar nada: cada test se deshace al acabar).\n");

    // Los tests que crean datos los deshacen, pero MariaDB no devuelve los contadores de ids (AUTO_INCREMENT).
    // Se apuntan al empezar y, al terminar todos los tests, se dejan como estaban.
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s', $cfg['host'], $cfg['port'], $nombre),
        $cfg['username'],
        $cfg['password']
    );
    $contadores = $pdo->query("SELECT TABLE_NAME, AUTO_INCREMENT FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND AUTO_INCREMENT IS NOT NULL")->fetchAll(PDO::FETCH_KEY_PAIR);

    register_shutdown_function(function () use ($pdo, $contadores) {
        $ahora = $pdo->query("SELECT TABLE_NAME, AUTO_INCREMENT FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND AUTO_INCREMENT IS NOT NULL")->fetchAll(PDO::FETCH_KEY_PAIR);

        foreach ($contadores as $tabla => $valor) {
            if (isset($ahora[$tabla]) && (int) $ahora[$tabla] !== (int) $valor) {
                $pdo->exec("ALTER TABLE `{$tabla}` AUTO_INCREMENT = " . (int) $valor);
            }
        }
    });
    $app->flush();
    \Illuminate\Foundation\Bootstrap\HandleExceptions::flushState();

    return;
}

// ---- A partir de aquí, solo para una BD ..._test (de usar y tirar) ----

// 1. Crear la BD si no existe (conexión al servidor sin elegir BD)
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s', $cfg['host'], $cfg['port']),
    $cfg['username'],
    $cfg['password']
);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$nombre}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
DB::purge($conexion);

// 2. Tablas desde cero con la estructura real
Schema::disableForeignKeyConstraints();
Schema::dropAllTables();
DB::unprepared(file_get_contents(__DIR__ . '/bd/estructura.sql'));
Schema::enableForeignKeyConstraints();

// 3. Datos de prueba
Artisan::call('db:seed', ['--force' => true]);

// Deja PHP como estaba: esta app solo servía para preparar la BD (si no, PHPUnit marca los tests como «risky»)
$app->flush();
\Illuminate\Foundation\Bootstrap\HandleExceptions::flushState();
