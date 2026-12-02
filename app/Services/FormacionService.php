<?php

namespace App\Services;

use App\Models\Formacion;
use App\Models\Persona;
use App\Models\Rol;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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

    // Listado de la vista formacion.index, con el número de cursos de cada una
    public function paginar(): LengthAwarePaginator
    {
        return Formacion::withCount('cursos')->orderBy('nombre')->paginate(15);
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