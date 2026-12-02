<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\Persona;
use Illuminate\Support\Collection;

/**
 * Listado y ficha de los alumnos: personas apuntadas a algún curso (tabla curso_alumno).
 */
class AlumnoService
{
    /* ------------------------------------------------------------------ */
    /*  Listado y ficha                                                    */
    /* ------------------------------------------------------------------ */

    // Datos de la vista alumno.index
    public function datosIndex(string $buscar, ?int $cursoId): array
    {
        $alumnos = Persona::query()
            // Solo las personas que están en curso_alumno (del curso elegido, si hay filtro)
            ->whereIn('id', CursoAlumno::select('persona_id')->when($cursoId, fn ($q) => $q->where('curso_id', $cursoId)))
            ->when($buscar !== '', fn ($q) => $this->filtroBusqueda($q, $buscar))
            ->withCount(['cursoAlumno as cursos_count'])
            ->withCount(['cursoAlumno as diplomas_count' => fn ($q) => $q->where('diploma', 'SI')])
            ->with(['empresasComoAlumno:id,nombre'])
            ->orderBy('primer_apellido')->orderBy('segundo_apellido')->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        $cursos = $this->cursosParaFiltro();

        return compact('alumnos', 'cursos', 'buscar', 'cursoId');
    }

    // Cursos en los que está apuntada la persona, del más reciente al más antiguo
    public function inscripciones(Persona $persona): Collection
    {
        return CursoAlumno::where('persona_id', $persona->id)
            ->with(['curso.formacion', 'curso.calendario', 'empresa'])
            ->get()
            ->sortByDesc(fn ($i) => $i->curso?->fecha_inicio)
            ->values();
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Nombre, apellidos, nombre completo, DNI, NIE o email
    private function filtroBusqueda($q, string $buscar)
    {
        $like = '%' . $buscar . '%';

        return $q->where(fn ($w) => $w
            ->where('nombre', 'like', $like)
            ->orWhere('primer_apellido', 'like', $like)
            ->orWhere('segundo_apellido', 'like', $like)
            ->orWhereRaw("CONCAT_WS(' ', nombre, primer_apellido, segundo_apellido) LIKE ?", [$like])
            ->orWhere('DNI', 'like', $like)
            ->orWhere('NIE', 'like', $like)
            ->orWhere('email', 'like', $like));
    }

    // [id => "acción/grupo · formación"] de los cursos que tienen alumnos
    private function cursosParaFiltro(): Collection
    {
        return Curso::with('formacion')
            ->whereIn('id', CursoAlumno::select('curso_id'))
            ->orderByDesc('fecha_inicio')
            ->get()
            ->mapWithKeys(fn ($c) => [$c->id => $c->codigo_accion . '/' . $c->codigo_grupo . ' · ' . ($c->formacion?->nombre ?? 'Sin formación')]);
    }
}