<?php

namespace App\Services;

use App\Models\ComunicacionFundae;
use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\CursoAulaVirtual;
use App\Models\CursoCalendario;
use App\Models\CursoDocente;
use App\Models\CursoDocumento;
use App\Models\CursoPersonaRegistro;
use App\Models\DocenteTutoria;
use App\Models\Empresa;
use App\Models\EmpresaCcc;
use App\Models\Enums\EstadoCurso;
use App\Models\Enums\Tipo;
use App\Models\Enums\TipoRegistro;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Trabajo del coordinador dentro de cada curso: comunicaciones FUNDAE, asistencia y hojas de firmas,
 * cierre del grupo, cancelación, diplomas, cuestionarios de calidad y expediente.
 *
 * Las reglas de negocio que impiden una acción lanzan DomainException con un mensaje para el usuario;
 * cualquier otra excepción es un error técnico.
 */
class CursoCoordinacionService
{
    private const DISCO = 'local';

    public function __construct(
        private ComunicacionFundaeService $fundae,
        private AsistenciaService $asistencia,
        private MaterialAlumnosService $materialAlumnos,
        private BonificacionService $bonificacion,
    ) {}

    /* ------------------------------------------------------------------ */
    /*  Comunicaciones FUNDAE                                              */
    /* ------------------------------------------------------------------ */

    // Marca la comunicación como enviada y devuelve los avisos para el usuario ('' si no hay)
    public function enviarComunicacion(Curso $curso, ComunicacionFundae $comunicacion, string $fechaEnvio, ?UploadedFile $justificante, int $personaId): string
    {
        $datos = ['fecha_envio' => $fechaEnvio, 'persona_id' => $personaId];

        if ($justificante) {
            $anterior = $comunicacion->justificante;
            $this->conArchivo($justificante, "cursos/{$curso->id}/fundae", fn($ruta) => $comunicacion->update($datos + ['justificante' => $ruta]));
            // El justificante anterior solo se borra cuando el nuevo ya está guardado
            $this->borrarArchivo($anterior);
        } else {
            $comunicacion->update($datos);
        }

        $aviso = '';
        if ($comunicacion->tipo === Tipo::Inicio) {
            $incompletos = CursoAlumno::with(['persona', 'empresaCcc'])->where('curso_id', $curso->id)->get()->filter(fn($a) => $a->datosQueFaltan())->count();
            $aviso = $incompletos ? " Ojo: $incompletos alumnos tienen datos sin rellenar." : '';
        }
        if ($comunicacion->fecha_limite && $comunicacion->fecha_envio->gt($comunicacion->fecha_limite)) {
            $aviso .= ' Se envió fuera de plazo.';
        }

        return $aviso;
    }

    // Comunicación añadida a mano (por ejemplo, un cambio de docente o de participantes)
    public function nuevaComunicacion(Curso $curso, array $datos): void
    {
        $curso->comunicacionesFundae()->create($datos);
    }

    public function borrarComunicacion(ComunicacionFundae $comunicacion): void
    {
        if ($comunicacion->enviada()) {
            throw new DomainException('Una comunicación ya enviada no se borra.');
        }

        $comunicacion->delete();
    }

    /**
     * Datos FUNDAE de los alumnos ya matriculados. Cada clave es [id curso_alumno => valor]:
     *  ccc (id de empresa_ccc), horas (horas en jornada), area (área funcional), grupo (grupo de cotización, opcional).
     * Solo se guarda lo que llega con valor. Lanza DomainException si la cuenta no es de la empresa
     * del alumno o si las horas pasan de las del curso.
     */
    public function guardarDatosAlumnos(Curso $curso, array $datos): int
    {
        $horasCurso = app(LimitesImparticionService::class)->horasTotales($curso);
        $alumnos = CursoAlumno::where('curso_id', $curso->id)->get()->keyBy('id');
        $ids = collect($datos)->flatMap(fn($v) => array_keys((array) $v))->unique();
        $guardados = 0;

        DB::transaction(function () use ($datos, $alumnos, $ids, $horasCurso, &$guardados) {
            foreach ($ids as $id) {
                $a = $alumnos->get((int) $id);
                if (! $a) {
                    continue;
                }
                $cambios = [];

                if (($ccc = $datos['ccc'][$id] ?? '') !== '') {
                    if (! EmpresaCcc::where('id', $ccc)->where('empresa_id', $a->empresa_id)->exists()) {
                        throw new DomainException('La cuenta de cotización elegida no es de la empresa del alumno.');
                    }
                    $cambios['empresa_ccc_id'] = (int) $ccc;
                }
                if (($horas = $datos['horas'][$id] ?? '') !== '') {
                    if ((float) $horas > $horasCurso + 0.001) {
                        throw new DomainException('Las horas en jornada no pueden pasar de las del curso (' . $horasCurso . ' h).');
                    }
                    $cambios['horas_en_jornada'] = round((float) $horas, 2);
                    $cambios['jornada_laboral'] = (float) $horas > 0 ? 'SI' : 'NO';
                }
                if (($area = $datos['area'][$id] ?? '') !== '') {
                    $cambios['area_funcional'] = $area;
                }
                if (($grupo = $datos['grupo'][$id] ?? '') !== '') {
                    $cambios['grupo_cotizacion'] = (int) $grupo;
                }

                if ($cambios) {
                    $a->update($cambios);
                    $guardados++;
                }
            }
        });

        return $guardados;
    }

    /* ------------------------------------------------------------------ */
    /*  Asistencia                                                         */
    /* ------------------------------------------------------------------ */

    // Devuelve el número de alumnos guardados
    public function guardarAsistencia(Curso $curso, CursoCalendario $dia, array $asistencia): int
    {
        if ($curso->modalidad?->value === 'TELEFORMACION') {
            throw new DomainException('En teleformación no se pasa lista: la asistencia sale de los datos de la plataforma.');
        }
        if ($dia->fecha->gt(today())) {
            throw new DomainException('No se puede pasar lista de una sesión que todavía no ha llegado.');
        }

        return $this->asistencia->guardarSesion($curso, $dia->id, $asistencia);
    }

    // Datos de la plataforma: $actividades = [id curso_alumno => % actividades], $conexion = [id curso_alumno => horas conectado]
    public function guardarTeleformacion(Curso $curso, array $actividades, array $conexion): void
    {
        if ($curso->estaCerrado()) {
            throw new DomainException('El grupo está cerrado: reábrelo para cambiar los datos de teleformación.');
        }
        if (! $curso->tieneTeleformacion()) {
            throw new DomainException('Este curso no tiene parte en teleformación.');
        }

        $vacio = fn($v) => $v === '' || $v === null ? null : (float) $v;
        DB::transaction(function () use ($curso, $actividades, $conexion, $vacio) {
            foreach (CursoAlumno::where('curso_id', $curso->id)->get() as $a) {
                if (! array_key_exists($a->id, $actividades) && ! array_key_exists($a->id, $conexion)) {
                    continue;
                }
                $act = $vacio($actividades[$a->id] ?? null);
                $a->update([
                    'porcentaje_actividades'   => $act,
                    'horas_conexion'           => $vacio($conexion[$a->id] ?? null),
                    'porcentaje_teleformacion' => $act, // columna antigua, mientras exista
                ]);
            }
        });
    }

    // Tutoría de un docente del curso (medio de atención al alumno en teleformación)
    public function guardarTutoria(Curso $curso, int $cursoDocenteId, string $tipo, ?string $descripcion): void
    {
        $docente = CursoDocente::where('curso_id', $curso->id)->find($cursoDocenteId)
            ?? throw new DomainException('Ese docente no está en el curso.');
        DocenteTutoria::create(['curso_docente_id' => $docente->id, 'tipo_tutoria' => $tipo, 'descripcion' => $descripcion ?: null]);
    }

    public function borrarTutoria(Curso $curso, int $tutoriaId): void
    {
        $borradas = DocenteTutoria::where('id', $tutoriaId)
            ->whereIn('curso_docente_id', CursoDocente::where('curso_id', $curso->id)->select('id'))
            ->delete();
        if (! $borradas) {
            throw new DomainException('Esa tutoría no es de este curso.');
        }
    }

    // Acceso a la plataforma o al aula virtual para los controles de FUNDAE. La clave en blanco deja la que había.
    public function guardarPlataforma(Curso $curso, array $datos, int $personaId): void
    {
        DB::transaction(function () use ($curso, $datos, $personaId) {
            $aula = $curso->aulaVirtual ?? new CursoAulaVirtual(['curso_id' => $curso->id]);
            $aula->fill([
                'medio'           => $datos['medio'],
                'url_plataforma'  => $datos['url_plataforma'],
                'conexion'        => mb_substr($datos['url_plataforma'], 0, 100),
                'usuario_control' => $datos['usuario_control'] ?? null,
                'contacto'        => $datos['contacto'] ?? '',
                'telefono'        => $datos['telefono'] ?? '',
            ]);
            if (! empty($datos['borrar_clave'])) {
                $aula->clave_control = null;
            } elseif (filled($datos['clave_control'] ?? null)) {
                $aula->clave_control = $datos['clave_control'];
            }
            $aula->save();

            CursoPersonaRegistro::create([
                'tipo_registro' => TipoRegistro::Asistencia,
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'curso_id'      => $curso->id,
                'persona_id'    => $personaId,
            ]);
        });
    }

    // Datos de la vista curso.coordinacion.hoja-firmas. $dia: id de una sesión o 'todas'
    public function datosHojaFirmas(Curso $curso, string $dia): array
    {
        $curso->load(['formacion', 'empresa', 'centro', 'docentes.persona']);

        $sesiones = $dia === 'todas'
            ? $curso->calendario()->orderBy('fecha')->get()
            : $curso->calendario()->where('id', (int) $dia)->get();

        $alumnos = $this->materialAlumnos->alumnos($curso);

        return compact('curso', 'sesiones', 'alumnos');
    }

    public function subirFirmas(Curso $curso, CursoCalendario $dia, UploadedFile $firmas): void
    {
        if ($curso->modalidad?->value === 'TELEFORMACION') {
            throw new DomainException('En teleformación no hay hojas de firmas: sube el registro de conexiones en el expediente.');
        }
        $anterior = $dia->firmas_documento;
        $this->conArchivo($firmas, "cursos/{$curso->id}/firmas", fn($ruta) => $dia->update(['firmas_documento' => $ruta]));
        $this->borrarArchivo($anterior);
    }

    /* ------------------------------------------------------------------ */
    /*  Cierre y cancelación                                               */
    /* ------------------------------------------------------------------ */

    // Cierra el grupo y devuelve ['finalizados' => n, 'total' => n]
    public function cerrar(Curso $curso, array $finalizado, array $apto): array
    {
        if ($curso->estado() !== EstadoCurso::Finalizado || $curso->estaCerrado()) {
            throw new DomainException('Solo se cierra un grupo que ya ha terminado y no está cerrado ni cancelado.');
        }
        // Sin marcar quién finaliza se daría a todos por no finalizados (bonificación 0): hay que hacerlo en la pestaña Cierre
        if (! $finalizado) {
            throw new DomainException('Para cerrar el grupo marca quién finaliza en la pestaña Cierre.');
        }

        $alumnos = CursoAlumno::with('persona')->where('curso_id', $curso->id)->get();
        if ($alumnos->isEmpty()) {
            throw new DomainException('El curso no tiene alumnos.');
        }

        // La parte en línea no admite justificantes: sin el 75 % de actividades y de conexión no finaliza
        if ($curso->tieneTeleformacion()) {
            $horasTele = (float) $curso->horas_teleformacion;
            $noLlegan = $alumnos->filter(fn($a) => ($finalizado[$a->id] ?? 'NO') === 'SI' && ! $this->asistencia->teleformacion($a, $horasTele)['ok']);
            if ($noLlegan->isNotEmpty()) {
                $nombres = $noLlegan->map(fn($a) => trim($a->persona?->nombre . ' ' . $a->persona?->primer_apellido))->implode(', ');
                throw new DomainException('No pueden finalizar sin el ' . AsistenciaService::MINIMO . ' % de actividades y '
                    . AsistenciaService::MINIMO . ' % de conexión en la parte en línea (pestaña Asistencia): ' . $nombres . '.');
            }
        }

        $finalizados = 0;
        DB::transaction(function () use ($curso, $alumnos, $finalizado, $apto, &$finalizados) {
            foreach ($alumnos as $a) {
                $fin = ($finalizado[$a->id] ?? 'NO') === 'SI' ? 'SI' : 'NO';
                $finalizados += $fin === 'SI';
                $a->update([
                    'finalizado' => $fin,
                    'apto'       => $fin === 'SI' ? (($apto[$a->id] ?? 'SI') === 'NO' ? 'NO' : 'SI') : null,
                    'diploma'    => $fin === 'SI' ? 'SI' : 'NO',
                ]);
            }
            $curso->update(['cerrado_at' => now()]);
            // Lo que se bonifica de verdad: solo con los alumnos que finalizan
            $this->bonificacion->fijarAlCerrar($curso);
            $this->fundae->alCerrar($curso, $finalizados, $alumnos->count());
        });

        return ['finalizados' => $finalizados, 'total' => $alumnos->count()];
    }

    public function reabrir(Curso $curso): void
    {
        if (! $curso->cerrado_at) {
            throw new DomainException('El grupo no está cerrado.');
        }
        if ($curso->comunicacionesFundae()->where('tipo', Tipo::Finalizacion->value)->whereNotNull('fecha_envio')->exists()) {
            throw new DomainException('La finalización ya se comunicó a FUNDAE: no se puede reabrir.');
        }

        DB::transaction(function () use ($curso) {
            $curso->update(['cerrado_at' => null]);
            $this->bonificacion->borrarAlReabrir($curso);
            $this->fundae->alReabrir($curso);
        });
    }

    // Cancela el curso y devuelve si queda pendiente comunicar la cancelación a FUNDAE
    public function cancelar(Curso $curso, string $motivo): bool
    {
        if ($curso->estaCerrado() || $curso->estado() === EstadoCurso::Cancelado) {
            throw new DomainException('Este curso ya está cerrado o cancelado.');
        }

        DB::transaction(function () use ($curso, $motivo) {
            $curso->update(['cancelado_at' => now(), 'motivo_cancelacion' => $motivo]);
            $this->fundae->alCancelar($curso, $motivo);
        });

        return $curso->comunicacionesFundae()->where('tipo', Tipo::Cancelacion->value)->whereNull('fecha_envio')->exists();
    }

    /* ------------------------------------------------------------------ */
    /*  Diplomas y cuestionarios                                           */
    /* ------------------------------------------------------------------ */

    // Datos de la vista curso.coordinacion.diplomas ($alumnoId para uno solo)
    public function datosDiplomas(Curso $curso, ?int $alumnoId): array
    {
        if (! $curso->cerrado_at) {
            throw new DomainException('Los diplomas se imprimen después de cerrar el grupo.');
        }

        $curso->load(['formacion', 'empresa']);
        $alumnos = CursoAlumno::with(['persona', 'empresa'])->where('curso_id', $curso->id)->where('finalizado', 'SI')
            ->when($alumnoId, fn($q) => $q->where('id', $alumnoId))
            ->get()
            ->sortBy(fn($a) => mb_strtolower($a->persona?->primer_apellido . ' ' . $a->persona?->nombre))
            ->values();

        return [
            'curso'   => $curso,
            'alumnos' => $alumnos,
            'emisor'  => $curso->empresa ?? Empresa::propia(),
            'docente' => CursoDocente::with('persona')->where('curso_id', $curso->id)->first()?->persona,
        ];
    }

    // Marcas por alumno; lo que se marca hoy toma la fecha de hoy y lo ya marcado conserva su fecha
    public function seguimientoAlumnos(Curso $curso, array $diploma, array $entregado, array $recibido): void
    {
        if (! $curso->cerrado_at) {
            throw new DomainException('Primero cierra el grupo.');
        }

        DB::transaction(function () use ($curso, $diploma, $entregado, $recibido) {
            foreach (CursoAlumno::where('curso_id', $curso->id)->where('finalizado', 'SI')->get() as $a) {
                $marca = fn(string $campo, array $marcas) => filter_var($marcas[$a->id] ?? false, FILTER_VALIDATE_BOOLEAN)
                    ? ($a->$campo ?? today())
                    : null;

                $a->update([
                    'diploma_entregado'      => $marca('diploma_entregado', $diploma),
                    'cuestionario_entregado' => $marca('cuestionario_entregado', $entregado),
                    'cuestionario_recibido'  => $marca('cuestionario_recibido', $recibido),
                ]);
            }
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Expediente                                                         */
    /* ------------------------------------------------------------------ */

    // Ids de las personas que son docentes del curso (para validar el CV)
    public function idsDocentes(Curso $curso): array
    {
        return CursoDocente::where('curso_id', $curso->id)->pluck('persona_id')->all();
    }

    public function subirDocumento(Curso $curso, array $datos, UploadedFile $archivo, int $subidoPor): void
    {
        $esCv = $datos['tipo'] === 'CV_DOCENTE';
        if ($esCv && empty($datos['persona_id'])) {
            throw new DomainException('Indica de qué docente es el CV.');
        }

        $this->conArchivo($archivo, "cursos/{$curso->id}/expediente", function ($ruta) use ($curso, $datos, $archivo, $esCv, $subidoPor) {
            $documento = CursoDocumento::create([
                'curso_id'     => $curso->id,
                'tipo'         => $datos['tipo'],
                'nombre'       => ($datos['nombre'] ?? null) ?: mb_substr($archivo->getClientOriginalName(), 0, 150),
                'ruta'         => $ruta,
                'persona_id'   => $esCv ? $datos['persona_id'] : null,
                'subido_por'   => $subidoPor,
                'fecha_subida' => now(),
            ]);

            CursoPersonaRegistro::create([
                'tipo_registro' => TipoRegistro::SubirExpediente,
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'curso_id'      => $curso->id,
                'persona_id'    => $subidoPor,
            ]);

            return $documento;
        });
    }

    public function borrarDocumento(CursoDocumento $documento): void
    {
        $ruta = $documento->ruta;
        // Primero el registro: si falla, el archivo sigue en su sitio
        $documento->delete();
        $this->borrarArchivo($ruta);
    }

    /* ------------------------------------------------------------------ */
    /*  Archivos                                                           */
    /* ------------------------------------------------------------------ */

    public function existeArchivo(?string $ruta): bool
    {
        return $ruta && Storage::disk(self::DISCO)->exists($ruta);
    }

    public function respuestaArchivo(string $ruta, ?string $nombre = null): StreamedResponse
    {
        /** @var FilesystemAdapter $disco */
        $disco = Storage::disk(self::DISCO);

        return $disco->response($ruta, $nombre);
    }

    // Nombre de descarga de un documento del expediente: su nombre + la extensión del archivo
    public function nombreDescarga(CursoDocumento $documento): string
    {
        return $documento->nombre . '.' . pathinfo($documento->ruta, PATHINFO_EXTENSION);
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Guarda el archivo y ejecuta $guardar con su ruta; si falla, borra el archivo para no dejar huérfanos
    private function conArchivo(UploadedFile $archivo, string $carpeta, callable $guardar): void
    {
        $ruta = $archivo->store($carpeta, self::DISCO);
        if ($ruta === false) {
            throw new RuntimeException("No se ha podido guardar el archivo en $carpeta.");
        }

        try {
            $guardar($ruta);
        } catch (Throwable $e) {
            Storage::disk(self::DISCO)->delete($ruta);
            throw $e;
        }
    }

    private function borrarArchivo(?string $ruta): void
    {
        if ($ruta) {
            Storage::disk(self::DISCO)->delete($ruta);
        }
    }
}
