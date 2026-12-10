<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Prueba de humo: entra con cada rol y abre todas las páginas (rutas GET).
 * Ninguna puede dar un error 500. Las rutas con {id}, {curso}... se prueban con ids reales de la BD.
 *
 * No comprueba qué se ve en cada página, solo que carga (o que redirige / niega el permiso).
 */
class PaginasTest extends TestCase
{
    /** Rutas que no son páginas (descargas, API, ficheros...) o que no se pueden abrir sin más */
    private const SALTAR = [
        'api/', 'broadcasting', 'sanctum', 'storage', 'up', 'chat', 'probar-logistica',
        'persona/iniciarSesion', 'firmado', 'justificante', 'documentos', 'fundae/xml', 'firmas/{dia}',
    ];

    /**
     * Fallos conocidos, pendientes de arreglar. Mientras estén aquí no rompen la prueba;
     * cuando se arreglen, quitadlos de la lista para que la prueba los vigile.
     */
    private const PENDIENTES = [
        'view/fundae/exportar' => 'Falta la vista resources/views/fundae/exportar.blade.php',
    ];

    /** Tabla de la que sacar el {id} según la ruta */
    private const TABLA_DEL_ID = [
        'aula/' => 'aulas', 'view/albaran/' => 'movimiento_almacen', 'view/almacen/' => 'almacen',
        'view/articulos/' => 'articulo', 'view/compras/' => 'factura_empresa_proveedora',
        'view/creditos/' => 'credito_formativo', 'view/facturas/' => 'factura', 'view/formulario/crearTabla' => 'curso',
        'editarCurso' => 'curso', 'editarCentro' => 'centro', 'editarEmpresa' => 'empresa',
        'editarFormacion' => 'formacion', 'view/formacion/' => 'formacion', 'editarPresupuesto' => 'presupuesto',
        'formularioPersona/' => 'persona', 'view/pedidosLogistica/' => 'peticiones_logistica',
        'view/presupuesto/' => 'presupuesto', 'view/recibis/' => 'recibi_material', 'view/unidades/' => 'articulo_serie',
        'factura/' => 'factura', 'facturaProveedora/' => 'factura_empresa_proveedora', 'persona/' => 'persona',
    ];

    public static function roles(): array
    {
        return array_combine(self::USUARIOS, array_map(fn ($u) => [$u], self::USUARIOS));
    }

    #[DataProvider('roles')]
    public function test_ninguna_pagina_da_error_500(string $usuario): void
    {
        $this->entrarComo($usuario);

        $fallos = [];
        foreach ($this->urls() as $url) {
            $respuesta = $this->get('/' . ltrim($url, '/'));

            if ($respuesta->getStatusCode() >= 500) {
                $mensaje = $respuesta->exception?->getMessage() ?? '';
                $fallos[] = "/{$url}  →  " . mb_substr($mensaje, 0, 200);
            }
        }

        $this->assertSame([], $fallos, "Páginas con error 500 entrando como «{$usuario}»:\n" . implode("\n", $fallos));
    }

    public function test_sin_iniciar_sesion_se_va_al_login(): void
    {
        foreach (['/view/inicio', '/view/alumnos', '/view/listadoPresupuesto', '/view/articulos'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    /* ------------------------------------------------------------------ */

    /** URLs que hay que probar: todas las rutas GET con sus parámetros ya rellenados */
    private function urls(): array
    {
        $urls = [];

        foreach (Route::getRoutes() as $ruta) {
            $uri = $ruta->uri();

            if (! in_array('GET', $ruta->methods(), true) || $this->saltar($uri) || isset(self::PENDIENTES[$uri])) {
                continue;
            }
            if (! in_array('auth', $ruta->gatherMiddleware(), true)) {
                continue; // solo las páginas de dentro de la aplicación
            }

            array_push($urls, ...$this->rellenar($uri));
        }

        return array_values(array_unique($urls));
    }

    private function saltar(string $uri): bool
    {
        foreach (self::SALTAR as $trozo) {
            if (str_starts_with($uri, $trozo) || str_contains($uri, $trozo)) {
                return true;
            }
        }

        return str_ends_with($uri, 'anexo/{modificacion}');
    }

    /** Sustituye cada {parámetro} por ids reales (varias combinaciones si hay) */
    private function rellenar(string $uri): array
    {
        preg_match_all('/\{([^}]+)\}/', $uri, $m);
        $combinaciones = [$uri];

        foreach ($m[1] as $parametro) {
            $nuevas = [];
            foreach ($combinaciones as $url) {
                foreach ($this->valores($parametro, $url) as $valor) {
                    $nuevas[] = str_replace('{' . $parametro . '}', (string) $valor, $url);
                }
            }
            $combinaciones = $nuevas;
        }

        return $combinaciones;
    }

    /** Valores para un parámetro de la ruta */
    private function valores(string $parametro, string $url): array
    {
        $primero = fn (string $sql) => array_values(array_filter([DB::scalar($sql)]));

        return match (rtrim($parametro, '?')) {
            // Todos los cursos: cada uno puede estar en un estado distinto (no iniciado, finalizado, cancelado...)
            'curso'        => DB::table('curso')->orderBy('id')->pluck('id')->all(),
            'persona'      => array_values(array_unique(array_filter([
                DB::scalar('select min(id) from persona'),
                DB::scalar('select min(persona_id) from curso_docente'),
                DB::scalar('select min(persona_id) from curso_alumno'),
            ]))),
            'centro', 'centro_id' => $primero('select min(id) from centro'),
            'empresa'      => DB::table('empresa')->orderBy('id')->limit(3)->pluck('id')->all(),
            'ticket'       => $primero('select min(id) from peticion_ticket'),
            'modificacion' => $primero('select min(id) from curso_docente_modificacion'),
            'contrato'     => $primero('select min(id) from contrato_docente'),
            'asignacion'   => $primero('select min(id) from curso_docente'),
            'dia'          => preg_match('#curso/(\d+)/#', $url, $c)
                ? $primero('select min(id) from curso_calendario where curso_id = ' . (int) $c[1]) : [],
            'id'           => ($tabla = $this->tablaDelId($url)) ? $primero("select min(id) from `{$tabla}`") : [],
            default        => [],
        };
    }

    private function tablaDelId(string $url): ?string
    {
        foreach (self::TABLA_DEL_ID as $trozo => $tabla) {
            if (str_contains($url, $trozo)) {
                return $tabla;
            }
        }

        return null;
    }
}
