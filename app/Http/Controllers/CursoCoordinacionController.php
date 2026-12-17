<?php

namespace App\Http\Controllers;

use App\Models\ComunicacionFundae;
use App\Models\Curso;
use App\Models\CursoCalendario;
use App\Models\CursoDocumento;
use App\Models\Enums\EstadoCurso;
use App\Models\Rol;
use App\Services\CursoCoordinacionService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Trabajo del coordinador dentro de cada curso (la lógica, en CursoCoordinacionService):
 * comunicaciones FUNDAE, asistencia y hojas de firmas, cierre del grupo, cancelación,
 * diplomas, cuestionarios de calidad y expediente.
 *
 * Las validaciones y los abort() van fuera del try: si no, el catch (Throwable) se tragaría
 * la ValidationException o la HttpException y el usuario vería un error genérico.
 */
class CursoCoordinacionController extends Controller
{
    public function __construct(private CursoCoordinacionService $coordinacion) {}

    ///////////////////Comunicaciones FUNDAE////////////////////////

    public function enviarComunicacion(Request $request, Curso $curso, ComunicacionFundae $comunicacion)
    {
        $this->delCurso($comunicacion->curso_id, $curso);
        $datos = $request->validate([
            'fecha_envio'  => 'required|date|before_or_equal:today',
            'justificante' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], ['justificante.mimes' => 'El justificante tiene que ser PDF o imagen.', 'fecha_envio.before_or_equal' => 'La fecha de envío no puede ser futura.']);

        try {
            $aviso = $this->coordinacion->enviarComunicacion($curso, $comunicacion, $datos['fecha_envio'], $request->file('justificante'), Auth::user()->persona_id);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'fundae', 'No se ha podido marcar la comunicación como enviada.');
        }

        return $this->volver($curso, 'fundae', $comunicacion->tipoTexto() . ' marcada como enviada.' . $aviso);
    }

    // Comunicación añadida a mano (por ejemplo, un cambio de docente o de participantes)
    public function nuevaComunicacion(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'tipo'         => ['required', Rule::in(['MODIFICACION', 'INICIO'])],
            'detalle'      => 'required|string|max:500',
            'fecha_limite' => 'required|date',
        ]);

        try {
            $this->coordinacion->nuevaComunicacion($curso, $datos);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'fundae', 'No se ha podido añadir la comunicación.');
        }

        return $this->volver($curso, 'fundae', 'Comunicación añadida.');
    }

    public function borrarComunicacion(Curso $curso, ComunicacionFundae $comunicacion)
    {
        $this->delCurso($comunicacion->curso_id, $curso);

        try {
            $this->coordinacion->borrarComunicacion($comunicacion);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'fundae', 'No se ha podido borrar la comunicación.');
        }

        return $this->volver($curso, 'fundae', 'Comunicación pendiente borrada.');
    }

    public function verJustificante(Curso $curso, ComunicacionFundae $comunicacion)
    {
        $this->delCurso($comunicacion->curso_id, $curso);
        abort_unless($this->coordinacion->existeArchivo($comunicacion->justificante), 404);

        try {
            return $this->coordinacion->respuestaArchivo($comunicacion->justificante);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el justificante.');
        }
    }

    // Datos FUNDAE de los alumnos ya matriculados: cuenta de cotización, horas en jornada, área funcional y grupo
    public function guardarDatosAlumnos(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'ccc'     => 'array',
            'ccc.*'   => 'nullable|integer|exists:empresa_ccc,id',
            'horas'   => 'array',
            'horas.*' => 'nullable|numeric|min:0|max:9999.99',
            'area'    => 'array',
            'area.*'  => ['nullable', \Illuminate\Validation\Rule::enum(\App\Models\Enums\AreaFuncional::class)],
            'grupo'   => 'array',
            'grupo.*' => 'nullable|integer|between:1,11',
        ]);

        try {
            $n = $this->coordinacion->guardarDatosAlumnos($curso, $datos);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'fundae', 'No se han podido guardar los datos de los alumnos.');
        }

        return $this->volver($curso, 'fundae', $n === 1 ? 'Datos de 1 alumno guardados.' : "Datos de $n alumnos guardados.");
    }

    ///////////////////Asistencia////////////////////////

    public function guardarAsistencia(Request $request, Curso $curso, CursoCalendario $dia)
    {
        $this->delCurso($dia->curso_id, $curso);
        $request->validate([
            'asistencia'                 => 'array',
            'asistencia.*.horas'         => 'nullable|numeric|min:0|max:24',
            'asistencia.*.observaciones' => 'nullable|string|max:200',
        ]);

        try {
            $n = $this->coordinacion->guardarAsistencia($curso, $dia, $request->input('asistencia', []));
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'asistencia', 'No se ha podido guardar la asistencia.');
        }

        return redirect()->route('curso.visualizar', [$curso, 'pestana' => 'asistencia', 'sesion' => $dia->id])
            ->with('ok', "Asistencia del {$dia->fecha->format('d/m/Y')} guardada ($n alumnos).");
    }

    public function guardarTeleformacion(Request $request, Curso $curso)
    {
        $request->validate([
            'actividades'   => 'array',
            'actividades.*' => 'nullable|numeric|min:0|max:100',
            'conexion'      => 'array',
            'conexion.*'    => 'nullable|numeric|min:0|max:9999',
        ], [
            'actividades.*.max' => 'El porcentaje de actividades va de 0 a 100.',
            'actividades.*.*'   => 'Revisa los porcentajes de actividades.',
            'conexion.*.*'      => 'Las horas de conexión tienen que ser un número de horas.',
        ]);

        try {
            $this->coordinacion->guardarTeleformacion($curso, $request->input('actividades', []), $request->input('conexion', []));
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'asistencia', 'No se han podido guardar los datos de teleformación.');
        }

        return $this->volver($curso, 'asistencia', 'Datos de teleformación guardados.');
    }

    public function guardarTutoria(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'curso_docente_id' => 'required|integer',
            'tipo_tutoria'     => ['required', Rule::enum(\App\Models\Enums\TipoTutoria::class)],
            'descripcion'      => 'nullable|string|max:50',
        ], ['descripcion.max' => 'El detalle de la tutoría admite 50 caracteres.']);

        try {
            $this->coordinacion->guardarTutoria($curso, (int) $datos['curso_docente_id'], $datos['tipo_tutoria'], $datos['descripcion'] ?? null);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'docentes', 'No se ha podido guardar la tutoría.');
        }

        return $this->volver($curso, 'docentes', 'Tutoría añadida.');
    }

    public function borrarTutoria(Curso $curso, int $tutoria)
    {
        try {
            $this->coordinacion->borrarTutoria($curso, $tutoria);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'docentes', 'No se ha podido borrar la tutoría.');
        }

        return $this->volver($curso, 'docentes', 'Tutoría borrada.');
    }

    public function guardarPlataforma(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'medio'           => 'required|string|max:100',
            'url_plataforma'  => 'required|url|max:255',
            'usuario_control' => 'nullable|string|max:100',
            'clave_control'   => 'nullable|string|max:200',
            'borrar_clave'    => 'nullable|boolean',
            'contacto'        => 'nullable|string|max:100',
            'telefono'        => ['nullable', 'regex:/^[0-9]{9}$/'],
        ], [
            'medio.required'          => 'Indica la plataforma o el medio (por ejemplo, Moodle o Zoom).',
            'url_plataforma.required' => 'Indica la dirección de acceso.',
            'url_plataforma.url'      => 'La dirección tiene que empezar por http:// o https://.',
            'telefono.regex'          => 'El teléfono son 9 cifras, sin espacios.',
        ]);

        try {
            $this->coordinacion->guardarPlataforma($curso, $datos, Auth::user()->persona_id);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'asistencia', 'No se ha podido guardar el acceso a la plataforma.');
        }

        return $this->volver($curso, 'asistencia', 'Acceso a la plataforma guardado.');
    }

    // ?dia=ID (una sesión) o ?dia=todas (una hoja por sesión)
    public function hojaFirmas(Request $request, Curso $curso)
    {
        try {
            $datos = $this->coordinacion->datosHojaFirmas($curso, (string) $request->query('dia', 'todas'));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido generar la hoja de firmas.');
        }

        abort_if($datos['sesiones']->isEmpty(), 404);

        return view('curso.coordinacion.hoja-firmas', $datos);
    }

    public function subirFirmas(Request $request, Curso $curso, CursoCalendario $dia)
    {
        $this->delCurso($dia->curso_id, $curso);
        $request->validate(['firmas' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240'], ['firmas.mimes' => 'La hoja firmada tiene que ser PDF o imagen.']);

        try {
            $this->coordinacion->subirFirmas($curso, $dia, $request->file('firmas'));
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'asistencia', 'No se ha podido guardar la hoja de firmas.');
        }

        return redirect()->route('curso.visualizar', [$curso, 'pestana' => 'asistencia', 'sesion' => $dia->id])->with('ok', 'Hoja de firmas guardada.');
    }

    public function verFirmas(Curso $curso, CursoCalendario $dia)
    {
        $this->delCurso($dia->curso_id, $curso);
        abort_unless($this->coordinacion->existeArchivo($dia->firmas_documento), 404);

        try {
            return $this->coordinacion->respuestaArchivo($dia->firmas_documento);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir la hoja de firmas.');
        }
    }

    ///////////////////Cierre y cancelación////////////////////////

    public function cerrar(Request $request, Curso $curso)
    {
        if ($curso->estado() !== EstadoCurso::Finalizado || $curso->estaCerrado()) {
            return $this->volver($curso, 'cierre', null, 'Solo se cierra un grupo que ya ha terminado y no está cerrado ni cancelado.');
        }
        $datos = $request->validate([
            'finalizado'   => 'array',
            'finalizado.*' => [Rule::in(['SI', 'NO'])],
            'apto'         => 'array',
            'apto.*'       => [Rule::in(['SI', 'NO'])],
        ]);

        try {
            ['finalizados' => $finalizados, 'total' => $total] = $this->coordinacion->cerrar($curso, $datos['finalizado'] ?? [], $datos['apto'] ?? []);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'cierre', 'No se ha podido cerrar el grupo.');
        }

        return $this->volver($curso, 'cierre', "Grupo cerrado: $finalizados de $total finalizan. Ya tienes pendiente la comunicación de finalización.");
    }

    public function reabrir(Curso $curso)
    {
        abort_unless(Rol::principal(Auth::user()->persona_id) === 'ADMINISTRADOR' || 'SUPERADMINISTRADOR', 403);

        try {
            $this->coordinacion->reabrir($curso);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'cierre', 'No se ha podido reabrir el grupo.');
        }

        return $this->volver($curso, 'cierre', 'Grupo reabierto.');
    }

    public function cancelar(Request $request, Curso $curso)
    {
        $datos = $request->validate(['motivo_cancelacion' => 'required|string|max:200'], ['motivo_cancelacion.required' => 'Indica el motivo de la cancelación.']);
        if ($curso->estaCerrado() || $curso->estado() === EstadoCurso::Cancelado) {
            return $this->volver($curso, 'informacion', null, 'Este curso ya está cerrado o cancelado.');
        }
        // La cancelación (y la comunicación a FUNDAE) la hace CursoCoordinacionService::cancelar

        try {
            $pendiente = $this->coordinacion->cancelar($curso, $datos['motivo_cancelacion']);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'informacion', 'No se ha podido cancelar el curso.');
        }

        return $this->volver($curso, 'fundae', 'Curso cancelado.' . ($pendiente ? ' Comunica la cancelación a FUNDAE.' : ' No hacía falta comunicar nada: el inicio no se había enviado.'));
    }

    ///////////////////Diplomas y cuestionarios////////////////////////

    // ?alumno=ID para uno solo
    public function diplomas(Request $request, Curso $curso)
    {
        try {
            $datos = $this->coordinacion->datosDiplomas($curso, $request->integer('alumno') ?: null);
        } catch (DomainException $e) {
            // Grupo sin cerrar: se vuelve a la ficha del curso (no hay bucle, no es "atrás")
            return $this->volver($curso, 'cierre', null, $e->getMessage());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido generar los diplomas.');
        }

        abort_if($datos['alumnos']->isEmpty(), 404);

        return view('curso.coordinacion.diplomas', $datos);
    }

    // Diplomas y cuestionarios: marcas por alumno; lo que se marca hoy toma la fecha de hoy
    public function seguimientoAlumnos(Request $request, Curso $curso)
    {
        $request->validate(['diploma' => 'array', 'entregado' => 'array', 'recibido' => 'array']);

        try {
            $this->coordinacion->seguimientoAlumnos(
                $curso,
                $request->input('diploma', []),
                $request->input('entregado', []),
                $request->input('recibido', [])
            );
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'cierre', 'No se han podido actualizar los diplomas y cuestionarios.');
        }

        return $this->volver($curso, 'cierre', 'Diplomas y cuestionarios actualizados.');
    }

    ///////////////////Expediente////////////////////////

    public function subirDocumento(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'tipo'       => ['required', Rule::in(array_keys(CursoDocumento::TIPOS))],
            'nombre'     => 'nullable|string|max:150',
            'persona_id' => ['nullable', 'integer', Rule::in($this->coordinacion->idsDocentes($curso))],
            'documento'  => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:20480',
        ], ['persona_id.in' => 'Ese docente no está en el curso.', 'documento.required' => 'Elige el documento.']);

        try {
            $this->coordinacion->subirDocumento($curso, $datos, $request->file('documento'), Auth::user()->persona_id);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'expediente', 'No se ha podido guardar el documento.');
        }

        return $this->volver($curso, 'expediente', 'Documento guardado en el expediente.');
    }

    public function verDocumento(Curso $curso, CursoDocumento $documento)
    {
        $this->delCurso($documento->curso_id, $curso);
        abort_unless($this->coordinacion->existeArchivo($documento->ruta), 404);

        try {
            return $this->coordinacion->respuestaArchivo($documento->ruta, $this->coordinacion->nombreDescarga($documento));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el documento.');
        }
    }

    public function borrarDocumento(Curso $curso, CursoDocumento $documento)
    {
        $this->delCurso($documento->curso_id, $curso);

        try {
            $this->coordinacion->borrarDocumento($documento);
        } catch (Throwable $e) {
            return $this->errorAccion($e, $curso, 'expediente', 'No se ha podido borrar el documento.');
        }

        return $this->volver($curso, 'expediente', 'Documento borrado.');
    }

    ///////////////////Auxiliares////////////////////////

    // El registro tiene que ser del curso de la URL
    private function delCurso($cursoId, Curso $curso): void
    {
        abort_unless((int) $cursoId === (int) $curso->id, 404);
    }

    private function volver(Curso $curso, string $pestana, ?string $ok, ?string $error = null)
    {
        return redirect()->route('curso.visualizar', [$curso, 'pestana' => $pestana])->with($error ? 'error' : 'ok', $error ?? $ok);
    }

    // Error en una acción: regla de negocio (DomainException) → su mensaje; error técnico → se registra y mensaje genérico
    private function errorAccion(Throwable $e, Curso $curso, string $pestana, string $mensaje)
    {
        if ($e instanceof DomainException) {
            return $this->volver($curso, $pestana, null, $e->getMessage());
        }

        report($e);

        return $this->volver($curso, $pestana, null, $mensaje);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}