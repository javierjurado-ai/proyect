<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Enums\Modalidad;
use App\Models\Formacion;
use App\Models\Persona;
use App\Models\Rol;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Listado, alta, edición y baja de las formaciones.
 *
 * Si la BD impide borrar (cursos asociados por clave foránea), eliminar() deja pasar la QueryException.
 */
class FormacionService
{
    /* ------------------------------------------------------------------ */
    /*  Consulta                                                           */
    /* ------------------------------------------------------------------ */

    // Listado de la vista formacion.index, con el número de cursos de cada una.
    // $filtros sale de filtrosDe(); sin filtros devuelve el listado completo, como antes.
    public function paginar(array $filtros = []): LengthAwarePaginator
    {
        $f = $filtros + ['formacionNombre' => '', 'codigoAccion' => '', 'activo' => '',
            'fInicio' => '', 'fFin' => '', 'empresaFormadora' => '', 'modalidad' => ''];

        // Filtros de sus cursos: sale la formación si tiene algún curso que los cumpla
        $hayFiltroCurso = $f['fInicio'] !== '' || $f['fFin'] !== '' || $f['empresaFormadora'] !== '' || $f['modalidad'] !== '';

        return Formacion::withCount('cursos')
            ->when($f['formacionNombre'] !== '', fn ($q) => $q->where('nombre', 'like', "%{$f['formacionNombre']}%"))
            ->when($f['codigoAccion'] !== '', fn ($q) => $q->where('codigo_accion', 'like', "%{$f['codigoAccion']}%"))
            ->when($f['activo'] !== '', fn ($q) => $q->where('activo', (int) $f['activo']))
            ->when($hayFiltroCurso, fn ($q) => $q->whereHas('cursos', function ($c) use ($f) {
                // Mismo criterio de fechas que en Cursos: el curso se solapa con el periodo
                $c->when($f['fInicio'] !== '', fn ($s) => $s->whereDate('fecha_fin', '>=', $f['fInicio']))
                    ->when($f['fFin'] !== '', fn ($s) => $s->whereDate('fecha_inicio', '<=', $f['fFin']))
                    ->when($f['empresaFormadora'] !== '', fn ($s) => $s->whereHas('empresa', fn ($e) => $e->where('nombre', 'like', "%{$f['empresaFormadora']}%")))
                    ->when($f['modalidad'] !== '', fn ($s) => $s->where('modalidad', $f['modalidad']));
            }))
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();
    }

    // Filtros de la barra del listado, ya limpios (lo que no es válido se ignora)
    public function filtrosDe(Request $request): array
    {
        return [
            'formacionNombre'  => trim((string) $request->query('formacion_nombre', '')),
            'codigoAccion'     => trim((string) $request->query('codigo_accion', '')),
            'activo'           => in_array($request->query('activo'), ['1', '0'], true) ? $request->query('activo') : '',
            'fInicio'          => trim((string) $request->query('fecha_inicio', '')),
            'fFin'             => trim((string) $request->query('fecha_fin', '')),
            'empresaFormadora' => trim((string) $request->query('empresa_formadora', '')),
            'modalidad'        => Modalidad::tryFrom((string) $request->query('modalidad', ''))?->value ?? '',
        ];
    }

    // Opciones de los desplegables de la barra de filtros
    public function opcionesFiltro(): array
    {
        return [
            'formacionesFiltro' => Formacion::orderBy('nombre')->pluck('nombre'),
            'empresasFiltro'    => Empresa::whereHas('cursos')->orderBy('nombre')->pluck('nombre'),
            'modalidadesFiltro' => collect(Modalidad::cases())
                ->mapWithKeys(fn ($m) => [$m->value => ucfirst(strtolower($m->value))]),
        ];
    }

    public function listar(): Collection
    {
        return Formacion::all();
    }

    public function buscar($id): ?Formacion
    {
        return Formacion::find($id);
    }

    // [rol, nombre completo] de quien entra; null si no tiene rol o no existe su persona
    public function rolYNombre(?int $personaId): ?array
    {
        $rol     = $personaId ? Rol::principal($personaId) : null;
        $persona = $personaId ? Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId) : null;

        if (! $rol || ! $persona) {
            return null;
        }

        $nombre = collect([$persona->nombre, $persona->primer_apellido, $persona->segundo_apellido])->filter()->implode(' ');

        return [$rol, $nombre];
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    public function crear(array $datos): Formacion
    {
        return Formacion::create($datos);
    }

    public function actualizar(Formacion $formacion, array $datos): Formacion
    {
        $formacion->update($datos);

        return $formacion;
    }

    public function eliminar(Formacion $formacion): void
    {
        $formacion->delete();
    }

    /* ------------------------------------------------------------------ */
    /*  Validación                                                         */
    /* ------------------------------------------------------------------ */

    // Columnas de la tabla formacion (ya no tiene 'modalidad' ni 'sector')
    public static function reglas(): array
    {
        return [
            'nombre'        => 'required|string|max:100',
            'codigo_accion' => 'nullable|integer|min:1',   // int NULL en la BD
            'horas_totales' => 'nullable|numeric|min:1|max:9999',
            'activo'        => 'nullable|boolean',
        ];
    }
}