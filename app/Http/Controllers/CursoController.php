<?php

namespace App\Http\Controllers;

use App\Models\Aula;
use App\Models\Centro;
use App\Models\Curso;
use App\Models\CursoCalendario;
use App\Models\Empresa;
use App\Models\Enums\Categoria;
use App\Models\Enums\AreaFuncional;
use App\Models\Enums\CategoriaProfesional;
use App\Models\Enums\EstadoAula;
use App\Models\Enums\EstadoCurso;
use App\Models\Enums\LOPD;
use App\Models\Enums\Modalidad;
use App\Models\Enums\NivelEstudio;
use App\Models\Enums\TipoContrato;
use App\Models\Enums\TipoRol;
use App\Models\Enums\Turno;
use App\Models\Enums\UsoAula;
use App\Models\Persona;
use App\Rules\Iban;
use App\Services\CursoService;
use App\Services\ImportacionAlumnosService;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Throwable;
use Illuminate\Routing\Controller;

class CursoController extends Controller
{
    public function __construct(private CursoService $cursoService) {}

    ///////////////////Listado y ficha////////////////////////

    public function crearTabla(Request $request)
    {
        try {
            $personaId = Auth::user()->persona_id;
            ['rol' => $rol, 'nombre' => $nombre] = $this->datosUsuario();

            if (! $rol || ! $this->cursoService->existePersona($personaId)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors(['usuario' => 'No tienes acceso a la página.']);
            }

            $filtros = $this->cursoService->filtros($request->query());
            $puedeGestionar = in_array($rol, [TipoRol::Administrador->value, TipoRol::Coordinador->value], true);

            return view('curso.indice', array_merge(
                $filtros,
                $this->cursoService->listado($filtros, $rol, $personaId),
                $this->cursoService->opcionesFiltro(),
                compact('rol', 'nombre', 'puedeGestionar')
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de cursos.');
        }
    }

    public function visualizarCurso(Request $request, Curso $curso)
    {
        try {
            ['rol' => $rol, 'nombre' => $nombre] = $this->datosUsuario();
            if ($rol === 'SUPERADMINISTRADOR') {
                $rol = 'ADMINISTRADOR';
            }
            return view('curso.visualizar', array_merge(
                $this->cursoService->datosVisualizacion($curso, $rol, $request->integer('sesion')),
                compact('nombre')
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el curso.');
        }
    }

    public function crearTablaPorDocente($id)
    {
        $curso = Curso::with('formacion')->findOrFail($id);

        try {
            $docentes = $this->cursoService->docentesDeCurso($curso);

            return view('docente.tabla', compact('docentes', 'curso'));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los docentes.');
        }
    }

    public function crearTablaPorAlumno($id)
    {
        $curso = Curso::with('formacion')->findOrFail($id);

        try {
            $alumnos = $this->cursoService->alumnosDeCurso($curso);

            return view('alumno.tabla', compact('alumnos', 'curso'));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los alumnos.');
        }
    }

    ///////////////////Alumnos y docentes del curso////////////////////////

    public function agregarAlumnos(Curso $curso)
    {
        if (in_array($curso->estado(), [EstadoCurso::Finalizado, EstadoCurso::Cancelado], true)) {
            return redirect()->route('curso.visualizar', $curso)->with('error', 'No se pueden añadir alumnos a un curso terminado o cancelado.');
        }

        try {
            return view('curso.tablaAlumno', $this->cursoService->datosAgregarAlumnos($curso, Auth::user()->persona_id));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de alumnos.');
        }
    }

    public function agregarDocentes(Curso $curso)
    {
        if (in_array($curso->estado(), [\App\Models\Enums\EstadoCurso::Finalizado, \App\Models\Enums\EstadoCurso::Cancelado], true)) {
            return redirect()->route('curso.visualizar', $curso)->with('error', 'No se pueden añadir docentes a un curso terminado o cancelado.');
        }

        try {
            return view('curso.tablaDocente', $this->cursoService->datosAgregarDocentes($curso, Auth::user()->persona_id));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de docentes.');
        }
    }

    // Añade el rol DOCENTE a la persona (API)
    public function agregarRolDocente($id)
    {
        $persona = Persona::findOrFail($id);

        try {
            return response()->json($this->cursoService->agregarRolDocente($persona), 201);
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se ha podido añadir el rol de docente.');
        }
    }

    // Asigna un docente a un curso (API)
    public function agregarCursoDocente(Request $request, $id)
    {
        $request->merge(['IBAN' => $this->normalizarIban($request->input('IBAN'))]);
        $curso = Curso::find($request->integer('curso_id')); // si no existe, avisa la regla de curso_id

        $datos = $request->validate([
            'curso_id'           => 'required|integer|exists:curso,id',
            'empresa_id'         => 'required|integer|exists:empresa,id',
            'numero_horas'       => 'required|numeric|min:0|max:9999.99',
            'catagoria'          => ['required', Rule::in(['CUENTA AJENA', 'AUTONOMO'])],
            'tipo_contrato'      => ['required', Rule::in(['INDEFINIDO', 'FIJO DISCONTINUO', 'OBRA Y SERVICIO', 'TIEMPO COMPLETO'])],
            'convenio'           => 'nullable|string|max:45',
            'categoria'          => 'nullable|string|max:45',
            'IBAN'               => ['required', 'string', 'max:45', new Iban],
            'fecha_inicio'       => ['required', 'date', ...$this->dentroDelCurso($curso)],
            'fecha_fin'          => ['required', 'date', 'after_or_equal:fecha_inicio', ...$this->dentroDelCurso($curso)],
            'horas_presenciales' => 'nullable|numeric|min:0',
            'horas_virtuales'    => 'nullable|numeric|min:0',
        ]);

        $persona = Persona::findOrFail($id);

        try {
            return response()->json($this->cursoService->crearCursoDocente($persona, $datos), 201);
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se ha podido asignar el docente al curso.');
        }
    }

    public function guardarAlumnos(Request $request, Curso $curso)
    {
        // Los campos SI/NO usan el enum LOPD (sus valores son justo 'SI' y 'NO')
        $siNo = ['required', Rule::enum(LOPD::class)];

        $request->validate([
            'alumnos'                                         => ['required', 'array', 'min:1'],
            'alumnos.*.persona_id'                            => ['required', 'integer', 'distinct', Rule::exists((new Persona)->getTable(), 'id')],
            'alumnos.*.empresa_id'                            => ['required', Rule::exists((new Empresa)->getTable(), (new Empresa)->getKeyName())],
            'alumnos.*.jornada_laboral'                       => $siNo,
            'alumnos.*.categoria_profesional'                 => ['required', Rule::enum(CategoriaProfesional::class)],
            'alumnos.*.erte'                                  => $siNo,
            'alumnos.*.fijo_discontinuo'                      => $siNo,
            'alumnos.*.nivel_estudio'                         => ['required', Rule::enum(NivelEstudio::class)],
            'alumnos.*.diploma'                               => $siNo,
            'alumnos.*.certificado_discapacidad'              => $siNo,
            'alumnos.*.certificado_afectado_terrorismo'       => $siNo,
            'alumnos.*.certificado_afectado_violencia_genero' => $siNo,
            'alumnos.*.grupo_cotizacion'                      => ['nullable', 'integer', 'between:1,11'],
            'alumnos.*.horas_en_jornada'                      => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'alumnos.*.excedencia'                            => ['nullable', Rule::enum(LOPD::class)],
            'alumnos.*.area_funcional'                        => ['nullable', Rule::enum(AreaFuncional::class)],
        ], [
            'alumnos.required'                     => 'Añade al menos un alumno.',
            'alumnos.*.*.required'                 => 'Faltan datos de algún alumno.',
            'alumnos.*.categoria_profesional.enum' => 'La categoría profesional no es válida.',
            'alumnos.*.nivel_estudio.enum'         => 'El nivel de estudios no es válido.',
            'alumnos.*.area_funcional.enum'        => 'El área funcional no es válida.',
            'alumnos.*.horas_en_jornada.numeric'   => 'Las horas en jornada tienen que ser un número.',
            'alumnos.*.*.enum'                     => 'Algún campo Sí/No tiene un valor no válido.',
        ]);

        try {
            $guardados = $this->cursoService->matricularAlumnos(
                $curso,
                $request->input('alumnos'),
                Auth::user()->persona_id
            );

            return redirect()
                ->route('curso.visualizar', $curso)
                ->with('ok', $guardados === 1 ? 'Alumno agregado correctamente.' : "{$guardados} alumnos agregados correctamente.");
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se han podido agregar los alumnos.');
        }
    }

    // Matricula alumnos desde un Excel/CSV. Las personas que no existen se crean.
    public function importarAlumnos(Request $request, Curso $curso, ImportacionAlumnosService $importacion)
    {
        $request->validate([
            'excel' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
        ], [
            'excel.required' => 'Elige el archivo Excel con los alumnos.',
            'excel.mimes'    => 'El archivo tiene que ser un Excel (.xlsx) o un CSV.',
            'excel.max'      => 'El archivo no puede pasar de 5 MB.',
        ]);

        try {
            $r = $importacion->importar($curso, $request->file('excel'), Auth::user()->persona_id);
        } catch (ValidationException $e) {
            throw $e; // errores por fila: se muestran en la lista de errores
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido importar el Excel.');
        }

        $mensaje = $r['matriculados'] === 1 ? '1 alumno matriculado' : "{$r['matriculados']} alumnos matriculados";
        if ($r['nuevas']) {
            $mensaje .= $r['nuevas'] === 1 ? ' (1 persona nueva dada de alta)' : " ({$r['nuevas']} personas nuevas dadas de alta)";
        }
        if ($r['ya_estaban']) {
            $mensaje .= ". {$r['ya_estaban']} ya estaban en el curso y no se han tocado";
        }

        return redirect()->route('curso.visualizar', $curso)->with('ok', $mensaje . '.');
    }

    public function guardarDocentes(Request $request, Curso $curso)
    {
        if (is_array($request->input('docentes'))) {
            $request->merge(['docentes' => array_map(
                fn($d) => is_array($d) && isset($d['IBAN']) ? ['IBAN' => $this->normalizarIban($d['IBAN'])] + $d : $d,
                $request->input('docentes')
            )]);
        }

        $request->validate([
            'docentes'                      => ['required', 'array', 'min:1'],
            'docentes.*.persona_id'         => ['required', 'integer', 'distinct', Rule::exists((new Persona)->getTable(), (new Persona)->getKeyName())],
            'docentes.*.empresa_id'         => ['required', Rule::exists((new Empresa)->getTable(), (new Empresa)->getKeyName())],
            'docentes.*.catagoria'          => ['required', Rule::enum(Categoria::class)],
            'docentes.*.tipo_contrato'      => ['required', Rule::enum(TipoContrato::class)],
            'docentes.*.convenio'           => ['required', 'string', 'max:45'],
            'docentes.*.categoria'          => ['nullable', 'string', 'max:45'],
            'docentes.*.IBAN'               => ['required', 'string', 'max:45', new Iban],
            'docentes.*.numero_horas'       => ['required', 'numeric', 'min:0', 'max:9999.99'],
            'docentes.*.horas_presenciales' => ['nullable', 'numeric', 'min:0'],
            'docentes.*.horas_virtuales'    => ['nullable', 'numeric', 'min:0'],
            'docentes.*.fecha_inicio'       => ['required', 'date', ...$this->dentroDelCurso($curso)],
            'docentes.*.fecha_fin'          => ['required', 'date', 'after_or_equal:docentes.*.fecha_inicio', ...$this->dentroDelCurso($curso)],
            // Horario en este curso (se guarda en docente_calendario). Días: "LUNES,MIERCOLES,VIERNES"
            'docentes.*.horario_dias'       => ['required', 'string', 'regex:/^(LUNES|MARTES|MIERCOLES|JUEVES|VIERNES|SABADO|DOMINGO)(,(LUNES|MARTES|MIERCOLES|JUEVES|VIERNES|SABADO|DOMINGO))*$/'],
            'docentes.*.horario_inicio'     => ['required', 'date_format:H:i'],
            'docentes.*.horario_fin'        => ['required', 'date_format:H:i', 'after:docentes.*.horario_inicio'],
            // Sesiones que da, fecha a fecha (JSON). Se comprueban a fondo en DisponibilidadDocenteService::sesionesElegidas
            'docentes.*.sesiones'           => ['nullable', 'json'],
        ], [
            'docentes.*.sesiones.json'            => 'El horario fecha a fecha no es válido.',
            'docentes.*.horario_dias.required'    => 'Elige al menos un día de clase para cada docente.',
            'docentes.*.horario_dias.regex'       => 'Los días del horario no son válidos.',
            'docentes.*.horario_inicio.*'         => 'La hora de inicio del horario no es válida.',
            'docentes.*.horario_fin.after'        => 'La hora de fin del horario tiene que ser posterior a la de inicio.',
            'docentes.*.horario_fin.*'            => 'La hora de fin del horario no es válida.',
            'docentes.required'                   => 'Añade al menos un docente.',
            'docentes.*.required'                 => 'Faltan datos de algún docente.',
            'docentes.*.*.required'               => 'Faltan datos de algún docente.',
            'docentes.*.catagoria.enum'           => 'El tipo de trabajador no es válido.',
            'docentes.*.tipo_contrato.enum'       => 'El tipo de contrato no es válido.',
            'docentes.*.fecha_fin.after_or_equal' => 'La fecha de fin no puede ser anterior a la de inicio.',
        ]);

        try {
            $guardados = $this->cursoService->asignarDocentes(
                $curso,
                $request->input('docentes'),
                Auth::user()->persona_id
            );

            return redirect()
                ->route('curso.visualizar', $curso)
                ->with('ok', $guardados === 1 ? 'Docente agregado correctamente.' : "{$guardados} docentes agregados correctamente.");
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se han podido agregar los docentes.');
        }
    }

    // Desmatricula a un alumno del curso
    public function bajaAlumno($cursoId, $cursoAlumnoId)
    {
        try {
            $this->cursoService->desmatricularAlumno((int) $cursoId, (int) $cursoAlumnoId);

            return redirect()
                ->route('curso.visualizar', $cursoId)
                ->with('ok', 'Alumno desmatriculado del curso correctamente.');
        } catch (ModelNotFoundException $e) {
            throw $e; // 404
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido desmatricular al alumno.');
        }
    }
    public function altaAlumno($cursoId, $cursoAlumnoId)
    {
        try {
            $this->cursoService->matricularDeNuevoAlumno((int) $cursoId, (int) $cursoAlumnoId);

            return redirect()
                ->route('curso.visualizar', $cursoId)
                ->with('ok', 'Alumno dado de alta en el curso correctamente.');
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido dar de alta al alumno.');
        }
    }
    public function bajaDocente($cursoId, $cursoDocenteId)
    {
        return $this->cambiarBajaDocente((int) $cursoId, (int) $cursoDocenteId, 'SI', 'Docente dado de baja correctamente.');
    }

    public function altaDocente($cursoId, $cursoDocenteId)
    {
        return $this->cambiarBajaDocente((int) $cursoId, (int) $cursoDocenteId, 'NO', 'Docente dado de alta correctamente.');
    }

    private function cambiarBajaDocente(int $cursoId, int $cursoDocenteId, string $baja, string $mensaje)
    {
        try {
            $this->cursoService->cambiarBajaDocente($cursoId, $cursoDocenteId, $baja);

            return redirect()->route('curso.visualizar', $cursoId)->with('ok', $mensaje);
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido cambiar el estado del docente.');
        }
    }
    ///////////////////Formulario de curso////////////////////////

    public function crearFormulario(Request $request)
    {
        try {
            $desplegables = $this->cursoService->datosDesplegables(Auth::user()->persona_id);

            // Desde el aviso «Crear curso» (?presupuesto=ID): formación y presupuesto ya elegidos, si es uno de los suyos
            $presupuestoInicial = collect($desplegables['presupuestosFormacion'])->firstWhere('id', $request->integer('presupuesto'));

            return view('curso.formulario', array_merge(
                $desplegables,
                $this->datosUsuario(),
                ['aulas' => $this->cursoService->aulasParaFormulario(), 'presupuestoInicial' => $presupuestoInicial]
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del curso.');
        }
    }

    public function editarCursoFormulario($id)
    {
        $curso = Curso::findOrFail($id);

        try {
            return view('curso.formulario', array_merge(
                ['curso' => $curso, 'aulas' => $this->cursoService->todasLasAulas()],
                $this->cursoService->datosDesplegables(Auth::user()->persona_id, $curso),
                $this->datosUsuario()
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del curso.');
        }
    }

    // Guardar un nuevo curso
    public function agregarCurso(Request $request)
    {
        $datos = $request->validate($this->reglas($request), $this->mensajes());
        $cal   = $request->validate($this->reglasCalendario(true), $this->mensajesCalendario());

        try {
            $anadidos = $this->cursoService->crear($datos, $cal, Auth::user()->persona_id);

            return redirect()
                ->route('curso.crearTablaCurso')
                ->with('ok', 'Curso guardado correctamente.' . ($anadidos ? " Se han creado {$anadidos} días en su calendario." : ''));
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el curso.');
        }
    }

    public function actualizarCursoWeb(Request $request, $id)
    {
        $curso = Curso::findOrFail($id);

        $datos = $request->validate($this->reglas($request, $curso->id), $this->mensajes());
        $cal   = $request->validate($this->reglasCalendario(false), $this->mensajesCalendario());

        try {
            $cambios = $this->cursoService->actualizar($curso, $datos, $cal, Auth::user()->persona_id);

            return redirect()
                ->route('curso.crearTablaCurso')
                ->with('ok', 'Curso actualizado correctamente.' . $this->cursoService->resumenCalendario($cambios));
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar el curso.');
        }
    }

    // Eliminar un curso (API)
    public function eliminarCurso($id)
    {
        $curso = Curso::findOrFail($id);

        try {
            $this->cursoService->eliminar($curso);

            return response()->json(['mensaje' => 'Curso eliminado'], 200);
        } catch (\DomainException $e) {
            return response()->json(['mensaje' => $e->getMessage()], 409);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['mensaje' => 'No se puede eliminar: el curso tiene datos asociados.'], 409);
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se ha podido eliminar el curso.');
        }
    }

    // Eliminar un curso desde la tabla web
    public function eliminarCursoWeb($id)
    {
        $curso = Curso::findOrFail($id);
        $volver = redirect()->route('curso.crearTablaCurso');

        try {
            $this->cursoService->eliminar($curso);

            return $volver->with('ok', 'Curso eliminado correctamente.');
        } catch (\DomainException $e) {
            return $volver->with('error', $e->getMessage());
        } catch (QueryException $e) {
            report($e);

            return $volver->with('error', 'No se puede eliminar: el curso tiene datos asociados.');
        } catch (Throwable $e) {
            report($e);

            return $volver->with('error', 'No se ha podido eliminar el curso.');
        }
    }

    ///////////////////Aulas////////////////////////

    public function crearTablaAula(Request $request)
    {
        try {
            return view('aula.tabla', ['aulas' => $this->cursoService->listarAulas()] + $this->datosUsuario());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar las aulas.');
        }
    }

    public function crearFormularioAula($centro_id)
    {
        $centro = Centro::findOrFail($centro_id);

        try {
            return view('centro.formulario-aula', compact('centro') + $this->cursoService->datosFormularioAula() + $this->datosUsuario());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del aula.');
        }
    }

    public function guardarAula(Request $request, $centro_id)
    {
        $centro = Centro::findOrFail($centro_id);
        $datos = $request->validate($this->reglasAula(), $this->mensajesAula());

        try {
            $this->cursoService->crearAula($centro, $datos);

            return redirect()->to("/view/centro/{$centro->id}")->with('ok', 'Aula guardada correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el aula.');
        }
    }

    public function editarAulaFormulario($id)
    {
        $aula = Aula::findOrFail($id);

        try {
            $centro = $aula->centro_id ? Centro::find($aula->centro_id) : null;

            return view('centro.formulario-aula', compact('aula', 'centro') + $this->cursoService->datosFormularioAula() + $this->datosUsuario());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del aula.');
        }
    }

    public function actualizarAula(Request $request, $id)
    {
        $aula = Aula::findOrFail($id);
        $datos = $request->validate($this->reglasAula(), $this->mensajesAula());
        $centroId = $aula->centro_id; // antes de actualizar

        try {
            $this->cursoService->actualizarAula($aula, $datos);

            return $this->volverAAulas($centroId)->with('ok', 'Aula actualizada correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar el aula.');
        }
    }

    public function eliminarAula($id)
    {
        $aula = Aula::findOrFail($id);
        $centroId = $aula->centro_id; // antes de borrar

        try {
            $this->cursoService->eliminarAula($aula);

            return $this->volverAAulas($centroId)->with('ok', 'Aula eliminada correctamente.');
        } catch (QueryException $e) {
            report($e);

            return $this->volverAAulas($centroId)->with('error', 'No se puede eliminar el aula porque tiene registros asociados.');
        } catch (Throwable $e) {
            report($e);

            return $this->volverAAulas($centroId)->with('error', 'No se ha podido eliminar el aula.');
        }
    }

    ///////////////////Calendario del curso////////////////////////

    public function crearFormularioDia(Curso $curso)
    {
        try {
            return view('curso.formularioFecha', compact('curso') + $this->datosUsuario());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del día.');
        }
    }

    public function guardarDia(Request $request, Curso $curso)
    {
        $datos = $request->validate($this->reglasDia($curso), $this->mensajesDia());

        try {
            $this->cursoService->crearDia($curso, $datos);

            return $this->volverAlCalendario($curso)->with('ok', 'Día añadido al calendario.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido añadir el día.');
        }
    }

    public function editarFormularioDia(Curso $curso, CursoCalendario $dia)
    {
        abort_unless((int) $dia->curso_id === (int) $curso->id, 404);

        try {
            return view('curso.formularioFecha', compact('curso', 'dia') + $this->datosUsuario());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del día.');
        }
    }

    public function actualizarDia(Request $request, Curso $curso, CursoCalendario $dia)
    {
        abort_unless((int) $dia->curso_id === (int) $curso->id, 404);
        $datos = $request->validate($this->reglasDia($curso, $dia->id), $this->mensajesDia());

        try {
            $dia = $this->cursoService->actualizarDia($curso, $dia, $datos);

            return $this->volverAlCalendario($curso)->with('ok', 'Día del ' . $dia->fecha->format('d/m/Y') . ' modificado.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido modificar el día.');
        }
    }

    public function cancelarDia(Curso $curso, CursoCalendario $dia)
    {
        abort_unless((int) $dia->curso_id === (int) $curso->id, 404);

        try {
            $fecha = $this->cursoService->cancelarDia($curso, $dia);

            return $this->volverAlCalendario($curso)->with('ok', 'Sesión del ' . $fecha . ' cancelada.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido cancelar la sesión.');
        }
    }

    public function generarDias(Request $request, Curso $curso)
    {
        try {
            $total = $this->cursoService->generarDias($curso, $request->input('modo'));

            return $this->volverAlCalendario($curso)->with('ok', $total === 0
                ? 'No había días nuevos que añadir.'
                : "Se han añadido {$total} " . ($total === 1 ? 'día' : 'días') . ' al calendario con el horario del curso.');
        } catch (\DomainException $e) {
            return back()->withErrors(['generar' => $e->getMessage()]);
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se han podido generar los días.');
        }
    }

    ///////////////////Logística////////////////////////

    public function crearFormularioLogistica(Curso $curso)
    {
        try {
            return view('logistica.formularioPeticionProducto', $this->cursoService->datosFormularioLogistica($curso) + $this->datosUsuario());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el catálogo de material.');
        }
    }

    public function crearPeticionLogistica(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'articulo_id'   => ['nullable', 'integer', Rule::exists('articulo', 'id')->where('activo', true)],
            'producto'      => 'required_without:articulo_id|nullable|string|max:45',
            'cantidad'      => 'required|integer|min:1|max:999',
            'observaciones' => 'nullable|string|max:150',
        ], [
            'producto.required_without' => 'Elige un artículo del catálogo o escribe qué necesitas.',
            'cantidad.min'              => 'La cantidad tiene que ser al menos 1.',
        ]);

        try {
            $this->cursoService->anadirAlCarrito($curso, $datos, Auth::user()->persona_id);

            return redirect()
                ->route('curso.visualizar', $curso)
                ->with('ok', 'Añadido al carrito. Cuando esté todo, envíalo a logística desde la pestaña Carrito.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido añadir al carrito.');
        }
    }

    public function quitarLineaLogistica(Curso $curso, $lineaId)
    {
        try {
            $this->cursoService->quitarLineaCarrito($curso, (int) $lineaId);

            return redirect()->route('curso.visualizar', $curso)->with('ok', 'Quitado del carrito.');
        } catch (ModelNotFoundException $e) {
            throw $e; // 404
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido quitar la línea del carrito.');
        }
    }

    public function enviarPeticionesLogistica(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'direccion_envio'           => 'nullable|string|max:150',
            'fecha_necesaria'           => 'required|date',
            'fecha_devolucion_prevista' => 'required|date|after_or_equal:fecha_necesaria',
        ], [
            'fecha_necesaria.required'                 => 'Indica cuándo se necesita el material.',
            'fecha_devolucion_prevista.required'       => 'Indica cuándo se devuelve el material.',
            'fecha_devolucion_prevista.after_or_equal' => 'La devolución no puede ser antes de la fecha en que se necesita.',
        ]);

        try {
            $mensaje = $this->cursoService->enviarCarrito($curso, $datos, Auth::user()->persona_id);

            return redirect()->route('curso.visualizar', $curso)->with('ok', $mensaje);
        } catch (\DomainException $e) {
            return redirect()->route('curso.visualizar', $curso)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido enviar el pedido a logística.');
        }
    }

    ///////////////////Validación////////////////////////

    // Reglas comunes a crear y actualizar un curso
    private function reglas(Request $request, ?int $ignorarId = null): array
    {
        // El código de grupo no se repite dentro de la misma acción formativa
        $grupoUnico = Rule::unique('curso', 'codigo_grupo')->where('formacion_id', $request->input('formacion_id'));

        if ($ignorarId) {
            $grupoUnico->ignore($ignorarId);
        }

        // Al editar, la hora llega de la BD como HH:MM:SS
        $hora = 'required|date_format:H:i,H:i:s';

        return [
            'presupuesto_id'          => 'required|integer|exists:presupuesto,id',
            // La acción formativa es obligatoria: el grupo hereda de ella código, objetivos, contenidos,
            // modalidad, nivel y horas (CursoService::conDatosDeAccion). Esos campos solo se usan si la acción aún no los tiene.
            'formacion_id'            => 'required|integer|exists:formacion,id',
            'codigo_accion'           => 'nullable|string|max:45',
            'codigo_grupo'            => ['required', 'string', 'max:45', $grupoUnico],
            'fecha_inicio'            => 'required|date',
            'fecha_fin'               => 'required|date|after_or_equal:fecha_inicio',
            // En turno mixto cada día lleva su horario: si se deja vacío, se saca de los días (CursoService::conHorarioDeLosDias)
            'hora_inicio'             => str_replace('required', 'required_unless:turno,MIXTO|nullable', $hora),
            'hora_final'              => str_replace('required', 'required_unless:turno,MIXTO|nullable', $hora) . '|after:hora_inicio',
            'turno'                   => ['required', Rule::enum(Turno::class)],
            'aula'                    => 'nullable|string|max:45|required_unless:modalidad,TELEFORMACION',
            'tecnico_comunidad'       => 'required|string|max:45',
            'observaciones'           => 'nullable|string|max:200',
            'objetivos'               => 'nullable|string|max:500',
            'contenido'               => 'nullable|string|max:1000',
            'modalidad'               => ['nullable', Rule::enum(Modalidad::class)],
            'horas_presenciales'      => 'nullable|numeric|min:0|max:9999.99',
            'horas_teleformacion'     => 'nullable|numeric|min:0|max:9999.99',
            'nivel_formacion'         => 'nullable|integer|min:0|max:3',
            'peticiones_logistica_id' => 'nullable|integer|exists:peticiones_logistica,id',
            'empresa_id'              => ['required', 'integer', Rule::exists('empresa', 'id')],
            'centro_id'               => ['required', 'integer', Rule::exists('centro', 'id')->where('empresa_id', $request->input('empresa_id'))],
        ];
    }

    private function mensajes(): array
    {
        return [
            'required'                        => 'Este campo es obligatorio.',
            'max'                             => 'Máximo :max caracteres.',
            'date_format'                     => 'La hora debe tener el formato HH:MM.',
            'codigo_grupo.unique'             => 'Ya existe ese grupo para esta acción formativa.',
            'formacion_id.required'           => 'Elige la acción formativa: el grupo toma de ella sus datos.',
            'fecha_fin.after_or_equal'        => 'La fecha de fin no puede ser anterior a la de inicio.',
            'hora_final.after'                => 'La hora final debe ser posterior a la de inicio.',
            'horas_presenciales.required_if'  => 'Indica las horas presenciales para esta modalidad.',
            'horas_teleformacion.required_if' => 'Indica las horas de teleformación para esta modalidad.',
        ];
    }

    // Campos del apartado "Calendario". Al crear siempre se genera; al editar, solo si se marca.
    private function reglasCalendario(bool $creando): array
    {
        $generar = $creando ? '' : 'exclude_unless:generar_calendario,1|';

        return [
            'generar_calendario' => 'nullable|boolean',
            'calendario_modo'    => $generar . 'required|in:semana,alterno',
            // Con la tabla de días se pueden desmarcar todos los días de la semana y poner solo días sueltos
            'dias_semana'        => $generar . 'exclude_unless:calendario_modo,semana|required_without:dias|array',
            'dias_semana.*'      => 'integer|between:1,7|distinct',
            // Segundo tramo: solo con turno partido, y entonces obligatorio
            'hora_inicio2'       => $generar . 'exclude_unless:turno,PARTIDO|required|date_format:H:i|after_or_equal:hora_final',
            'hora_final2'        => $generar . 'exclude_unless:turno,PARTIDO|required|date_format:H:i|after:hora_inicio2',

            // Días revisados uno a uno (tabla del apartado Calendario). Si llegan, se guardan tal cual en vez del patrón.
            // En turno mixto son obligatorios: cada día tiene su horario.
            'dias'                => $generar . 'required_if:turno,MIXTO|nullable|array|max:366',
            'dias.*.fecha'        => $generar . 'required|date|distinct|after_or_equal:fecha_inicio|before_or_equal:fecha_fin',
            'dias.*.hora_inicio1' => $generar . 'required|date_format:H:i',
            'dias.*.hora_fin1'    => $generar . 'required|date_format:H:i|after:dias.*.hora_inicio1',
            'dias.*.hora_inicio2' => $generar . 'nullable|required_with:dias.*.hora_fin2|date_format:H:i|after_or_equal:dias.*.hora_fin1',
            'dias.*.hora_fin2'    => $generar . 'nullable|required_with:dias.*.hora_inicio2|date_format:H:i|after:dias.*.hora_inicio2',
            // Solo en cursos mixtos: qué días son presenciales y cuáles de teleformación
            'dias.*.modalidad'    => $generar . 'nullable|in:PRESENCIAL,TELEFORMACION',
        ];
    }

    private function mensajesCalendario(): array
    {
        return [
            'calendario_modo.required'    => 'Elige qué días hay clase.',
            'dias_semana.required'        => 'Marca al menos un día de clase.',
            'dias_semana.min'             => 'Marca al menos un día de clase.',
            'hora_inicio2.required'       => 'En turno partido indica la hora de inicio del segundo tramo.',
            'hora_final2.required'        => 'En turno partido indica la hora de fin del segundo tramo.',
            'hora_inicio2.after_or_equal' => 'El segundo tramo debe empezar después de que acabe el primero.',
            'hora_final2.after'           => 'La hora final debe ser posterior a la de inicio.',
            'date_format'                 => 'La hora debe tener el formato HH:MM.',
            'dias.required_if'            => 'En turno mixto añade los días de clase con su horario.',
            'dias.*.fecha.distinct'       => 'Hay un día repetido en el calendario.',
            'dias.*.fecha.after_or_equal' => 'Hay días anteriores a la fecha de inicio del curso.',
            'dias.*.fecha.before_or_equal' => 'Hay días posteriores a la fecha de fin del curso.',
            'dias.*.hora_inicio1.required' => 'Falta la hora de inicio de algún día.',
            'dias.*.hora_fin1.required'   => 'Falta la hora de fin de algún día.',
            'dias.*.hora_fin1.after'      => 'En algún día la hora de fin es anterior a la de inicio.',
            'dias.*.hora_inicio2.after_or_equal' => 'En algún día el segundo tramo empieza antes de que acabe el primero.',
            'dias.*.hora_fin2.after'      => 'En algún día el segundo tramo acaba antes de empezar.',
            'dias.*.hora_inicio2.required_with' => 'Si un día tiene segundo tramo, indica inicio y fin.',
            'dias.*.hora_fin2.required_with' => 'Si un día tiene segundo tramo, indica inicio y fin.',
        ];
    }

    // Reglas de un día del calendario. Vale cualquier día de la semana.
    private function reglasDia(Curso $curso, ?int $ignorarId = null): array
    {
        $fecha = [
            'required',
            'date',
            Rule::unique('curso_calendario', 'fecha')->where('curso_id', $curso->id)->ignore($ignorarId),
        ];
        if ($curso->fecha_inicio) {
            $fecha[] = 'after_or_equal:' . $this->cursoService->fechaLimite($curso->fecha_inicio);
        }
        if ($curso->fecha_fin) {
            $fecha[] = 'before_or_equal:' . $this->cursoService->fechaLimite($curso->fecha_fin);
        }

        return [
            'fecha'        => $fecha,
            'hora_inicio1' => ['required', 'date_format:H:i'],
            'hora_fin1'    => ['required', 'date_format:H:i', 'after:hora_inicio1'],
            'hora_inicio2' => ['nullable', 'required_with:hora_fin2', 'date_format:H:i', 'after_or_equal:hora_fin1'],
            'hora_fin2'    => ['nullable', 'required_with:hora_inicio2', 'date_format:H:i', 'after:hora_inicio2'],
            // Solo en cursos mixtos: el día es presencial o de teleformación
            'modalidad'    => $curso->modalidad === Modalidad::Mixta
                ? ['required', Rule::in([Modalidad::Presencial->value, Modalidad::Teleformacion->value])]
                : ['exclude'],
        ];
    }

    private function mensajesDia(): array
    {
        return [
            'required'                    => 'Este campo es obligatorio.',
            'required_with'               => 'Si rellenas el segundo tramo, indica inicio y fin.',
            'date'                        => 'La fecha no es válida.',
            'date_format'                 => 'La hora no es válida (formato HH:MM).',
            'fecha.unique'                => 'Ese día ya está en el calendario del curso. Modifícalo en lugar de crearlo otra vez.',
            'fecha.after_or_equal'        => 'La fecha es anterior al inicio del curso.',
            'fecha.before_or_equal'       => 'La fecha es posterior al final del curso.',
            'hora_fin1.after'             => 'La hora de fin debe ser posterior a la de inicio.',
            'hora_inicio2.after_or_equal' => 'El segundo tramo debe empezar después de que acabe el primero.',
            'hora_fin2.after'             => 'La hora de fin debe ser posterior a la de inicio.',
        ];
    }

    private function reglasAula(): array
    {
        return [
            'nombre_aula'   => 'required|string|max:45',
            'capacidad'     => 'required|integer|min:1',
            'estado'        => ['required', Rule::enum(EstadoAula::class)],
            'uso_aula'      => ['required', Rule::enum(UsoAula::class)],
            'dimension'     => 'required|integer|min:0',
            'observaciones' => 'nullable|string|max:450',
        ];
    }

    private function mensajesAula(): array
    {
        return [
            'required'        => 'Este campo es obligatorio.',
            'max'             => 'Máximo :max caracteres.',
            'integer'         => 'Debe ser un número entero.',
            'enum'            => 'El valor elegido no es válido.',
            'capacidad.min'   => 'La capacidad debe ser al menos :min.',
            'dimension.min'   => 'La dimensión no puede ser negativa.',
        ];
    }

    ///////////////////Auxiliares////////////////////////

    // El docente no puede empezar antes ni acabar después que el curso
    private function dentroDelCurso(?Curso $curso): array
    {
        if (! $curso?->fecha_inicio || ! $curso->fecha_fin) {
            return [];
        }

        return [function (string $atributo, mixed $valor, \Closure $fail) use ($curso) {
            $dia = is_string($valor) ? strtotime($valor) : false;
            if ($dia === false) {
                return; // ya avisa la regla date
            }

            $dia = date('Y-m-d', $dia);
            if ($dia < $curso->fecha_inicio->toDateString() || $dia > $curso->fecha_fin->toDateString()) {
                $fail('Las fechas del docente tienen que estar dentro de las del curso (del '
                    . $curso->fecha_inicio->format('d/m/Y') . ' al ' . $curso->fecha_fin->format('d/m/Y') . ').');
            }
        }];
    }

    // IBAN en mayúsculas y sin espacios ni guiones, para validarlo y guardarlo siempre igual
    private function normalizarIban(mixed $iban): mixed
    {
        return is_string($iban) ? strtoupper(preg_replace('/[\s-]+/', '', $iban)) : $iban;
    }

    private function datosUsuario(): array
    {
        return $this->cursoService->datosUsuario(Auth::user()->persona_id);
    }

    private function volverAlCalendario(Curso $curso): RedirectResponse
    {
        return redirect()->route('curso.visualizar', [$curso, 'pestana' => 'calendario']);
    }

    private function volverAAulas(?int $centroId): RedirectResponse
    {
        return $centroId ? redirect()->to("/view/centro/{$centroId}") : redirect()->route('aula.indice');
    }

    // Error en un formulario o acción: se vuelve atrás conservando lo escrito.
    // Regla de negocio (DomainException, p. ej. límites de FUNDAE) → su mensaje; error técnico → se registra y mensaje genérico
    private function errorAtras(Throwable $e, string $mensaje): RedirectResponse
    {
        if ($e instanceof \DomainException) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        report($e);

        return back()->withInput()->with('error', $mensaje);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }

    private function errorJson(Throwable $e, string $mensaje): JsonResponse
    {
        report($e);

        return response()->json(['mensaje' => $mensaje], 500);
    }
}
