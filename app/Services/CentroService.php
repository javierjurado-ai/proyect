<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\Centro;
use App\Models\CentroContactos;
use App\Models\Empresa;
use App\Models\Enums\Contacto;
use App\Models\Enums\TipoCentro;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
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

    // Listado de la vista centro.indice. $filtros sale de filtrosDe(); sin filtros devuelve todo, como antes.
    public function listado(array $filtros = []): LengthAwarePaginator
    {
        $f = $filtros + ['centroNombre' => '', 'empresaNombre' => '', 'provincia' => '', 'municipio' => '',
            'codigoPostal' => '', 'tipoCentro' => ''];

        return Centro::with('empresa')
            ->when($f['centroNombre'] !== '', fn ($q) => $q->where('nombre', 'like', "%{$f['centroNombre']}%"))
            ->when($f['empresaNombre'] !== '', fn ($q) => $q->whereHas('empresa', fn ($e) => $e->where('nombre', 'like', "%{$f['empresaNombre']}%")))
            ->when($f['provincia'] !== '', fn ($q) => $q->where('provincia', 'like', "%{$f['provincia']}%"))
            ->when($f['municipio'] !== '', fn ($q) => $q->where('municipio', 'like', "%{$f['municipio']}%"))
            ->when($f['codigoPostal'] !== '', fn ($q) => $q->where('codigo_postal', 'like', "{$f['codigoPostal']}%"))
            ->when($f['tipoCentro'] !== '', fn ($q) => $q->where('tipo_centro', $f['tipoCentro']))
            ->orderBy('nombre')
            ->paginate(Paginacion::POR_PAGINA)
            ->withQueryString();
    }

    // Filtros de la barra del listado, ya limpios (lo que no es válido se ignora)
    public function filtrosDe(Request $request): array
    {
        return [
            'centroNombre'  => trim((string) $request->query('centro_nombre', '')),
            'empresaNombre' => trim((string) $request->query('empresa', '')),
            'provincia'     => trim((string) $request->query('provincia', '')),
            'municipio'     => trim((string) $request->query('municipio', '')),
            'codigoPostal'  => trim((string) $request->query('codigo_postal', '')),
            'tipoCentro'    => TipoCentro::tryFrom((string) $request->query('tipo_centro', ''))?->value ?? '',
        ];
    }

    // Opciones de los desplegables de la barra de filtros
    public function opcionesFiltro(): array
    {
        return [
            'centrosFiltro'     => Centro::orderBy('nombre')->pluck('nombre'),
            'empresasFiltro'    => Empresa::whereHas('centros')->orderBy('nombre')->pluck('nombre'),
            'provinciasFiltro'  => Centro::whereNotNull('provincia')->distinct()->orderBy('provincia')->pluck('provincia'),
            'municipiosFiltro'  => Centro::whereNotNull('municipio')->distinct()->orderBy('municipio')->pluck('municipio'),
            'tiposCentroFiltro' => collect(TipoCentro::cases())
                ->mapWithKeys(fn ($t) => [$t->value => ucfirst(strtolower($t->value))]),
        ];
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