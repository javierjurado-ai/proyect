<?php

namespace App\Http\Controllers;

use App\Models\ComunicacionFundae;
use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\CursoCalendario;
use App\Models\CursoDocente;
use App\Models\CursoDocumento;
use App\Models\Empresa;
use App\Models\Enums\EstadoCurso;
use App\Models\Enums\Tipo;
use App\Models\Rol;
use App\Services\AsistenciaService;
use App\Services\ComunicacionFundaeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Trabajo del coordinador dentro de cada curso: comunicaciones FUNDAE, asistencia y hojas de firmas,
 * cierre del grupo, cancelación, diplomas, cuestionarios de calidad y expediente.
 */
class CursoCoordinacionController extends Controller
{
    private const DISCO = 'local';

    public function __construct(
        private ComunicacionFundaeService $fundae,
        private AsistenciaService $asistencia,
    ) {}

    /* ===================== Comunicaciones FUNDAE ===================== */

    public function enviarComunicacion(Request $request, Curso $curso, ComunicacionFundae $comunicacion)
    {
        abort_unless((int) $comunicacion->curso_id === (int) $curso->id, 404);
        $datos = $request->validate([
            'fecha_envio'  => 'required|date|before_or_equal:today',
            'justificante' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], ['justificante.mimes' => 'El justificante tiene que ser PDF o imagen.', 'fecha_envio.before_or_equal' => 'La fecha de envío no puede ser futura.']);

        if ($request->hasFile('justificante')) {
            if ($comunicacion->justificante) {
                Storage::disk(self::DISCO)->delete($comunicacion->justificante);
            }
            $datos['justificante'] = $request->file('justificante')->store("cursos/{$curso->id}/fundae", self::DISCO);
        } else {
            unset($datos['justificante']);
        }

        $comunicacion->update($datos + ['persona_id' => Auth::user()->persona_id]);

        $aviso = '';
        if ($comunicacion->tipo === Tipo::Inicio) {
            $incompletos = CursoAlumno::with('persona')->where('curso_id', $curso->id)->get()->filter(fn ($a) => $a->datosQueFaltan())->count();
            $aviso = $incompletos ? " Ojo: $incompletos alumnos tienen datos sin rellenar." : '';
        }
        if ($comunicacion->fecha_limite && $comunicacion->fecha_envio->gt($comunicacion->fecha_limite)) {
            $aviso .= ' Se envió fuera de plazo.';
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
        $curso->comunicacionesFundae()->create($datos);

        return $this->volver($curso, 'fundae', 'Comunicación añadida.');
    }

    public function borrarComunicacion(Curso $curso, ComunicacionFundae $comunicacion)
    {
        abort_unless((int) $comunicacion->curso_id === (int) $curso->id, 404);
        if ($comunicacion->enviada()) {
            return $this->volver($curso, 'fundae', null, 'Una comunicación ya enviada no se borra.');
        }
        $comunicacion->delete();

        return $this->volver($curso, 'fundae', 'Comunicación pendiente borrada.');
    }

    public function verJustificante(Curso $curso, ComunicacionFundae $comunicacion)
    {
        abort_unless((int) $comunicacion->curso_id === (int) $curso->id && $comunicacion->justificante
            && Storage::disk(self::DISCO)->exists($comunicacion->justificante), 404);

        return Storage::disk(self::DISCO)->response($comunicacion->justificante);
    }

    // Grupo de cotización de los alumnos ya matriculados
    public function guardarDatosAlumnos(Request $request, Curso $curso)
    {
        $request->validate(['grupo' => 'array', 'grupo.*' => 'nullable|integer|between:1,11']);
        foreach ($request->input('grupo', []) as $id => $grupo) {
            CursoAlumno::where('curso_id', $curso->id)->where('id', $id)->update(['grupo_cotizacion' => $grupo ?: null]);
        }

        return $this->volver($curso, 'fundae', 'Datos de los alumnos guardados.');
    }

    /* ===================== Asistencia ===================== */

    public function guardarAsistencia(Request $request, Curso $curso, CursoCalendario $dia)
    {
        abort_unless((int) $dia->curso_id === (int) $curso->id, 404);
        if ($dia->fecha->gt(today())) {
            return $this->volver($curso, 'asistencia', null, 'No se puede pasar lista de una sesión que todavía no ha llegado.');
        }
        $request->validate([
            'asistencia'                 => 'array',
            'asistencia.*.horas'         => 'nullable|numeric|min:0|max:24',
            'asistencia.*.observaciones' => 'nullable|string|max:200',
        ]);

        $n = $this->asistencia->guardarSesion($curso, $dia->id, $request->input('asistencia', []));

        return redirect()->route('curso.visualizar', [$curso, 'pestana' => 'asistencia', 'sesion' => $dia->id])
            ->with('ok', "Asistencia del {$dia->fecha->format('d/m/Y')} guardada ($n alumnos).");
    }

    public function guardarTeleformacion(Request $request, Curso $curso)
    {
        $request->validate(['porcentaje' => 'array', 'porcentaje.*' => 'nullable|numeric|min:0|max:100']);
        foreach ($request->input('porcentaje', []) as $id => $pct) {
            CursoAlumno::where('curso_id', $curso->id)->where('id', $id)->update(['porcentaje_teleformacion' => $pct === '' || $pct === null ? null : $pct]);
        }

        return $this->volver($curso, 'asistencia', 'Porcentajes de teleformación guardados.');
    }

    // ?dia=ID (una sesión) o ?dia=todas (una hoja por sesión)
    public function hojaFirmas(Request $request, Curso $curso)
    {
        $curso->load(['formacion', 'empresa', 'centro', 'docentes.persona']);
        $sesiones = $request->query('dia', 'todas') === 'todas'
            ? $curso->calendario()->orderBy('fecha')->get()
            : $curso->calendario()->where('id', (int) $request->query('dia'))->get();
        abort_if($sesiones->isEmpty(), 404);

        $alumnos = app(\App\Services\MaterialAlumnosService::class)->alumnos($curso);

        return view('curso.coordinacion.hoja-firmas', compact('curso', 'sesiones', 'alumnos'));
    }

    public function subirFirmas(Request $request, Curso $curso, CursoCalendario $dia)
    {
        abort_unless((int) $dia->curso_id === (int) $curso->id, 404);
        $request->validate(['firmas' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240'], ['firmas.mimes' => 'La hoja firmada tiene que ser PDF o imagen.']);
        if ($dia->firmas_documento) {
            Storage::disk(self::DISCO)->delete($dia->firmas_documento);
        }
        $dia->update(['firmas_documento' => $request->file('firmas')->store("cursos/{$curso->id}/firmas", self::DISCO)]);

        return redirect()->route('curso.visualizar', [$curso, 'pestana' => 'asistencia', 'sesion' => $dia->id])->with('ok', 'Hoja de firmas guardada.');
    }

    public function verFirmas(Curso $curso, CursoCalendario $dia)
    {
        abort_unless((int) $dia->curso_id === (int) $curso->id && $dia->firmas_documento && Storage::disk(self::DISCO)->exists($dia->firmas_documento), 404);

        return Storage::disk(self::DISCO)->response($dia->firmas_documento);
    }

    /* ===================== Cierre y cancelación ===================== */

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

        $alumnos = CursoAlumno::where('curso_id', $curso->id)->get();
        if ($alumnos->isEmpty()) {
            return $this->volver($curso, 'cierre', null, 'El curso no tiene alumnos.');
        }

        $finalizados = 0;
        DB::transaction(function () use ($curso, $alumnos, $datos, &$finalizados) {
            foreach ($alumnos as $a) {
                $fin = ($datos['finalizado'][$a->id] ?? 'NO') === 'SI' ? 'SI' : 'NO';
                $finalizados += $fin === 'SI';
                $a->update([
                    'finalizado' => $fin,
                    'apto'       => $fin === 'SI' ? (($datos['apto'][$a->id] ?? 'SI') === 'NO' ? 'NO' : 'SI') : null,
                    'diploma'    => $fin === 'SI' ? 'SI' : 'NO',
                ]);
            }
            $curso->update(['cerrado_at' => now()]);
            $this->fundae->alCerrar($curso, $finalizados, $alumnos->count());
        });

        return $this->volver($curso, 'cierre', "Grupo cerrado: $finalizados de {$alumnos->count()} finalizan. Ya tienes pendiente la comunicación de finalización.");
    }

    public function reabrir(Curso $curso)
    {
        abort_unless(Rol::principal(Auth::user()->persona_id) === 'ADMINISTRADOR', 403);
        if (! $curso->cerrado_at) {
            return $this->volver($curso, 'cierre', null, 'El grupo no está cerrado.');
        }
        if ($curso->comunicacionesFundae()->where('tipo', Tipo::Finalizacion->value)->whereNotNull('fecha_envio')->exists()) {
            return $this->volver($curso, 'cierre', null, 'La finalización ya se comunicó a FUNDAE: no se puede reabrir.');
        }

        DB::transaction(function () use ($curso) {
            $curso->update(['cerrado_at' => null]);
            $this->fundae->alReabrir($curso);
        });

        return $this->volver($curso, 'cierre', 'Grupo reabierto.');
    }

    public function cancelar(Request $request, Curso $curso)
    {
        $datos = $request->validate(['motivo_cancelacion' => 'required|string|max:200'], ['motivo_cancelacion.required' => 'Indica el motivo de la cancelación.']);
        if ($curso->estaCerrado() || $curso->estado() === EstadoCurso::Cancelado) {
            return $this->volver($curso, 'informacion', null, 'Este curso ya está cerrado o cancelado.');
        }

        DB::transaction(function () use ($curso, $datos) {
            $curso->update(['cancelado_at' => now(), 'motivo_cancelacion' => $datos['motivo_cancelacion']]);
            $this->fundae->alCancelar($curso, $datos['motivo_cancelacion']);
        });

        $pendiente = $curso->comunicacionesFundae()->where('tipo', Tipo::Cancelacion->value)->whereNull('fecha_envio')->exists();

        return $this->volver($curso, 'fundae', 'Curso cancelado.' . ($pendiente ? ' Comunica la cancelación a FUNDAE.' : ' No hacía falta comunicar nada: el inicio no se había enviado.'));
    }

    /* ===================== Diplomas y cuestionarios ===================== */

    // ?alumno=ID para uno solo
    public function diplomas(Request $request, Curso $curso)
    {
        if (! $curso->cerrado_at) {
            return $this->volver($curso, 'cierre', null, 'Los diplomas se imprimen después de cerrar el grupo.');
        }
        $curso->load(['formacion', 'empresa']);
        $alumnos = CursoAlumno::with(['persona', 'empresa'])->where('curso_id', $curso->id)->where('finalizado', 'SI')
            ->when($request->filled('alumno'), fn ($q) => $q->where('id', $request->integer('alumno')))
            ->get()->sortBy(fn ($a) => mb_strtolower($a->persona?->primer_apellido . ' ' . $a->persona?->nombre))->values();
        abort_if($alumnos->isEmpty(), 404);

        return view('curso.coordinacion.diplomas', [
            'curso'   => $curso,
            'alumnos' => $alumnos,
            'emisor'  => $curso->empresa ?? Empresa::propia(),
            'docente' => CursoDocente::with('persona')->where('curso_id', $curso->id)->first()?->persona,
        ]);
    }

    // Diplomas y cuestionarios: marcas por alumno; lo que se marca hoy toma la fecha de hoy
    public function seguimientoAlumnos(Request $request, Curso $curso)
    {
        if (! $curso->cerrado_at) {
            return $this->volver($curso, 'cierre', null, 'Primero cierra el grupo.');
        }
        $request->validate(['diploma' => 'array', 'entregado' => 'array', 'recibido' => 'array']);

        foreach (CursoAlumno::where('curso_id', $curso->id)->where('finalizado', 'SI')->get() as $a) {
            $marca = fn ($campo, $clave) => $request->boolean("$clave.{$a->id}") ? ($a->$campo ?? today()) : null;
            $a->update([
                'diploma_entregado'      => $marca('diploma_entregado', 'diploma'),
                'cuestionario_entregado' => $marca('cuestionario_entregado', 'entregado'),
                'cuestionario_recibido'  => $marca('cuestionario_recibido', 'recibido'),
            ]);
        }

        return $this->volver($curso, 'cierre', 'Diplomas y cuestionarios actualizados.');
    }

    /* ===================== Expediente ===================== */

    public function subirDocumento(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'tipo'       => ['required', Rule::in(array_keys(CursoDocumento::TIPOS))],
            'nombre'     => 'nullable|string|max:150',
            'persona_id' => ['nullable', 'integer', Rule::in(CursoDocente::where('curso_id', $curso->id)->pluck('persona_id')->all())],
            'documento'  => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:20480',
        ], ['persona_id.in' => 'Ese docente no está en el curso.', 'documento.required' => 'Elige el documento.']);
        if ($datos['tipo'] === 'CV_DOCENTE' && empty($datos['persona_id'])) {
            return $this->volver($curso, 'expediente', null, 'Indica de qué docente es el CV.');
        }

        $archivo = $request->file('documento');
        CursoDocumento::create([
            'curso_id'     => $curso->id,
            'tipo'         => $datos['tipo'],
            'nombre'       => ($datos['nombre'] ?? null) ?: mb_substr($archivo->getClientOriginalName(), 0, 150),
            'ruta'         => $archivo->store("cursos/{$curso->id}/expediente", self::DISCO),
            'persona_id'   => $datos['tipo'] === 'CV_DOCENTE' ? $datos['persona_id'] : null,
            'subido_por'   => Auth::user()->persona_id,
            'fecha_subida' => now(),
        ]);

        return $this->volver($curso, 'expediente', 'Documento guardado en el expediente.');
    }

    public function verDocumento(Curso $curso, CursoDocumento $documento)
    {
        abort_unless((int) $documento->curso_id === (int) $curso->id && Storage::disk(self::DISCO)->exists($documento->ruta), 404);

        return Storage::disk(self::DISCO)->response($documento->ruta, $documento->nombre . '.' . pathinfo($documento->ruta, PATHINFO_EXTENSION));
    }

    public function borrarDocumento(Curso $curso, CursoDocumento $documento)
    {
        abort_unless((int) $documento->curso_id === (int) $curso->id, 404);
        Storage::disk(self::DISCO)->delete($documento->ruta);
        $documento->delete();

        return $this->volver($curso, 'expediente', 'Documento borrado.');
    }

    private function volver(Curso $curso, string $pestana, ?string $ok, ?string $error = null)
    {
        return redirect()->route('curso.visualizar', [$curso, 'pestana' => $pestana])->with($error ? 'error' : 'ok', $error ?? $ok);
    }
}