<?php

namespace App\Services;

use App\Models\Centro;
use App\Models\CentroContactos;
use App\Models\Empresa;
use App\Models\Enums\Contacto;
use App\Models\Enums\TipoCentro;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Listado, ficha, alta, edición y baja de los centros y alta de sus contactos.
 *
 * Si la BD impide borrar (claves foráneas), eliminar() deja pasar la QueryException.
 */
class CentroService
{
    /* ------------------------------------------------------------------ */
    /*  Listado y ficha                                                    */
    /* ------------------------------------------------------------------ */

    public function listado(): LengthAwarePaginator
    {
        return Centro::with('empresa')->orderBy('nombre')->paginate(15);
    }

    // Datos de la vista centro.visualizar (menos rol y nombre)
    public function datosFicha(Centro $centro): array
    {
        $centro->load(['empresa', 'contactos']);

        return compact('centro');
    }

    // Datos de la sub-tabla de aulas (pestaña "Aulas")
    public function datosAulas(Centro $centro): array
    {
        $centro->load('aulas.curso.formacion');
        $aulas = $centro->aulas;

        return compact('aulas', 'centro');
    }

    /* ------------------------------------------------------------------ */
    /*  Desplegables                                                       */
    /* ------------------------------------------------------------------ */

    // [id => nombre] de empresas y [valor => texto] de tipos de centro
    public function desplegables($rol): array
    {
        // Solo las empresas que ve su rol (coordinador: formadoras y clientes; administrador: todas)
        $empresas = Empresa::visiblesPara($rol)->orderBy('nombre')->pluck('nombre', 'id');

        $tiposCentro = $this->opciones(TipoCentro::class);

        return compact('empresas', 'tiposCentro');
    }

    // Desplegables del formulario de contacto de centro
    public function desplegablesContacto(): array
    {
        $centros = Centro::orderBy('nombre')->pluck('nombre', 'id');

        $tiposContacto = $this->opciones(Contacto::class);

        return compact('centros', 'tiposContacto');
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    public function crear(array $datos): Centro
    {
        // numero_total_aula es NOT NULL en la BD y el formulario no lo envía
        $datos['numero_total_aula'] ??= 0;

        return Centro::create($datos);
    }

    public function actualizar(Centro $centro, array $datos): void
    {
        // Si no llega, se conserva el que tenía
        $datos['numero_total_aula'] ??= $centro->numero_total_aula ?? 0;

        $centro->update($datos);
    }

    public function eliminar(Centro $centro): void
    {
        $centro->delete();
    }

    public function crearContacto(array $datos): CentroContactos
    {
        return CentroContactos::create($datos);
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // [VALOR => 'Valor'] para los desplegables
    private function opciones(string $enum): Collection
    {
        return collect($enum::cases())
            ->mapWithKeys(fn ($c) => [$c->value => ucfirst(strtolower($c->value))]);
    }
}