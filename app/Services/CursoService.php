<?php

namespace App\Services;

use App\Support\Paginacion;
use App\Models\Almacen;
use App\Models\Aula;
use App\Models\Centro;
use App\Models\Coste;
use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\CursoAlumnoPersonaRegitro;
use App\Models\EmpresaCcc;
use App\Models\CursoCalendario;
use App\Models\CursoContacto;
use App\Models\CursoDocente;
use App\Models\CursoDocentePersonaRegistro;
use App\Models\CursoPersonaRegistro;
use App\Models\Empresa;
use App\Models\EmpresaRLT;
use App\Models\Enums\Categoria;
use App\Models\Enums\AreaFuncional;
use App\Models\Enums\CategoriaProfesional;
use App\Models\Enums\EstadoAula;
use App\Models\Enums\EstadoCurso;
use App\Models\Enums\EstadoLogistica;
use App\Models\Enums\EstadoPresupuesto;
use App\Models\Enums\LOPD;
use App\Models\Enums\Modalidad;
use App\Models\Enums\NivelFormacion;
use App\Models\Enums\NivelEstudio;
use App\Models\Enums\RolEmpresa;
use App\Models\Enums\TipoContrato;
use App\Models\Enums\TipoRegistro;
use App\Models\Enums\TipoRol;
use App\Models\Enums\Turno;
use App\Models\Enums\UsoAula;
use App\Models\Formacion;
use App\Models\GrupoEmpresa;
use App\Models\Persona;
use App\Models\PeticionesLogistica;
use App\Models\PeticionesLogisticaPersonaRegistro;
use App\Models\PeticionProducto;
use App\Models\Presupuesto;
use App\Models\PresupuestoPersona;
use App\Models\Rol;
use App\Notifications\CursoPendienteDeCrear;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CursoService
{
    public function __construct(
        private CalendarioCursoService $calendario,
        private ComunicacionFundaeService $fundae,
        private ComercialService $comercial,
        private PedidoCursoService $pedidos,
        private DisponibilidadService $disponibilidad,
        private AsistenciaService $asistencia,
        private ExpedienteService $expediente,
        private BonificacionService $bonificacion,
        private LimitesImparticionService $limites,
        private DisponibilidadDocenteService $disponibilidadDocente,
        private ContratoDocenteService $contratosDocente,
        private DisponibilidadAulaService $disponibilidadAula,
    ) {}

    /* ------------------------------------------------------------------ */
    /*  Usuario                                                            */
    /* ------------------------------------------------------------------ */

    // Rol principal y nombre completo de una persona
    public function datosUsuario(?int $personaId): array
    {
        $rol = $personaId ? Rol::principal($personaId) : null;
        $persona = Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId);
        $nombre = $this->nombreCompleto($persona);

        return compact('rol', 'nombre');
    }

    public function existePersona(?int $personaId): bool
    {
        return Persona::whereKey($personaId)->exists();
    }

    private function nombreCompleto(?Persona $persona): string
    {
        return collect([$persona?->nombre, $persona?->primer_apellido, $persona?->segundo_apellido])
            ->filter()
            ->implode(' ');
    }

    /* ------------------------------------------------------------------ */
    /*  Listado                                                            */
    /* ------------------------------------------------------------------ */

    // Normaliza los filtros del listado. Las claves tienen el nombre de las variables de la vista.
    public function filtros(array $query): array
    {
        $t = fn(string $k) => trim((string) ($query[$k] ?? ''));

        return [
            'fInicio'          => $t('fecha_inicio'),
            'fFin'             => $t('fecha_fin'),
            'formacionNombre'  => $t('formacion_nombre'),
            'empresaFormadora' => $t('empresa_formadora'),
            'empresaCliente'   => $t('empresa_cliente'),
            'estadoCurso'      => EstadoCurso::tryFrom((string) ($query['estado_curso'] ?? ''))?->value ?? '',
            'modalidad'        => $query['modalidad'] ?? '',
            'codigoAccion'     => $t('codigo_accion'),
            'codigoGrupo'      => $t('codigo_grupo'),
            'fundae'           => $query['fundae'] ?? null,
        ];
    }

    // Devuelve ['cursos' => paginador, 'totalCursos' => int]
    public function listado(array $f, string $rol, int $personaId, int $porPagina = Paginacion::POR_PAGINA): array
    {
        // Clientes del curso: los que vienen de los alumnos y los que vienen del presupuesto (grupo_empresa).
        $parejas = DB::table('curso_alumno')
            ->select('curso_id', 'empresa_id')
            ->whereNotNull('empresa_id')
            ->union(
                DB::table('grupo_empresa')
                    ->select('curso_id', 'empresa_id')
                    ->whereNotNull('empresa_id')
            );

        $base = Curso::query()
            ->leftJoinSub($parejas, 'ca', 'ca.curso_id', '=', 'curso.id')
            ->leftJoin('empresa as ec', 'ec.id', '=', 'ca.empresa_id')
            ->when(
                $rol == TipoRol::Coordinador->value,
                fn($q) => $q->whereIn('curso.id', CursoContacto::where('persona_id', $personaId)->select('curso_id'))
            )
            ->when($f['fInicio'] !== '', fn($q) => $q->whereDate('curso.fecha_fin', '>=', $f['fInicio']))
            ->when($f['fFin'] !== '', fn($q) => $q->whereDate('curso.fecha_inicio', '<=', $f['fFin']))
            ->when(
                $f['formacionNombre'] !== '',
                fn($q) => $q->whereHas('formacion', fn($s) => $s->where('nombre', 'like', "%{$f['formacionNombre']}%"))
            )
            ->when(
                $f['empresaFormadora'] !== '',
                fn($q) => $q->whereHas('empresa', fn($s) => $s->where('nombre', 'like', "%{$f['empresaFormadora']}%"))
            )
            ->when($f['empresaCliente'] !== '', fn($q) => $q->where('ec.nombre', 'like', "%{$f['empresaCliente']}%"))
            ->when($f['modalidad'] !== '', fn($q) => $q->where('curso.modalidad', $f['modalidad']))
            ->when($f['codigoAccion'] !== '', fn($q) => $q->where('curso.codigo_accion', 'like', "%{$f['codigoAccion']}%"))
            ->when($f['codigoGrupo'] !== '', fn($q) => $q->where('curso.codigo_grupo', 'like', "%{$f['codigoGrupo']}%"))
            ->when($f['estadoCurso'] !== '', fn($q) => $q->enEstado(EstadoCurso::from($f['estadoCurso'])))
            ->when(
                $f['fundae'] === 'pendientes',
                fn($q) => $q->whereHas('comunicacionesFundae', fn($c) => $c->whereNull('fecha_envio'))
            );

        $totalCursos = (clone $base)->distinct()->count('curso.id');

        /** @var LengthAwarePaginator $cursos */
        $cursos = (clone $base)
            ->select('curso.*', 'ec.id as cliente_id', 'ec.nombre as cliente_nombre')
            ->with(['formacion', 'empresa'])
            ->with(['comunicacionesFundae' => fn($q) => $q->whereNull('fecha_envio')])
            ->orderBy('curso.fecha_inicio', 'asc')
            ->orderBy('curso.id')
            ->orderBy('ec.nombre')
            ->paginate($porPagina)
            ->withQueryString();

        return compact('cursos', 'totalCursos');
    }

    // Opciones de los desplegables de filtro del listado (claves = variables de la vista)
    public function opcionesFiltro(): array
    {
        return [
            'empresasFiltro'    => Empresa::whereHas('cursos')->orderBy('nombre')->pluck('nombre'),
            'clientesFiltro'    => Empresa::whereIn('id', DB::table('curso_alumno')->whereNotNull('empresa_id')->select('empresa_id'))
                ->orderBy('nombre')->pluck('nombre'),
            'estadosFiltro'     => EstadoCurso::opciones(),
            'formacionesFiltro' => Formacion::whereHas('cursos')->orderBy('nombre')->pluck('nombre'),
            'modalidadesFiltro' => $this->modalidades(),
            'accionesFiltro'    => Curso::whereNotNull('codigo_accion')->distinct()->pluck('codigo_accion', 'codigo_accion'),
            'gruposFiltro'      => Curso::whereNotNull('codigo_grupo')->distinct()->pluck('codigo_grupo', 'codigo_grupo'),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Ficha del curso                                                    */
    /* ------------------------------------------------------------------ */

    // Todos los datos de la vista curso.visualizar (menos el nombre del usuario)
    public function datosVisualizacion(Curso $curso, ?string $rol, int $sesionId = 0): array
    {
        // Los datos personales solo los ven administrador y coordinador: para el resto ni se consultan.
        $puedeVerPersonas = in_array($rol, [TipoRol::Administrador->value, TipoRol::Coordinador->value], true);
        // El material (carrito y pedidos) tampoco lo ve el comercial
        $puedePedirMaterial = $puedeVerPersonas;

        $curso->load(['formacion', 'presupuesto.empresa', 'centro']);

        if ($puedeVerPersonas) {
            $curso->load(['alumnos.persona', 'alumnos.empresa', 'docentes.persona']);
        }

        // Petición sin enviar (estado NULL) y sus productos
        $peticionSinEstado = PeticionesLogistica::with(['solicitante', 'centro'])
            ->where('curso_id', $curso->id)
            ->whereNull('estado')
            ->first();

        // Peticiones ya enviadas a logística
        $peticiones = PeticionesLogistica::with(['solicitante', 'centro', 'peticionProductos.articulo'])
            ->where('curso_id', $curso->id)
            ->whereNotNull('estado')
            ->latest('fecha')
            ->get();

        $productos = $peticionSinEstado
            ? PeticionProducto::with('articulo')->where('peticiones_logistica_id', $peticionSinEstado->id)->get()
            : collect();

        $carrito = $this->resumenCarrito($curso, $peticionSinEstado, $productos, $puedePedirMaterial);

        $empresasCurso = $this->empresasDelCurso($curso);
        $puedeEditarEmpresas = in_array($rol, ['ADMINISTRADOR', 'COORDINADOR', 'COMERCIAL','SUPERADMINISTRADOR'], true);

        $opcionesEmpresas = $puedeEditarEmpresas
            ? Empresa::where('activo', true)->conRol(RolEmpresa::Cliente)
            ->whereNotIn('id', $empresasCurso->pluck('empresa.id'))->orderBy('nombre')->pluck('nombre', 'id')
            : collect();

        // Presupuestos para añadir empresas al curso:
        //  - el del propio curso (curso.presupuesto_id) siempre, aunque su formación no coincida, y el primero;
        //  - los aceptados de la misma formación que no estén ya en otro curso ni sean de una empresa que ya está en este.
        $presupuestosLibres = $puedeEditarEmpresas
            ? Presupuesto::with('empresa:id,nombre')
            ->where('estado_presupuesto', EstadoPresupuesto::Aceptado)
            ->whereNotNull('empresa_id')
            ->where(fn($q) => $q
                ->where('id', $curso->presupuesto_id)
                ->orWhere(fn($q) => $q
                    ->where('formacion_id', $curso->formacion_id)
                    ->whereNotIn('empresa_id', $empresasCurso->pluck('empresa.id'))
                    ->whereNotIn('id', Curso::whereNotNull('presupuesto_id')->where('id', '!=', $curso->id)->select('presupuesto_id'))))
            ->orderByRaw('id = ? desc', [(int) $curso->presupuesto_id])
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(fn($p) => [$p->id => $p->numero . ' · ' . ($p->empresa?->nombre ?? 'sin empresa') . ' · '
                . number_format((float) $p->importe_bonificado, 2, ',', '.') . ' €'
                . ($p->id === $curso->presupuesto_id ? ' · presupuesto de este curso' : '')])
            : collect();

        $coordinacion = $puedeVerPersonas ? $this->datosCoordinacion($curso, $rol, $sesionId) : null;

        // Límites de impartición de FUNDAE: plazas del grupo y lo que no cumple el curso ahora mismo
        $plazas = $this->limites->plazas($curso);
        $problemasImparticion = $this->limites->problemas($curso);
        $horasDiaMaximas = $this->limites->unaSolaJornada($curso) ? null : $this->limites->horasDiaMaximas();

        return compact(
            'curso',
            'rol',
            'puedeVerPersonas',
            'puedePedirMaterial',
            'productos',
            'peticiones',
            'carrito',
            'empresasCurso',
            'puedeEditarEmpresas',
            'opcionesEmpresas',
            'presupuestosLibres',
            'coordinacion',
            'plazas',
            'problemasImparticion',
            'horasDiaMaximas'
        );
    }

    // Carrito: almacén, fechas y cuántos hay libres de cada artículo para esas fechas
    private function resumenCarrito(Curso $curso, ?PeticionesLogistica $peticion, Collection $productos, bool $puedePedir): array
    {
        if (! $puedePedir || $productos->isEmpty()) {
            return ['almacenes' => collect(), 'almacen' => null, 'desde' => null, 'hasta' => null, 'libres' => []];
        }

        [$desde, $hasta] = $this->pedidos->fechasPorDefecto($curso);
        $almacen = ($peticion->almacen_id ? Almacen::find($peticion->almacen_id) : null) ?? $this->pedidos->almacenPorDefecto($curso);
        $articulos = $productos->pluck('articulo')->filter()->unique('id');
        $desde = $peticion->fecha_necesaria ?? $desde;
        $hasta = $peticion->fecha_devolucion_prevista ?? $hasta;

        return [
            'almacenes' => Almacen::where('activo', true)->orderBy('nombre')->pluck('nombre', 'id'),
            'almacen'   => $almacen,
            'desde'     => $desde,
            'hasta'     => $hasta,
            'libres'    => $almacen && $articulos->isNotEmpty()
                ? $this->pedidos->libres($almacen->id, $articulos, $desde, $hasta)
                : [],
        ];
    }

    // FUNDAE, asistencia, cierre y expediente (administrador y coordinador)
    private function datosCoordinacion(Curso $curso, ?string $rol, int $sesionId): array
    {
        $asistencia = $this->asistencia->resumen($curso);
        $sesion = $asistencia['sesiones']->firstWhere('id', $sesionId)
            ?? $asistencia['sin_lista']->first()
            ?? $asistencia['sesiones']->filter(fn($s) => $s->fecha->lte(today()))->last()
            ?? $asistencia['sesiones']->first();
        $expediente = $this->expediente->comprobar($curso);

        return [
            'estado'         => $curso->estado(),
            'comunicaciones' => $curso->comunicacionesFundae()->with('persona')
                ->orderByRaw('CASE WHEN fecha_envio IS NULL THEN 0 ELSE 1 END')->orderBy('fecha_limite')->get(),
            'incompletos'    => $curso->alumnos()->with(['persona', 'empresa.ccc', 'empresaCcc'])->get()->filter(fn($a) => $a->datosQueFaltan()),
            'horasCurso'     => $this->limites->horasTotales($curso),
            'asistencia'     => $asistencia,
            'sesion'         => $sesion,
            'expediente'     => $expediente,
            'progreso'       => $this->expediente->progreso($expediente),
            'aulaVirtual'    => $curso->aulaVirtual,
            'tutorias'       => \App\Models\DocenteTutoria::whereIn('curso_docente_id', $curso->docentes->pluck('id'))->get()->groupBy('curso_docente_id'),
            'documentos'     => $curso->documentos()->with('persona')->orderByDesc('fecha_subida')->get(),
            'docentesCurso'  => $curso->docentes->pluck('persona')->filter()->unique('id')
                ->mapWithKeys(fn($p) => [$p->id => trim($p->nombre . ' ' . $p->primer_apellido)]),
            'esAdmin'        => $rol === TipoRol::Administrador->value,
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    // Crea el curso, su calendario, la vinculación con el presupuesto, la comunicación FUNDAE y el contacto.
    // Devuelve cuántos días se han creado en el calendario.
    public function crear(array $datos, array $cal, int $personaId): int
    {
        // Teleformación sin aula: valor por defecto para la BD
        if (($datos['modalidad'] ?? '') === 'TELEFORMACION' && empty($datos['aula'])) {
            $datos['aula'] = 'Online';
        }

        $datos = $this->conHorarioDeLosDias($datos, $cal);

        return DB::transaction(function () use ($datos, $cal, $personaId) {
            $datos = $this->conAccionDelPresupuesto($datos);
            $datos = $this->conDatosDeAccion($datos);
            $curso = Curso::create(
                collect($datos)->except(['coordinador', 'actividad'])->all()
                    + ['created_at' => now()]
            );

            $anadidos = $this->generarCalendario($curso, $cal);

            // Límites de FUNDAE: si no se cumplen, no se guarda nada (DomainException)
            $this->limites->comprobarDuracion($curso);
            $this->limites->comprobarCalendario($curso);

            // El aula no puede estar ocupada por otro curso del centro (mismo día y horas solapadas)
            $this->disponibilidadAula->comprobarLibre($curso);

            // La empresa del presupuesto entra en el curso con el precio pactado
            $this->comercial->vincularPresupuesto($curso);
            CursoPendienteDeCrear::marcarHecho($curso->presupuesto_id);

            // Comunicación de inicio a FUNDAE (pendiente, con su fecha límite)
            $this->fundae->alCrear($curso);

            // 'coordinador' es obligatorio en la tabla (varchar 45): se guarda su nombre completo
            CursoContacto::create([
                'curso_id'    => $curso->id,
                'persona_id'  => $personaId,
                'coordinador' => mb_substr($this->nombreCompleto(Persona::find($personaId)), 0, 45),
                'actividad'   => 1,
            ]);
            CursoPersonaRegistro::create([
                'tipo_registro' => TipoRegistro::Alta, // ajusta al valor que uses en tu tabla
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'curso_id'      => $curso->id,
                'persona_id'    => $personaId,
            ]);

            return $anadidos;
        });
    }

    // Actualiza el curso y ajusta su calendario. Devuelve el resumen de cambios del calendario.
    public function actualizar(Curso $curso, array $datos, array $cal, int $personaId): array
    {
        return DB::transaction(function () use ($curso, $datos, $cal, $personaId) {
            $antes = $curso->only(CalendarioCursoService::CAMPOS);
            $antesFundae = $curso->only(ComunicacionFundaeService::CAMPOS);

            $aulaAntes = trim((string) $curso->aula);
            $centroAntes = (int) $curso->centro_id;

            $datos = $this->conHorarioDeLosDias($datos, $cal, $curso);
            $curso->update($this->conDatosDeAccion($datos, $curso) + ['updated_at' => now()]);

            $curso->registros()->create([
                'tipo_registro' => TipoRegistro::Modificacion, // ajusta al valor de tu tabla
                'fecha'         => now()->toDateString(),
                'tiempo'        => now()->format('H:i:s'),
                'persona_id'    => $personaId,
                'created_at'    => now(), // solo si esa columna existe
            ]);

            $this->fundae->alCambiarCurso($curso, $antesFundae);

            if ($curso->wasChanged('presupuesto_id')) {
                $this->comercial->vincularPresupuesto($curso);
                CursoPendienteDeCrear::marcarHecho($curso->presupuesto_id);
            }

            // Primero se ajustan los días que ya había y luego se añaden los nuevos
            $cambios = $this->calendario->ajustar($curso, $antes);
            $cambios['anadidos'] = $this->generarCalendario($curso, $cal);

            // Límites de FUNDAE con las horas y el calendario nuevos
            $this->limites->comprobarDuracion($curso);
            $this->limites->comprobarCalendario($curso);

            // Solo se comprueba el aula si cambia el aula o el centro, o si se añaden o cambian días.
            // Así un curso que ya chocaba antes se puede seguir editando por otros motivos.
            $cambiaAula = trim((string) $curso->aula) !== $aulaAntes || (int) $curso->centro_id !== $centroAntes;

            if ($cambiaAula || ($cambios['anadidos'] ?? 0) > 0 || ($cambios['actualizados'] ?? 0) > 0) {
                $this->disponibilidadAula->comprobarLibre($curso);
            }

            return $cambios;
        });
    }

    /**
     * El grupo hereda de su acción formativa el código, los objetivos, los contenidos, la modalidad,
     * el nivel y las horas (en FUNDAE son de la acción). Si la acción aún no los tiene (acciones
     * anteriores a este cambio), los toma de este grupo. Lanza DomainException si faltan.
     *
     * Al editar ($curso) un grupo que sigue en la misma acción pero no coincide con ella en modalidad,
     * nivel u horas (grupos de antes de este cambio), no se le cambian en silencio: DomainException.
     * Para arreglarlo, se crea una acción con los datos del grupo y se elige en el formulario.
     */
    /**
     * El curso se crea con lo que el cliente ha pedido en el presupuesto (modalidad, nivel y horas).
     * En FUNDAE esos datos son de la acción formativa: si no coinciden con los de la formación elegida,
     * el grupo va a una acción formativa con esos datos (la reutiliza o la crea copiando la original).
     * La formación original no se modifica.
     */
    private function conAccionDelPresupuesto(array $datos): array
    {
        $presupuesto = ! empty($datos['presupuesto_id']) ? Presupuesto::find($datos['presupuesto_id']) : null;
        $formacion   = ! empty($datos['formacion_id']) ? Formacion::find($datos['formacion_id']) : null;

        if (! $presupuesto || ! $formacion) {
            return $datos;
        }

        $accion = $this->accionParaPresupuesto($formacion, $presupuesto);

        if ($accion->id !== $formacion->id) {
            // El código de grupo no se repite dentro de la acción en la que acaba el curso
            if (! empty($datos['codigo_grupo']) && Curso::where('formacion_id', $accion->id)->where('codigo_grupo', $datos['codigo_grupo'])->exists()) {
                throw new \DomainException('Ya existe el grupo ' . $datos['codigo_grupo'] . ' en la acción formativa ' . $accion->codigo_accion
                    . ' («' . $accion->nombre . '», ' . mb_strtolower($accion->describir()) . '). Usa otro código de grupo.');
            }
            $datos['formacion_id'] = $accion->id;
            unset($datos['codigo_accion']); // lo pone la acción
        }

        return $datos;
    }

    // Modalidad, nivel y horas del presupuesto, con los nombres de columna de formación (null si el presupuesto no los tiene)
    public function datosDeAccionDelPresupuesto(Presupuesto $presupuesto): ?array
    {
        $modalidad = $presupuesto->modalidad?->value;
        $total     = (float) $presupuesto->horas_totales;

        if (! $modalidad || $total <= 0) {
            return null;
        }

        $tele = match ($modalidad) {
            Modalidad::Presencial->value    => 0.0,
            Modalidad::Teleformacion->value => $total,
            default                         => min((float) $presupuesto->horas_teleformacion, $total),
        };

        return [
            'modalidad'           => $modalidad,
            'nivel'               => $presupuesto->nivel?->value ?? NivelFormacion::Basico->value,
            'horas_presenciales'  => $modalidad === Modalidad::Teleformacion->value ? null : $total - $tele,
            'horas_teleformacion' => $modalidad === Modalidad::Presencial->value ? null : $tele,
            'horas_totales'       => $total,
        ];
    }

    // La acción formativa que corresponde al presupuesto: la elegida si coincide; si no, una con sus datos
    public function accionParaPresupuesto(Formacion $formacion, Presupuesto $presupuesto): Formacion
    {
        $pedido = $this->datosDeAccionDelPresupuesto($presupuesto);

        // Presupuesto sin datos, o formación aún sin datos de acción (se completa como siempre en conDatosDeAccion)
        if (! $pedido || ! $formacion->tieneDatosDeAccion()) {
            return $formacion;
        }

        $mismaFirma = fn (Formacion $f) => $f->modalidad?->value === $pedido['modalidad']
            && $f->nivel?->value === $pedido['nivel']
            && round((float) $f->horas_presenciales, 2) === round((float) $pedido['horas_presenciales'], 2)
            && round((float) $f->horas_teleformacion, 2) === round((float) $pedido['horas_teleformacion'], 2);

        if ($mismaFirma($formacion)) {
            return $formacion;
        }

        // ¿Ya hay una acción con el mismo nombre y esos datos? (otro presupuesto igual): se reutiliza
        $existente = Formacion::where('nombre', $formacion->nombre)->where('id', '!=', $formacion->id)
            ->where('modalidad', $pedido['modalidad'])->get()->first($mismaFirma);

        if ($existente) {
            return $existente;
        }

        // Nueva acción: copia de la original (nombre, objetivos, contenidos, área, grupo) con los datos del presupuesto
        $nueva = $formacion->replicate();
        $nueva->fill($pedido + [
            'codigo_accion' => $this->siguienteCodigoAccion(),
            'activo'        => true,
        ])->save();

        return $nueva;
    }

    // Siguiente código de acción libre (los códigos son números: 1001, 1002…)
    private function siguienteCodigoAccion(): string
    {
        $maximo = Formacion::lockForUpdate()->pluck('codigo_accion')
            ->filter(fn ($c) => is_numeric($c))->map(fn ($c) => (int) $c)->max();

        return (string) (($maximo ?? 1000) + 1);
    }

    private function conDatosDeAccion(array $datos, ?Curso $curso = null): array
    {
        $formacion = Formacion::findOrFail($datos['formacion_id']);

        if ($curso && (int) $curso->formacion_id === (int) $formacion->id && ! $formacion->coincideCon($curso)) {
            throw new \DomainException('Este grupo es ' . mb_strtolower($formacion->describir($curso)) . ' y su acción formativa «' . $formacion->nombre
                . '» es ' . mb_strtolower($formacion->describir()) . '. En FUNDAE serían acciones distintas: crea una acción formativa con los datos de este grupo y elígela aquí.');
        }

        if (! $formacion->tieneDatosDeAccion()) {
            if (empty($datos['modalidad']) || empty($datos['objetivos']) || empty($datos['contenido'])) {
                throw new \DomainException('La acción formativa «' . $formacion->nombre . '» no tiene modalidad, objetivos ni contenidos: complétala en Formaciones o rellénalos aquí.');
            }
            $codigo = trim((string) ($datos['codigo_accion'] ?? ''));
            if (
                ! $formacion->codigo_accion && $codigo !== ''
                && Formacion::where('codigo_accion', $codigo)->where('id', '!=', $formacion->id)->exists()
            ) {
                throw new \DomainException("El código de acción $codigo ya es de otra formación.");
            }

            $formacion->update([
                'codigo_accion'       => $formacion->codigo_accion ?: ($codigo !== '' ? $codigo : null),
                'objetivos'           => $datos['objetivos'],
                'contenidos'          => $datos['contenido'],
                'modalidad'           => $datos['modalidad'],
                'nivel'               => (int) ($datos['nivel_formacion'] ?? 0) === 1 ? 'SUPERIOR' : 'BASICO',
                'horas_presenciales'  => $datos['modalidad'] === 'TELEFORMACION' ? null : ($datos['horas_presenciales'] ?? null),
                'horas_teleformacion' => $datos['modalidad'] === 'PRESENCIAL' ? null : ($datos['horas_teleformacion'] ?? null),
                'horas_totales'       => (float) ($datos['horas_presenciales'] ?? 0) + (float) ($datos['horas_teleformacion'] ?? 0),
            ]);
        }

        $heredados = $formacion->datosParaGrupo();
        if (empty($heredados['codigo_accion']) && empty($datos['codigo_accion'])) {
            throw new \DomainException('La acción formativa «' . $formacion->nombre . '» no tiene código de acción: ponlo en Formaciones.');
        }

        return array_merge($datos, $heredados);
    }

    // Borra el curso y su calendario. Lanza DomainException si tiene relaciones activas
    // (y QueryException si la BD lo impide).
    public function eliminar(Curso $curso): void
    {
        $curso->loadCount(array_keys(Curso::RELACIONES_BLOQUEANTES));
        $relaciones = $curso->relacionesActivas();

        if ($relaciones) {
            throw new \DomainException(
                'No se puede eliminar: el curso tiene relaciones activas (' . implode(', ', $relaciones) . ').'
            );
        }

        DB::transaction(function () use ($curso) {
            $curso->calendario()->delete();
            $curso->delete();
        });
    }

    /** Impide añadir participantes a cursos finalizados o cancelados. */
    private function comprobarCursoAdmiteParticipantes(Curso $curso): void
    {
        if (in_array($curso->estado(), [EstadoCurso::Finalizado, EstadoCurso::Cancelado], true)) {
            throw new \DomainException('No se pueden añadir alumnos ni docentes a un curso terminado o cancelado.');
        }
    }

    /** Comprueba que el rol concreto de la persona está de alta. */
    private function comprobarRolActivo(Persona $persona, TipoRol $rol): void
    {
        app(EstadoRolService::class)->comprobarDeAlta($persona, $rol);
    }

    /* ------------------------------------------------------------------ */
    /*  Alumnos y docentes                                                 */
    /* ------------------------------------------------------------------ */

    public function docentesDeCurso(Curso $curso): Collection
    {
        return Persona::whereIn('id', CursoDocente::where('curso_id', $curso->id)->select('persona_id'))
            ->orderBy('primer_apellido')->get();
    }

    public function alumnosDeCurso(Curso $curso): Collection
    {
        return Persona::whereIn('id', CursoAlumno::where('curso_id', $curso->id)->select('persona_id'))
            ->orderBy('primer_apellido')->get();
    }

    // Datos de la vista para añadir alumnos
    public function datosAgregarAlumnos(Curso $curso, int $personaId): array
    {
        $this->comprobarCursoAdmiteParticipantes($curso);

        return [
            'curso'                 => $curso,
            'plazas'                => $this->limites->plazas($curso),
            'matriculados'          => CursoAlumno::where('curso_id', $curso->id)->count(),
            'personasDisponibles'   => Persona::whereNotIn('id', $curso->alumnos()->select('persona_id'))
                ->whereNotIn('id', app(EstadoRolService::class)->idsDeBaja(TipoRol::Alumno))
                ->get(),
            'empresas'              => $this->empresasVisibles($personaId),
            'lopd'                  => $this->opcionesEnum(LOPD::cases()),
            'categoriasProfesional' => $this->opcionesEnum(CategoriaProfesional::cases()),
            'nivelesEstudio'        => $this->opcionesEnum(NivelEstudio::cases()),
            'areasFuncionales'      => AreaFuncional::opciones(),
            'horasCurso'            => $this->limites->horasTotales($curso),
        ];
    }

    // Datos de la vista para añadir docentes (un alumno sí puede ser docente)
    public function datosAgregarDocentes(Curso $curso, int $personaId): array
    {
        $this->comprobarCursoAdmiteParticipantes($curso);

        $personas = Persona::whereNotIn('id', $curso->docentes()->select('persona_id'))
            ->whereNotIn('id', app(EstadoRolService::class)->idsDeBaja(TipoRol::Docente))
            ->get();

        return [
            'curso'               => $curso,
            'personasDisponibles' => $personas,
            // Sesiones del curso y de los otros cursos de cada persona en esas fechas (para avisar de choques)
            'disponibilidad'      => $this->disponibilidadDocente->datosVista($curso, $personas->pluck('id')),
            'empresas'            => $this->empresasVisibles($personaId),
            'lopd'                => $this->opcionesEnum(LOPD::cases()),
            'categorias'          => $this->opcionesEnum(Categoria::cases()),
            'contratos'           => $this->opcionesEnum(TipoContrato::cases()),
        ];
    }

    // Añade el rol DOCENTE sin quitar los que ya tenga. Devuelve todos sus roles.
    public function agregarRolDocente(Persona $persona): Collection
    {
        $persona->roles()->syncWithoutDetaching([Rol::idDePersona(TipoRol::Docente)]);

        return $persona->roles()->get();
    }

    public function crearCursoDocente(Persona $persona, array $datos): CursoDocente
    {
        $curso = Curso::findOrFail((int) $datos['curso_id']);
        $this->comprobarCursoAdmiteParticipantes($curso);
        $this->comprobarRolActivo($persona, TipoRol::Docente);
        $this->agregarRolDocente($persona);

        // Si vienen vacíos, que la BD ponga sus valores por defecto
        $datos = array_filter($datos, fn($v) => $v !== null);
        $datos['persona_id'] = $persona->id;

        $asignacion = CursoDocente::create($datos);

        // Al contrato en vigor que tenga con esa empresa o, si no tiene, a uno nuevo
        $this->contratosDocente->asegurarContrato($asignacion);

        return $asignacion;
    }

    // Matricula alumnos (ya validados). Ignora a los que ya estaban. Devuelve cuántos se han añadido.
    public function matricularAlumnos(Curso $curso, array $alumnos, int $personaId): int
    {
        $this->comprobarCursoAdmiteParticipantes($curso);
        foreach ($alumnos as $datosAlumno) {
            $persona = Persona::findOrFail((int) $datosAlumno['persona_id']);
            $this->comprobarRolActivo($persona, TipoRol::Alumno);
        }

        $yaMatriculadas = CursoAlumno::where('curso_id', $curso->id)->pluck('persona_id')->all();
        $guardados = 0;

        // Plazas de FUNDAE: 30 por grupo en presencial y mixta, 80 por tutor en teleformación
        $nuevos = collect($alumnos)->pluck('persona_id')->map(fn($id) => (int) $id)->unique()
            ->reject(fn($id) => in_array($id, $yaMatriculadas, true))->count();
        $this->limites->comprobarPlazas($curso, $nuevos);
        $horasCurso = $this->limites->horasTotales($curso);

        DB::transaction(function () use ($alumnos, $curso, $yaMatriculadas, $horasCurso, $personaId, &$guardados) {
            foreach ($alumnos as $datos) {
                if (in_array((int) $datos['persona_id'], $yaMatriculadas, true)) {
                    continue;
                }
                [$jornada, $horasJornada] = $this->horasEnJornada($datos, $horasCurso);

                Persona::find($datos['persona_id'])?->roles()->syncWithoutDetaching([Rol::idDePersona(TipoRol::Alumno)]);

                $cursoAlumno = CursoAlumno::create([
                    'curso_id'                              => $curso->id,
                    'persona_id'                            => $datos['persona_id'],
                    'empresa_id'                            => $datos['empresa_id'],
                    'empresa_ccc_id'                        => $this->cccPorDefecto((int) $datos['empresa_id']),
                    'jornada_laboral'                       => $jornada,
                    'horas_en_jornada'                      => $horasJornada,
                    'excedencia'                            => ($datos['excedencia'] ?? 'NO') === 'SI' ? 'SI' : 'NO',
                    'area_funcional'                        => ($datos['area_funcional'] ?? '') !== '' ? $datos['area_funcional'] : null,
                    'categoria_profesional'                 => $datos['categoria_profesional'],
                    'erte'                                  => $datos['erte'],
                    'fijo_discontinuo'                      => $datos['fijo_discontinuo'],
                    'nivel_estudio'                         => $datos['nivel_estudio'],
                    'diploma'                               => $datos['diploma'],
                    'certificado_discapacidad'              => $datos['certificado_discapacidad'],
                    'certificado_afectado_terrorismo'       => $datos['certificado_afectado_terrorismo'],
                    'certificado_afectado_violencia_genero' => $datos['certificado_afectado_violencia_genero'],
                    'grupo_cotizacion'                      => ($datos['grupo_cotizacion'] ?? '') !== '' ? (int) $datos['grupo_cotizacion'] : null,
                    // Explícito: si la columna es ENUM('SI','NO') sin valor por defecto, MySQL pone 'SI' y entraría de baja
                    'baja_alumno'                           => 'NO',
                ]);

                CursoAlumnoPersonaRegitro::create([
                    'tipo_registro'   => TipoRegistro::Alta,
                    'fecha'           => now()->toDateString(),
                    'tiempo'          => now()->format('H:i:s'),
                    'curso_alumno_id' => $cursoAlumno->id,
                    'persona_id'      => $personaId, // quién lo matricula
                ]);
                $guardados++;
            }
        });

        return $guardados;
    }

    /**
     * Jornada laboral y horas del curso dentro de ella.
     * Si se indican las horas, mandan (0 = fuera de jornada). Si no: todo el curso si la jornada es SI, 0 si es NO.
     * Lanza DomainException si las horas pasan de las del curso.
     */
    private function horasEnJornada(array $datos, float $horasCurso): array
    {
        $horas = $datos['horas_en_jornada'] ?? '';
        if ($horas === '' || $horas === null) {
            $horas = ($datos['jornada_laboral'] ?? 'NO') === 'SI' ? $horasCurso : 0.0;
        }
        $horas = round((float) $horas, 2);

        if ($horas > $horasCurso + 0.001) {
            throw new \DomainException('Las horas en jornada (' . $horas . ' h) no pueden pasar de las del curso (' . $horasCurso . ' h).');
        }

        return [$horas > 0 ? 'SI' : 'NO', $horas];
    }

    // Si la empresa tiene una sola cuenta de cotización activa, es la del trabajador; si tiene varias, se elige en la pestaña FUNDAE
    private function cccPorDefecto(int $empresaId): ?int
    {
        $cuentas = EmpresaCcc::where('empresa_id', $empresaId)->where('activo', true)->pluck('id');

        return $cuentas->count() === 1 ? (int) $cuentas->first() : null;
    }

    // Asigna docentes (ya validados). Ignora a los que ya estaban. Devuelve cuántos se han añadido.
    public function asignarDocentes(Curso $curso, array $docentes, int $personaId): int
    {
        $this->comprobarCursoAdmiteParticipantes($curso);
        foreach ($docentes as $datosDocente) {
            $persona = Persona::findOrFail((int) $datosDocente['persona_id']);
            $this->comprobarRolActivo($persona, TipoRol::Docente);
        }

        $yaAsignados = CursoDocente::where('curso_id', $curso->id)->pluck('persona_id')->all();
        $guardados = 0;

        DB::transaction(function () use ($docentes, $curso, $yaAsignados, $personaId, &$guardados) {
            foreach ($docentes as $datos) {
                if (in_array((int) $datos['persona_id'], $yaAsignados, true)) {
                    continue;
                }

                $persona = Persona::find($datos['persona_id']);
                $nombre  = trim(($persona?->nombre ?? '') . ' ' . ($persona?->primer_apellido ?? ''));

                // Horario del docente en este curso: fecha a fecha (sesiones) o, si no llega, semanal (días + horas).
                // No puede pisarse con otro curso que ya imparta.
                $sesiones = null;
                if (! empty($datos['sesiones'])) {
                    try {
                        $sesiones = $this->disponibilidadDocente->sesionesElegidas($curso, $datos['sesiones'], $datos['fecha_inicio'] ?? null, $datos['fecha_fin'] ?? null);
                    } catch (\DomainException $e) {
                        throw new \DomainException("{$nombre}: " . $e->getMessage());
                    }
                    $choques = $this->disponibilidadDocente->choquesDeSesiones($curso, (int) $datos['persona_id'], $sesiones);
                } else {
                    $dias = $this->disponibilidadDocente->diasDesdeTexto($datos['horario_dias'] ?? '');
                    $ini  = $datos['horario_inicio'];
                    $fin  = $datos['horario_fin'];
                    $choques = $this->disponibilidadDocente->choquesDe($curso, (int) $datos['persona_id'], $dias, $ini, $fin);
                }

                if ($choques !== []) {
                    // DomainException: el controlador enseña este mensaje y la transacción se deshace
                    throw new \DomainException("{$nombre} ya tiene clase a esa hora: "
                        . $this->disponibilidadDocente->textoChoques($choques) . '.');
                }

                // Quien da clase pasa a tener el rol DOCENTE (si no lo tenía ya)
                Persona::find($datos['persona_id'])?->roles()->syncWithoutDetaching([Rol::idDePersona(TipoRol::Docente)]);

                $cursoDocente = CursoDocente::create([
                    'curso_id'           => $curso->id,
                    'persona_id'         => $datos['persona_id'],
                    'empresa_id'         => $datos['empresa_id'],
                    'catagoria'          => $datos['catagoria'],
                    'tipo_contrato'      => $datos['tipo_contrato'],
                    'convenio'           => $datos['convenio'],
                    'categoria'          => ($datos['categoria'] ?? null) ?: 'DOCENTE',
                    'IBAN'               => $datos['IBAN'],
                    'numero_horas'       => $datos['numero_horas'],
                    'horas_presenciales' => ($datos['horas_presenciales'] ?? '') !== '' ? $datos['horas_presenciales'] : null,
                    'horas_virtuales'    => ($datos['horas_virtuales'] ?? '') !== '' ? $datos['horas_virtuales'] : null,
                    'fecha_inicio'       => $datos['fecha_inicio'],
                    'fecha_fin'          => $datos['fecha_fin'],
                ]);

                if ($sesiones !== null) {
                    // Las sesiones exactas y, en docente_calendario, el resumen por día de la semana
                    DB::table('docente_sesion')->insert(array_map(fn ($s) => [
                        'curso_docente_id' => $cursoDocente->id,
                        'fecha'            => $s['fecha'],
                        'hora_inicio'      => $s['ini'] . ':00',
                        'hora_fin'         => $s['fin'] . ':00',
                    ], $sesiones));
                    DB::table('docente_calendario')->insert(
                        $this->disponibilidadDocente->filasCalendarioDeSesiones($cursoDocente->id, $sesiones)
                    );
                } else {
                    DB::table('docente_calendario')->insert(
                        $this->disponibilidadDocente->filasCalendario($cursoDocente->id, $dias, $ini, $fin)
                    );
                }

                // Al contrato en vigor que tenga con esa empresa o, si no tiene, a uno nuevo
                $this->contratosDocente->asignarContrato($cursoDocente);
                CursoDocentePersonaRegistro::create([
                    'tipo_registro'    => TipoRegistro::Alta,
                    'fecha'            => now()->toDateString(),
                    'tiempo'           => now()->format('H:i:s'),
                    'curso_docente_id' => $cursoDocente->id,
                    'persona_id'       => $personaId, // quién lo asigna
                ]);
                $guardados++;
            }
        });

        return $guardados;
    }

    // Lanza ModelNotFoundException si la matrícula no es de ese curso
    public function desmatricularAlumno(int $cursoId, int $cursoAlumnoId): void
    {
        DB::transaction(function () use ($cursoId, $cursoAlumnoId) {
            $cursoAlumno = CursoAlumno::where('curso_id', $cursoId)
                ->where('id', $cursoAlumnoId)
                ->firstOrFail();

            $cursoAlumno->update(['baja_alumno' => 'SI']);

            CursoAlumnoPersonaRegitro::create([
                'tipo_registro'   => TipoRegistro::Baja,        // ajusta al case de tu enum
                'fecha'           => now()->toDateString(),
                'tiempo'          => now()->format('H:i:s'),    // suponiendo que es la hora
                'curso_alumno_id' => $cursoAlumno->id,
                'persona_id'      => Auth::id()
            ]);
        });
    }
    public function matricularDeNuevoAlumno(int $cursoId, int $cursoAlumnoId): void
    {
        DB::transaction(function () use ($cursoId, $cursoAlumnoId) {
            $cursoAlumno = CursoAlumno::where('curso_id', $cursoId)
                ->where('id', $cursoAlumnoId)
                ->firstOrFail();

            $cursoAlumno->update(['baja_alumno' => 'NO']);

            CursoAlumnoPersonaRegitro::create([
                'tipo_registro'   => TipoRegistro::Alta, // ajusta al case de tu enum
                'fecha'           => now()->toDateString(),
                'tiempo'          => now()->format('H:i:s'),
                'curso_alumno_id' => $cursoAlumno->id,
                'persona_id'      => Auth::id()
            ]);
        });
    }
    public function cambiarBajaDocente(int $cursoId, int $cursoDocenteId, string $baja): void
    {
        DB::transaction(function () use ($cursoId, $cursoDocenteId, $baja) {
            $cursoDocente = CursoDocente::where('curso_id', $cursoId)
                ->where('id', $cursoDocenteId)
                ->firstOrFail();

            $cursoDocente->update(['baja_docente' => $baja]);

            CursoDocentePersonaRegistro::create([
                'tipo_registro'    => $baja === 'SI' ? TipoRegistro::Baja : TipoRegistro::Alta,
                'fecha'            => now()->toDateString(),
                'tiempo'           => now()->format('H:i:s'),
                'curso_docente_id' => $cursoDocente->id,
                'persona_id'       => Auth::id(),
            ]);
        });
    }
    // [empresa, coste, rlt, alumnos, avisos, calculo] de cada empresa del curso.
    // calculo: límites de FUNDAE y bonificable (BonificacionService); null si la empresa no tiene precio
    public function empresasDelCurso(Curso $curso): Collection
    {
        $calculos = $this->bonificacion->calcularCurso($curso, (bool) $curso->cerrado_at);
        $ids = GrupoEmpresa::where('curso_id', $curso->id)->pluck('empresa_id')
            ->merge(Coste::where('curso_id', $curso->id)->pluck('empresa_id'))->unique();
        $costes = Coste::where('curso_id', $curso->id)->get()->keyBy('empresa_id');
        $rlts = EmpresaRLT::where('curso_id', $curso->id)->get()->keyBy('empresa_id');
        $alumnos = CursoAlumno::where('curso_id', $curso->id)->selectRaw('empresa_id, COUNT(*) n')->groupBy('empresa_id')->pluck('n', 'empresa_id');

        return Empresa::whereIn('id', $ids)->orderBy('nombre')->get()->map(function ($e) use ($costes, $rlts, $alumnos, $calculos) {
            $coste = $costes->get($e->id);
            $rlt = $rlts->get($e->id);
            $avisos = [];

            if (! $e->tieneEncomienda()) {
                $avisos[] = 'sin contrato de encomienda';
            }
            if (! $rlt) {
                $avisos[] = 'RLT sin indicar';
            } elseif ($rlt->valor_informe?->value === 'D' && $rlt->resuelto_15?->value !== 'SI') {
                $avisos[] = 'informe de la RLT desfavorable sin resolver';
            }
            if (! $coste || $coste->total == 0) {
                $avisos[] = 'sin precio';
            }
            $calculo = $coste && $coste->coste_formacion > 0 ? ($calculos[$e->id] ?? null) : null;
            if ($calculo && $calculo['errores']) {
                $avisos[] = 'costes por encima de los límites de FUNDAE';
            }

            return ['empresa' => $e, 'coste' => $coste, 'rlt' => $rlt, 'alumnos' => (int) ($alumnos[$e->id] ?? 0), 'avisos' => $avisos, 'calculo' => $calculo];
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Calendario                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Turno MIXTO: cada día tiene su horario, así que el horario del curso (hora_inicio / hora_final,
     * obligatorio en la tabla y usado en el XML de FUNDAE) se saca de los días si no se ha puesto.
     */
    private function conHorarioDeLosDias(array $datos, array $cal, ?Curso $curso = null): array
    {
        if (($datos['turno'] ?? null) !== Turno::Mixto->value || (! empty($datos['hora_inicio']) && ! empty($datos['hora_final']))) {
            return $datos;
        }

        [$inicio, $fin] = $this->calendario->horarioDeLosDias($cal['dias'] ?? []);
        $datos['hora_inicio'] = ! empty($datos['hora_inicio']) ? $datos['hora_inicio'] : ($inicio ?? $curso?->hora_inicio);
        $datos['hora_final']  = ! empty($datos['hora_final']) ? $datos['hora_final'] : ($fin ?? $curso?->hora_final);

        if (! $datos['hora_inicio'] || ! $datos['hora_final']) {
            throw new \DomainException('En turno mixto añade al menos un día con su horario en el calendario.');
        }

        return $datos;
    }

    // Crea los días del calendario con los datos validados del apartado "Calendario"
    public function generarCalendario(Curso $curso, array $cal): int
    {
        if (empty($cal['calendario_modo'])) {
            return 0; // al editar sin marcar "Añadir días al calendario"
        }

        // Días revisados uno a uno en el formulario (cada uno con su horario y, en mixtos, su modalidad)
        if (! empty($cal['dias'])) {
            return $this->calendario->guardarDias($curso, $cal['dias']);
        }

        $patron = ['modo' => $cal['calendario_modo'], 'dias' => $cal['dias_semana'] ?? []];

        return $this->calendario->generar($curso, $patron, $cal['hora_inicio2'] ?? null, $cal['hora_final2'] ?? null);
    }

    // Añade un día y avisa a FUNDAE
    public function crearDia(Curso $curso, array $datos): CursoCalendario
    {
        return DB::transaction(function () use ($curso, $datos) {
            $dia = $curso->calendario()->create($datos);
            $this->limites->comprobarCalendario($curso);
            $this->fundae->alCambiarSesion($curso, 'Nueva sesión el ' . $dia->fecha->format('d/m/Y') . ' (' . $dia->horario() . ')', $dia->fecha);

            return $dia;
        });
    }

    // Modifica un día; solo avisa a FUNDAE si cambia la fecha o el horario
    public function actualizarDia(Curso $curso, CursoCalendario $dia, array $datos): CursoCalendario
    {
        return DB::transaction(function () use ($curso, $dia, $datos) {
            $modalidadDia = fn (CursoCalendario $d) => $d->modalidad ? ' (' . mb_strtolower($d->modalidad === Modalidad::Teleformacion ? 'teleformación' : 'presencial') . ')' : '';
            $antesTexto = $dia->fecha->format('d/m/Y') . ' ' . $dia->horario() . $modalidadDia($dia);
            $antesFecha = $dia->fecha->copy();

            $dia->update($datos);
            $dia->refresh();
            $this->limites->comprobarCalendario($curso);

            $despuesTexto = $dia->fecha->format('d/m/Y') . ' ' . $dia->horario() . $modalidadDia($dia);
            if ($antesTexto !== $despuesTexto) {
                $this->fundae->alCambiarSesion($curso, 'Sesión ' . $antesTexto . ' → ' . $despuesTexto, min($antesFecha, $dia->fecha));
            }

            return $dia;
        });
    }

    // Borra la sesión. Devuelve la fecha cancelada (d/m/Y).
    public function cancelarDia(Curso $curso, CursoCalendario $dia): string
    {
        return DB::transaction(function () use ($curso, $dia) {
            $fecha = $dia->fecha->copy();
            $dia->delete();
            $this->fundae->alCambiarSesion($curso, 'Sesión del ' . $fecha->format('d/m/Y') . ' cancelada', $fecha);

            return $fecha->format('d/m/Y');
        });
    }

    // Crea días con el horario general del curso. Lanza DomainException si faltan datos.
    public function generarDias(Curso $curso, ?string $modo): int
    {
        if (! $curso->fecha_inicio || ! $curso->fecha_fin || ! $curso->hora_inicio || ! $curso->hora_final) {
            throw new \DomainException('El curso necesita fecha de inicio, fecha de fin y horario para generar los días.');
        }

        $patron = match ($modo) {
            'todos'   => ['modo' => 'semana', 'dias' => [1, 2, 3, 4, 5, 6, 7]],
            'alterno' => ['modo' => 'alterno'],
            default   => ['modo' => 'semana', 'dias' => [1, 2, 3, 4, 5]],
        };

        return DB::transaction(function () use ($curso, $patron) {
            $total = $this->calendario->generar($curso, $patron);
            $this->limites->comprobarCalendario($curso);

            if ($total > 0) {
                $this->fundae->alCambiarSesion($curso, "Se añaden $total sesiones con el horario del curso", today());
            }

            return $total;
        });
    }

    public function fechaLimite(mixed $fecha): string
    {
        return Carbon::parse($fecha)->toDateString();
    }

    // " Calendario: 3 días añadidos, 2 actualizados." (vacío si no ha cambiado nada)
    public function resumenCalendario(array $c): string
    {
        $partes = array_filter([
            ($c['anadidos'] ?? 0) ? $c['anadidos'] . ($c['anadidos'] === 1 ? ' día añadido' : ' días añadidos') : null,
            ($c['actualizados'] ?? 0) ? $c['actualizados'] . ($c['actualizados'] === 1 ? ' día con el horario actualizado' : ' días con el horario actualizado') : null,
            ($c['quitados'] ?? 0) ? $c['quitados'] . ($c['quitados'] === 1 ? ' día quitado por estar fuera de las fechas' : ' días quitados por estar fuera de las fechas') : null,
        ]);

        return $partes ? ' Calendario: ' . implode(', ', $partes) . '.' : '';
    }

    /* ------------------------------------------------------------------ */
    /*  Aulas                                                              */
    /* ------------------------------------------------------------------ */

    public function listarAulas(): LengthAwarePaginator
    {
        return Aula::with('curso.formacion')->orderBy('nombre_aula')->paginate(Paginacion::POR_PAGINA)->withQueryString();
    }

    // Aulas para el formulario de curso
    public function aulasParaFormulario(): Collection
    {
        return Aula::select('id', 'centro_id', 'nombre_aula')->orderBy('nombre_aula')->get();
    }

    // Todas las aulas con todos sus campos (formulario de edición del curso)
    public function todasLasAulas(): Collection
    {
        return Aula::all();
    }

    public function datosFormularioAula(): array
    {
        return [
            'estados' => $this->opcionesEnum(EstadoAula::cases()),
            'usos'    => $this->opcionesEnum(UsoAula::cases()),
        ];
    }

    public function crearAula(Centro $centro, array $datos): Aula
    {
        $datos['centro_id'] = $centro->id;

        return Aula::create($datos);
    }

    public function actualizarAula(Aula $aula, array $datos): void
    {
        $aula->update($datos);
    }

    // Lanza QueryException si tiene registros asociados
    public function eliminarAula(Aula $aula): void
    {
        $aula->delete();
    }

    /* ------------------------------------------------------------------ */
    /*  Logística                                                          */
    /* ------------------------------------------------------------------ */

    public function datosFormularioLogistica(Curso $curso): array
    {
        $curso->load('formacion', 'centro');

        $carrito = $this->pedidos->carrito($curso);
        $almacen = ($carrito?->almacen_id ? Almacen::find($carrito->almacen_id) : null) ?? $this->pedidos->almacenPorDefecto($curso);
        [$desde, $hasta] = $this->pedidos->fechasPorDefecto($curso);
        $desde = $carrito?->fecha_necesaria ?? $desde;
        $hasta = $carrito?->fecha_devolucion_prevista ?? $hasta;

        $articulos = $this->pedidos->catalogo();
        $libres = $almacen ? $this->pedidos->libres($almacen->id, $articulos, $desde, $hasta) : [];

        return compact('curso', 'carrito', 'almacen', 'desde', 'hasta', 'articulos', 'libres');
    }

    // Añade una línea al carrito (pedido del curso sin enviar)
    public function anadirAlCarrito(Curso $curso, array $datos, int $personaId): void
    {
        [$desde, $hasta] = $this->pedidos->fechasPorDefecto($curso);

        DB::transaction(function () use ($curso, $datos, $personaId, $desde, $hasta) {
            $carrito = $this->pedidos->carrito($curso) ?? PeticionesLogistica::create([
                'curso_id'                  => $curso->id,
                'estado'                    => null,
                'fecha'                     => now(),
                'centro_id'                 => $curso->centro_id,
                'solicitante_id'            => $personaId,
                'almacen_id'                => $this->pedidos->almacenPorDefecto($curso)?->id,
                'direccion_envio'           => $curso->centro?->direccion,
                'fecha_necesaria'           => $desde,
                'fecha_devolucion_prevista' => $hasta,
            ]);

            // El mismo artículo dos veces suma cantidad
            $existente = ! empty($datos['articulo_id'])
                ? $carrito->peticionProductos()->where('articulo_id', $datos['articulo_id'])->first()
                : null;

            if ($existente) {
                $existente->increment('cantidad', $datos['cantidad']);
            } else {
                PeticionProducto::create([
                    'peticiones_logistica_id' => $carrito->id,
                    'articulo_id'             => $datos['articulo_id'] ?? null,
                    'producto'                => ! empty($datos['articulo_id']) ? null : $datos['producto'],
                    'cantidad'                => $datos['cantidad'],
                ]);
            }

            if (! empty($datos['observaciones'])) {
                $carrito->update(['observaciones' => mb_substr(trim(($carrito->observaciones ? $carrito->observaciones . '; ' : '') . $datos['observaciones']), 0, 200)]);
            }
        });
    }

    // Lanza ModelNotFoundException si la línea no es del carrito de ese curso
    public function quitarLineaCarrito(Curso $curso, int $lineaId): void
    {
        PeticionProducto::whereKey($lineaId)
            ->whereHas('peticionLogistica', fn($q) => $q->where('curso_id', $curso->id)->whereNull('estado'))
            ->firstOrFail()
            ->delete();
    }

    // Envía el carrito a logística. Devuelve el mensaje de confirmación con los avisos.
    public function enviarCarrito(Curso $curso, array $datos, int $personaId): string
    {
        $peticion = $this->pedidos->carrito($curso);

        if (! $peticion || $peticion->peticionProductos->isEmpty()) {
            throw new \DomainException('El carrito está vacío.');
        }

        // El almacén no lo elige quien pide: sale del almacén del centro del curso (o el primero activo).
        // Si hace falta, logística lo cambia desde Pedidos antes de servir.
        $almacenId = $peticion->almacen_id ?? $this->pedidos->almacenPorDefecto($curso)?->id;
        if (! $almacenId) {
            throw new \DomainException('No hay ningún almacén activo del que pueda salir el material.');
        }

        $peticion->update([
            'fecha'                     => now(),
            'solicitante_id'            => $personaId,
            'almacen_id'                => $almacenId,
            'centro_id'                 => $peticion->centro_id ?? $curso->centro_id,
            'direccion_envio'           => $datos['direccion_envio'] ?? $peticion->direccion_envio,
            'fecha_necesaria'           => $datos['fecha_necesaria'],
            'fecha_devolucion_prevista' => $datos['fecha_devolucion_prevista'],
            'estado'                    => EstadoLogistica::Pendiente,
        ]);
        PeticionesLogisticaPersonaRegistro::create([
            'tipo_registro'           => TipoRegistro::Pedido,
            'fecha'                   => now()->toDateString(),
            'tiempo'                  => now()->format('H:i:s'),
            'peticiones_logistica_id' => $peticion->id,
            'persona_id'              => $personaId,
        ]);
        $mensaje = 'Pedido #' . $peticion->id . ' enviado a logística.';

        // El pedido ya está enviado: si fallan los avisos, no se muestra como error
        try {
            $avisos = $this->avisosPedido($peticion);
        } catch (\Throwable $e) {
            report($e);

            return $mensaje . ' No se ha podido comprobar la disponibilidad.';
        }

        return $mensaje . ($avisos ? ' Ojo: ' . implode('; ', $avisos) . '.' : '');
    }

    // Material que no llega para esas fechas y líneas sin artículo (no bloquea)
    private function avisosPedido(PeticionesLogistica $peticion): array
    {
        $faltas = collect($this->disponibilidad->comprobar($peticion->fresh(['peticionProductos.articulo', 'curso'])))
            ->filter(fn($r) => $r['falta'] > 0);
        $sinArticulo = $peticion->peticionProductos->whereNull('articulo_id')->count();
        $avisos = [];

        if ($faltas->isNotEmpty()) {
            $avisos[] = 'para esas fechas faltan ' . $faltas->map(fn($r, $id) => $r['falta'] . ' ' . mb_strtolower((string) $peticion->peticionProductos->firstWhere('id', $id)?->articulo?->nombre))->implode(', ');
        }
        if ($sinArticulo) {
            $avisos[] = $sinArticulo === 1
                ? 'una línea no es del catálogo y logística tendrá que identificarla'
                : "$sinArticulo líneas no son del catálogo y logística tendrá que identificarlas";
        }

        return $avisos;
    }

    /* ------------------------------------------------------------------ */
    /*  Desplegables del formulario de curso                               */
    /* ------------------------------------------------------------------ */

    // $curso: al editar, su propio presupuesto (y su formación) siguen en los desplegables
    public function datosDesplegables(int $personaId, ?Curso $curso = null): array
    {
        $esAdmin = Rol::principal($personaId) === TipoRol::Administrador->value;

        // Presupuestos libres: sin curso. El administrador ve todos; el resto, los que tiene asignados
        $libres = fn() => Presupuesto::query()
            ->when(! $esAdmin, fn($q) => $q->whereIn('id', PresupuestoPersona::where('persona_id', $personaId)->select('presupuesto_id')))
            ->whereNotIn('id', Curso::whereNotNull('presupuesto_id')->when($curso, fn($q) => $q->where('id', '!=', $curso->id))->select('presupuesto_id'));

        $formaciones = Formacion::where(fn($q) => $q->where('activo', true)->whereIn('id', $libres()->select('formacion_id')))
            ->when($curso?->formacion_id, fn($q) => $q->orWhere('id', $curso->formacion_id))
            ->orderBy('nombre')
            ->pluck('nombre', 'id');

        $empresas = Empresa::where('activo', true)
            ->conRol(RolEmpresa::Formadora)
            ->orderBy('nombre')
            ->pluck('nombre', 'id');

        $centrosEmpresa = Centro::orderBy('nombre')->get(['id', 'nombre', 'empresa_id']);

        $turnos = $this->opcionesEnum(Turno::cases());

        $presupuestosFormacion = $libres()
            ->where(fn($q) => $q->whereIn('estado_presupuesto', [EstadoPresupuesto::Aceptado, EstadoPresupuesto::Aceptado])
                ->when($curso?->presupuesto_id, fn($w) => $w->orWhere('id', $curso->presupuesto_id)))
            ->with('empresa:id,nombre')
            ->orderByDesc('fecha_bonificado')
            ->get()
            ->map(fn($p) => [
                'id'           => $p->id,
                // Al editar, su presupuesto va con la acción del curso (puede ser la creada con los datos del presupuesto)
                'formacion_id' => $curso && $p->id === $curso->presupuesto_id ? $curso->formacion_id : $p->formacion_id,
                'texto'        => $p->numero
                    . ($p->empresa ? ' · ' . $p->empresa->nombre : '')
                    . ' · ' . $p->numero_alumnos . ' alumnos'
                    . ' · ' . $p->horas_totales . ' h'
                    . ' · ' . number_format((float) $p->importe_bonificado, 2, ',', '.') . ' €',
                'fecha_inicio' => $p->fecha_inicio_prevista?->toDateString(),
                'fecha_fin'    => $p->fecha_fin_prevista?->toDateString(),
                // Lo que ha pedido el cliente: el curso se crea con esto (ver conAccionDelPresupuesto)
                'accion'       => ($a = $this->datosDeAccionDelPresupuesto($p)) ? [
                    'modalidad'           => $a['modalidad'],
                    'nivel_formacion'     => $a['nivel'] === NivelFormacion::Superior->value ? 1 : 0,
                    'horas_presenciales'  => $a['horas_presenciales'],
                    'horas_teleformacion' => $a['horas_teleformacion'],
                ] : null,
            ])
            ->all();

        $modalidades = $this->modalidades();

        // Datos de cada acción para rellenar el formulario del grupo al elegirla
        $formacionesDatos = Formacion::whereIn('id', $formaciones->keys())->get()
            ->mapWithKeys(fn(Formacion $f) => [$f->id => $f->datosParaGrupo()]);

        return compact('formaciones', 'formacionesDatos', 'centrosEmpresa', 'presupuestosFormacion', 'turnos', 'modalidades', 'empresas');
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Solo las empresas que ve el rol de la persona
    private function empresasVisibles(int $personaId): Collection
    {
        return Empresa::visiblesPara(Rol::principal($personaId))->orderBy('nombre')->pluck('nombre', 'id');
    }

    // [valor => Texto] a partir de los casos de un enum
    private function opcionesEnum(array $casos): Collection
    {
        return collect($casos)->mapWithKeys(fn($c) => [$c->value => ucfirst(strtolower($c->value))]);
    }

    private function modalidades(): Collection
    {
        return $this->opcionesEnum(Modalidad::cases());
    }
}