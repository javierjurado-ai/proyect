<?php

namespace App\Services;

use App\Models\Enums\TipoRol;

use App\Support\Paginacion;
use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\Empresa;
use App\Models\Formacion;
use App\Models\Persona;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Listado y ficha de los alumnos: personas apuntadas a algún curso (tabla curso_alumno).
 */
class AlumnoService
{
    /* ------------------------------------------------------------------ */
    /*  Listado y ficha                                                    */
    /* ------------------------------------------------------------------ */

    // Datos de la vista alumno.indice. $filtros (opcional) sale de filtrosDe(): fechas, formación, empresa y diploma
    public function datosindice(string $buscar, ?int $cursoId, array $filtros = [], ?int $coordinadorId = null): array
    {
        $f = $filtros + ['situacion' => '', 'fInicio' => '', 'fFin' => '', 'formacionNombre' => '', 'empresaNombre' => '', 'diploma' => ''];

        $misCursos = fn($q) => $q->when($coordinadorId, fn($s) => $s->whereHas(
            'curso',
            fn($c) => $c->vigentes()
                ->whereHas('contactos', fn($x) => $x->where('persona_id', $coordinadorId))
        ));

        // Inscripciones que cumplen los filtros: todos deben cumplirse en la misma inscripción
        $inscripciones = CursoAlumno::select('persona_id')
            ->tap($misCursos)
            ->when($cursoId, fn($q) => $q->where('curso_id', $cursoId))
            ->when($f['diploma'] !== '', fn($q) => $q->where('diploma', $f['diploma']))
            ->when($f['empresaNombre'] !== '', fn($q) => $q->whereHas('empresa', fn($e) => $e->where('nombre', 'like', "%{$f['empresaNombre']}%")))
            ->when($f['fInicio'] !== '' || $f['fFin'] !== '' || $f['formacionNombre'] !== '', fn($q) => $q->whereHas('curso', function ($c) use ($f) {
                // Mismo criterio de fechas que en Cursos: el curso se solapa con el periodo
                $c->when($f['fInicio'] !== '', fn($s) => $s->whereDate('fecha_fin', '>=', $f['fInicio']))
                    ->when($f['fFin'] !== '', fn($s) => $s->whereDate('fecha_inicio', '<=', $f['fFin']))
                    ->when($f['formacionNombre'] !== '', fn($s) => $s->whereHas('formacion', fn($x) => $x->where('nombre', 'like', "%{$f['formacionNombre']}%")));
            }));

        $alumnos = Persona::query()
            // Solo las personas que están en curso_alumno (que cumplan los filtros, si hay)
            ->whereIn('id', $inscripciones)
            // Situación: por defecto solo los de alta
            ->tap(fn($q) => app(EstadoRolService::class)->filtrarSituacion($q, TipoRol::Alumno, $f['situacion']))
            ->when($buscar !== '', fn($q) => $this->filtroBusqueda($q, $buscar))
            ->withCount(['cursoAlumno as cursos_count' => $misCursos])
            ->withCount(['cursoAlumno as diplomas_count' => fn($q) => $misCursos($q)->where('diploma', 'SI')])
            ->with(['empresasComoAlumno:id,nombre', 'roles' => fn($q) => $q->where('rol.rol', 'ALUMNO')])
            ->orderBy('primer_apellido')->orderBy('segundo_apellido')->orderBy('nombre')
            ->paginate(Paginacion::POR_PAGINA)
            ->withQueryString();

        $cursos = $this->cursosParaFiltro();

        // Opciones de los desplegables: solo formaciones y empresas que tienen alumnos
        $formacionesFiltro = Formacion::whereHas('cursos', fn($c) => $c->whereIn('id', CursoAlumno::select('curso_id')->tap($misCursos)))
            ->orderBy('nombre')->pluck('nombre');
        $empresasFiltro = Empresa::whereIn('id', CursoAlumno::select('empresa_id')->tap($misCursos))
            ->orderBy('nombre')->pluck('nombre');

        return array_merge(compact('alumnos', 'cursos', 'buscar', 'cursoId', 'formacionesFiltro', 'empresasFiltro'), $f);
    }

    // Filtros nuevos de la barra (buscar y curso ya los recibe datosindice), ya limpios
    public function filtrosDe(Request $request): array
    {
        return [
            'situacion'       => app(EstadoRolService::class)->situacionDe($request->query('situacion')),
            'fInicio'         => trim((string) $request->query('fecha_inicio', '')),
            'fFin'            => trim((string) $request->query('fecha_fin', '')),
            'formacionNombre' => trim((string) $request->query('formacion_nombre', '')),
            'empresaNombre'   => trim((string) $request->query('empresa', '')),
            'diploma'         => in_array($request->query('diploma'), ['SI', 'NO'], true) ? $request->query('diploma') : '',
        ];
    }

    // Cursos en los que está apuntada la persona, del más reciente al más antiguo
    public function inscripciones(Persona $persona, ?int $coordinadorId = null): Collection
    {
        return CursoAlumno::where('persona_id', $persona->id)
            ->when($coordinadorId, fn($q) => $q->whereHas(
                'curso',
                fn($c) => $c->vigentes()
                    ->whereHas('contactos', fn($x) => $x->where('persona_id', $coordinadorId))
            ))
            ->with(['curso.formacion', 'curso.calendario', 'empresa'])
            ->get()
            ->sortByDesc(fn($i) => $i->curso?->fecha_inicio)
            ->values();
    }
    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Nombre, apellidos, nombre completo, DNI, NIE o email
    private function filtroBusqueda($q, string $buscar)
    {
        $like = '%' . $buscar . '%';

        return $q->where(fn($w) => $w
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
            ->mapWithKeys(fn($c) => [$c->id => $c->codigo_accion . '/' . $c->codigo_grupo . ' · ' . ($c->formacion?->nombre ?? 'Sin formación')]);
    }
}
