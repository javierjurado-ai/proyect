<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\CursoDocente;
use App\Models\DocenteCalendario;
use App\Models\DocenteTutoria;
use App\Models\Persona;
use App\Models\TipoRetribucion;
use Illuminate\Support\Collection;

/**
 * Listado y ficha de los docentes: personas asignadas a algún curso (tabla curso_docente).
 */
class DocenteService
{
    /* ------------------------------------------------------------------ */
    /*  Listado y ficha                                                    */
    /* ------------------------------------------------------------------ */

    // Datos de la vista docente.index
    public function datosIndex(string $buscar, ?int $cursoId): array
    {
        $hoy = today()->toDateString();

        $docentes = Persona::query()
            // Solo las personas que están en curso_docente (del curso elegido, si hay filtro)
            ->whereIn('id', CursoDocente::select('persona_id')->when($cursoId, fn ($q) => $q->where('curso_id', $cursoId)))
            ->when($buscar !== '', fn ($q) => $this->filtroBusqueda($q, $buscar))
            ->withCount(['cursoDocentes as cursos_count'])
            ->withCount(['cursoDocentes as en_marcha_count' => fn ($q) => $q->whereDate('fecha_inicio', '<=', $hoy)->whereDate('fecha_fin', '>=', $hoy)])
            ->withSum('cursoDocentes as horas_total', 'numero_horas')
            ->orderBy('primer_apellido')->orderBy('segundo_apellido')->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        $cursos = $this->cursosParaFiltro();

        return compact('docentes', 'cursos', 'buscar', 'cursoId');
    }

    // Datos de la vista docente.visualizar: cursos que imparte, horario, tutorías y retribución.
    // Si no imparte ningún curso, 'asignaciones' viene vacío (el controlador da 404)
    public function datosVisualizar(Persona $persona): array
    {
        $asignaciones = CursoDocente::where('persona_id', $persona->id)
            ->with(['curso.formacion', 'empresa'])
            ->orderByDesc('fecha_inicio')
            ->get();

        if ($asignaciones->isEmpty()) {
            return ['persona' => $persona, 'asignaciones' => $asignaciones, 'horarios' => collect(), 'tutorias' => collect(), 'retribuciones' => collect()];
        }

        $ids = $asignaciones->pluck('id');

        // Agrupados por asignación (curso_docente_id) para pintarlos con su curso
        $horarios      = DocenteCalendario::whereIn('curso_docente_id', $ids)->get()->groupBy('curso_docente_id');
        $tutorias      = DocenteTutoria::whereIn('curso_docente_id', $ids)->get()->groupBy('curso_docente_id');
        $retribuciones = TipoRetribucion::whereIn('curso_docente_id', $ids)->orderByDesc('fecha')->get()->groupBy('curso_docente_id');

        return compact('persona', 'asignaciones', 'horarios', 'tutorias', 'retribuciones');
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

    // [id => "acción/grupo · formación"] de los cursos que tienen docentes
    private function cursosParaFiltro(): Collection
    {
        return Curso::with('formacion')
            ->whereIn('id', CursoDocente::select('curso_id'))
            ->orderByDesc('fecha_inicio')
            ->get()
            ->mapWithKeys(fn ($c) => [$c->id => $c->codigo_accion . '/' . $c->codigo_grupo . ' · ' . ($c->formacion?->nombre ?? 'Sin formación')]);
    }
}