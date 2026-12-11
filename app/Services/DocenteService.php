<?php

namespace App\Services;

use App\Models\Enums\TipoRol;

use App\Support\Paginacion;
use App\Models\Curso;
use App\Models\CursoDocente;
use App\Models\DocenteCalendario;
use App\Models\DocenteTutoria;
use App\Models\Empresa;
use App\Models\Formacion;
use App\Models\Persona;
use App\Models\TipoRetribucion;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Listado y ficha de los docentes: personas asignadas a algún curso (tabla curso_docente).
 */
class DocenteService
{
    public function __construct(private ContratoDocenteService $contratos) {}

    /* ------------------------------------------------------------------ */
    /*  Listado y ficha                                                    */
    /* ------------------------------------------------------------------ */

    // Datos de la vista docente.indice. $filtros (opcional) sale de filtrosDe(): fechas, formación, empresa y estado
    public function datosindice(string $buscar, ?int $cursoId, array $filtros = []): array
    {
        $hoy = today()->toDateString();
        $f   = $filtros + ['situacion' => '', 'fInicio' => '', 'fFin' => '', 'formacionNombre' => '', 'empresaNombre' => '', 'estado' => ''];

        // Asignaciones que cumplen los filtros: todos deben cumplirse en la misma asignación
        $asignaciones = CursoDocente::select('persona_id')
            ->when($cursoId, fn ($q) => $q->where('curso_id', $cursoId))
            // Mismo criterio de fechas que en Cursos: la asignación se solapa con el periodo
            ->when($f['fInicio'] !== '', fn ($q) => $q->whereDate('fecha_fin', '>=', $f['fInicio']))
            ->when($f['fFin'] !== '', fn ($q) => $q->whereDate('fecha_inicio', '<=', $f['fFin']))
            ->when($f['estado'] === 'en_marcha', fn ($q) => $q->whereDate('fecha_inicio', '<=', $hoy)->whereDate('fecha_fin', '>=', $hoy))
            ->when($f['estado'] === 'proximos', fn ($q) => $q->whereDate('fecha_inicio', '>', $hoy))
            ->when($f['estado'] === 'terminados', fn ($q) => $q->whereDate('fecha_fin', '<', $hoy))
            ->when($f['empresaNombre'] !== '', fn ($q) => $q->whereHas('empresa', fn ($e) => $e->where('nombre', 'like', "%{$f['empresaNombre']}%")))
            ->when($f['formacionNombre'] !== '', fn ($q) => $q->whereHas('curso.formacion', fn ($x) => $x->where('nombre', 'like', "%{$f['formacionNombre']}%")));

        $docentes = Persona::query()
            // Solo las personas que están en curso_docente (que cumplan los filtros, si hay)
            ->whereIn('id', $asignaciones)
            // Situación: por defecto solo los de alta
            ->tap(fn ($q) => app(EstadoRolService::class)->filtrarSituacion($q, TipoRol::Docente, $f['situacion']))
            ->with(['roles' => fn ($q) => $q->where('rol.rol', 'DOCENTE')])
            ->when($buscar !== '', fn ($q) => $this->filtroBusqueda($q, $buscar))
            ->withCount(['cursoDocentes as cursos_count'])
            ->withCount(['cursoDocentes as en_marcha_count' => fn ($q) => $q->whereDate('fecha_inicio', '<=', $hoy)->whereDate('fecha_fin', '>=', $hoy)])
            ->withSum('cursoDocentes as horas_total', 'numero_horas')
            ->orderBy('primer_apellido')->orderBy('segundo_apellido')->orderBy('nombre')
            ->paginate(Paginacion::POR_PAGINA)
            ->withQueryString();

        $cursos = $this->cursosParaFiltro();

        // Opciones de los desplegables: solo formaciones y empresas que tienen docentes
        $formacionesFiltro = Formacion::whereHas('cursos', fn ($c) => $c->whereIn('id', CursoDocente::select('curso_id')))
            ->orderBy('nombre')->pluck('nombre');
        $empresasFiltro = Empresa::whereIn('id', CursoDocente::select('empresa_id'))->orderBy('nombre')->pluck('nombre');

        return array_merge(compact('docentes', 'cursos', 'buscar', 'cursoId', 'formacionesFiltro', 'empresasFiltro'), $f);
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
            'estado'          => in_array($request->query('estado'), ['en_marcha', 'proximos', 'terminados'], true) ? $request->query('estado') : '',
        ];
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
            return ['persona' => $persona, 'asignaciones' => $asignaciones, 'horarios' => collect(), 'tutorias' => collect(), 'retribuciones' => collect(), 'contratos' => []];
        }

        $ids = $asignaciones->pluck('id');

        // Agrupados por asignación (curso_docente_id) para pintarlos con su curso
        $horarios      = DocenteCalendario::whereIn('curso_docente_id', $ids)->get()->groupBy('curso_docente_id');
        $tutorias      = DocenteTutoria::whereIn('curso_docente_id', $ids)->get()->groupBy('curso_docente_id');
        $retribuciones = TipoRetribucion::whereIn('curso_docente_id', $ids)->orderByDesc('fecha')->get()->groupBy('curso_docente_id');

        // Contratos (uno por empresa mientras sigan en vigor) con sus cursos y cambios de horas
        $contratos = $this->contratos->datosFicha($persona, $asignaciones);

        return compact('persona', 'asignaciones', 'horarios', 'tutorias', 'retribuciones', 'contratos');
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