<?php

namespace App\Services;

use App\Http\Controllers\ComercialController;
use App\Http\Controllers\EmpresaController;
use App\Models\AccionComercial;
use App\Models\Almacen;
use App\Models\Articulo;
use App\Models\Aula;
use App\Models\Centro;
use App\Models\ComunicacionFundae;
use App\Models\CreditoFormativo;
use App\Models\Curso;
use App\Models\CursoAlumno;
use App\Models\CursoContacto;
use App\Models\Empresa;
use App\Models\FacturaEmpresaProveedora;
use App\Models\Formacion;
use App\Models\ObjetivoComercial;
use App\Models\Persona;
use App\Models\PeticionesLogistica;
use App\Models\PeticionProducto;
use App\Models\Presupuesto;
use App\Models\Rol;
use App\Models\Usuario;
use BackedEnum;
use Illuminate\Support\Facades\DB;
use App\Notifications\EmpresaPendienteDeCompletar;
use Illuminate\Support\Facades\Auth;

/**
 * Datos de la página de inicio: cada rol tiene su propio panel (views/<rol>/indice.blade.php).
 */
class InicioService
{
    public function __construct(
        private AsistenciaService $asistencia,
        private ComercialService $comercial,
    ) {}

    /* ------------------------------------------------------------------ */
    /*  Usuario y panel                                                    */
    /* ------------------------------------------------------------------ */

    // ['rol', 'nombre', 'primerNombre'] de quien entra; null si no tiene rol o no existe su persona
    public function usuario(?int $personaId): ?array
    {
        $rol     = $personaId ? Rol::principal($personaId) : null;
        $persona = $personaId ? Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId) : null;

        if (! $rol || ! $persona) {
            return null;
        }

        return [
            'rol'          => $rol,
            'nombre'       => collect([$persona->nombre, $persona->primer_apellido, $persona->segundo_apellido])->filter()->implode(' '),
            'primerNombre' => $persona->nombre,
        ];
    }

    // Datos del panel según el rol ([] si el rol no tiene panel propio)
    public function datosPanel(string $rol, int $personaId): array
    {
        return match ($rol) {
            'ADMINISTRADOR' => $this->datosAdministrador(),
            'COORDINADOR'   => $this->datosCoordinador($personaId),
            'COMERCIAL'     => $this->datosComercial($personaId),
            'LOGISTA'       => $this->datosLogista($personaId),
            default         => [],
        };
    }

    /* ------------------------------------------------------------------ */
    /*  ADMINISTRADOR: resumen de toda la plataforma                       */
    /* ------------------------------------------------------------------ */

    private function datosAdministrador(): array
    {
        $hoy  = today();
        $anio = $hoy->year;

        // Cursos
        $cursosEnMarcha = Curso::whereDate('fecha_inicio', '<=', $hoy)
            ->whereDate('fecha_fin', '>=', $hoy)
            ->count();

        $cursosEstaSemana = Curso::whereBetween('fecha_inicio', [
            $hoy->copy()->startOfWeek()->toDateString(),
            $hoy->copy()->endOfWeek()->toDateString(),
        ])->count();

        // Crédito del año
        $creditosAnio      = CreditoFormativo::with('empresa')->where('año', $anio)->get();
        $creditoTotal      = (float) $creditosAnio->sum('importe_total');
        $creditoConsumido  = (float) $creditosAnio->sum('importe_consumido');
        $porcentajeCredito = $creditoTotal > 0 ? round(100 * $creditoConsumido / $creditoTotal) : 0;

        $creditoPorEmpresa = $creditosAnio
            ->sortByDesc(fn ($c) => (float) $c->importe_total)
            ->take(6)
            ->map(fn ($c) => [
                'empresa'    => $c->empresa?->nombre ?? 'Empresa #' . $c->empresa_id,
                'consumido'  => (float) $c->importe_consumido,
                'total'      => (float) $c->importe_total,
                'porcentaje' => (float) $c->importe_total > 0
                    ? round(100 * (float) $c->importe_consumido / (float) $c->importe_total)
                    : 0,
            ])
            ->values();

        // FUNDAE y logística
        // OJO: en la BD fecha_envio es NOT NULL, así que whereNull() siempre da 0.
        // Hay que hacer la columna NULL (ver nota) para que "pendiente" funcione.
        $fundaePendientes = ComunicacionFundae::whereNull('fecha_envio')->count();
        $fundaeVencidas   = ComunicacionFundae::whereNull('fecha_envio')
            ->whereDate('fecha_limite', '<', $hoy)
            ->count();
        $logisticaPendiente = PeticionesLogistica::where('estado', 'PENDIENTE')->count();

        // Personas con algún rol de acceso (tablas rol_persona + rol)
        $personasConUsuario = Usuario::pluck('persona_id');
        $personalConAcceso  = DB::table('rol_persona')
            ->join('rol', 'rol.id', '=', 'rol_persona.rol_id')
            ->whereIn('rol.rol', Rol::ROLES_DE_ACCESO)
            ->distinct()
            ->pluck('rol_persona.persona_id');

        // Cosas que revisar
        $personasSinUsuario = $personalConAcceso->diff($personasConUsuario)->count();
        $usuariosSinRol     = Usuario::whereNotIn('persona_id', $personalConAcceso)->count();
        $empresasSinCredito = Empresa::whereNotIn('id', $creditosAnio->pluck('empresa_id'))
            ->orderBy('nombre')
            ->pluck('nombre');

        return [
            'anio'               => $anio,
            'totalUsuarios'      => Usuario::count(),
            'cursosEnMarcha'     => $cursosEnMarcha,
            'cursosEstaSemana'   => $cursosEstaSemana,
            'totalEmpresas'      => Empresa::count(),
            'creditoTotal'       => $creditoTotal,
            'creditoConsumido'   => $creditoConsumido,
            'porcentajeCredito'  => $porcentajeCredito,
            'creditoPorEmpresa'  => $creditoPorEmpresa,

            'totalCursos'        => Curso::count(),
            'totalFormaciones'   => Formacion::count(),
            'totalAulas'         => Aula::count(),
            'totalCentros'       => Centro::count(),
            // El enum `rol` de la BD no tiene ALUMNO/DOCENTE: se cuentan por sus tablas
            'totalAlumnos'       => DB::table('curso_alumno')->distinct()->count('persona_id'),
            'totalDocentes'      => DB::table('curso_docente')->distinct()->count('persona_id'),

            'fundaePendientes'   => $fundaePendientes,
            'fundaeVencidas'     => $fundaeVencidas,
            'logisticaPendiente' => $logisticaPendiente,
            'totalPresupuestos'  => Presupuesto::count(),

            'totalPersonal'      => $personalConAcceso->count(),
            'totalCreditos'      => $creditosAnio->count(),

            'personasSinUsuario' => $personasSinUsuario,
            'usuariosSinRol'     => $usuariosSinRol,
            'empresasSinCredito' => $empresasSinCredito,
            'empresasPorCompletar' => Auth::user()?->unreadNotifications()->where('type', EmpresaPendienteDeCompletar::class)->get() ?? collect(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  COORDINADOR: lo urgente del día a día (solo sus cursos)            */
    /* ------------------------------------------------------------------ */

    private function datosCoordinador(int $personaId): array
    {
        $hoy          = today();
        $inicioSemana = $hoy->copy()->startOfWeek();               // lunes
        $finSemana    = $hoy->copy()->startOfWeek()->addDays(4);   // viernes
        $dentroDe7    = $hoy->copy()->addDays(7);

        // Solo sus cursos (curso_contacto)
        $misCursos = CursoContacto::where('persona_id', $personaId)->pluck('curso_id')->unique()->values();
        $mios      = fn () => Curso::whereIn('id', $misCursos)->whereNull('cancelado_at');

        $enCurso        = fn ($curso, $pestana = null) => route('curso.visualizar', array_filter([$curso->id, 'pestana' => $pestana]));
        $conAulaVirtual = DB::table('curso_aula_virtual')->pluck('curso_id')->all();

        // --- Indicadores ---
        $cursosEnMarcha   = $mios()->whereDate('fecha_inicio', '<=', $hoy)->whereDate('fecha_fin', '>=', $hoy)->count();
        $cursosEstaSemana = $mios()->whereBetween('fecha_inicio', [$inicioSemana->toDateString(), $hoy->copy()->endOfWeek()->toDateString()])->count();

        $pendientesFundae = ComunicacionFundae::with('curso.formacion')->whereIn('curso_id', $misCursos)->whereNull('fecha_envio')->orderBy('fecha_limite')->get();
        $fundaePendientes = $pendientesFundae->count();
        $fundaeUrgentes   = $pendientesFundae->filter(fn ($c) => $c->fecha_limite && $c->fecha_limite->lte($hoy->copy()->addDays(3)))->count();

        $logisticaPendiente = PeticionesLogistica::where('estado', 'PENDIENTE')->whereIn('curso_id', $misCursos)->count();

        $aulas       = DB::table('aulas')->select('nombre_aula', 'capacidad', 'estado', 'uso_aula')->orderBy('nombre_aula')->get();
        $aulasLibres = $aulas->where('estado', 'DISPONIBLE')->count();

        // --- Requiere tu atención ---
        $tareas = [];

        // 0. Presupuestos aceptados que esperan su curso (avisos sin leer)
        $porCrear = Auth::user()?->unreadNotifications()->where('type', \App\Notifications\CursoPendienteDeCrear::class)->get() ?? collect();
        foreach ($porCrear as $aviso) {
            $tareas[] = ['etiqueta' => 'Nuevo curso', 'color' => 'azul', 'titulo' => $aviso->data['titulo'] ?? 'Crear curso',
                'detalle' => $aviso->data['detalle'] ?? '', 'accion' => 'Crear curso', 'url' => $aviso->data['url'] ?? route('curso.crearFormulario')];
        }

        // 1. Comunicaciones FUNDAE sin enviar, de la más urgente a la menos
        foreach ($pendientesFundae->take(6) as $c) {
            [$texto, $color] = $c->situacion();
            $tareas[] = [
                'etiqueta' => 'FUNDAE', 'color' => $color === 'azul' ? 'ambar' : $color,
                'titulo'   => $c->tipoTexto() . ' · ' . $this->nombreCurso($c->curso),
                'detalle'  => $texto, 'accion' => 'Comunicar', 'url' => $enCurso($c->curso, 'fundae'),
            ];
        }

        // 2. Sesiones pasadas sin pasar lista
        $sinLista = $this->asistencia->sesionesSinLista($mios()->whereNull('cerrado_at')->pluck('id'));
        foreach (Curso::with('formacion')->whereIn('id', $sinLista->keys())->get() as $curso) {
            $n = $sinLista[$curso->id];
            $tareas[] = ['etiqueta' => 'Asistencia', 'color' => 'ambar', 'titulo' => $this->nombreCurso($curso),
                'detalle' => $n . ($n === 1 ? ' sesión pasada sin pasar lista' : ' sesiones pasadas sin pasar lista'), 'accion' => 'Pasar lista', 'url' => $enCurso($curso, 'asistencia')];
        }

        // 3. Cursos terminados sin cerrar
        foreach ($mios()->with('formacion')->whereNull('cerrado_at')->whereDate('fecha_fin', '<', $hoy)->orderBy('fecha_fin')->get() as $curso) {
            $tareas[] = ['etiqueta' => 'Cierre', 'color' => 'ambar', 'titulo' => $this->nombreCurso($curso),
                'detalle' => 'Terminó el ' . $curso->fecha_fin->format('d/m/Y') . ': cierra el grupo', 'accion' => 'Cerrar', 'url' => $enCurso($curso, 'cierre')];
        }

        // 4. Diplomas y cuestionarios pendientes en grupos cerrados
        $cerrados    = $mios()->with('formacion')->whereNotNull('cerrado_at')->get();
        $pendAlumnos = CursoAlumno::whereIn('curso_id', $cerrados->pluck('id'))->where('finalizado', 'SI')
            ->where(fn ($q) => $q->whereNull('diploma_entregado')->orWhereNull('cuestionario_recibido'))
            ->selectRaw('curso_id, SUM(CASE WHEN diploma_entregado IS NULL THEN 1 ELSE 0 END) diplomas, SUM(CASE WHEN cuestionario_recibido IS NULL THEN 1 ELSE 0 END) cuestionarios')
            ->groupBy('curso_id')->get()->keyBy('curso_id');
        foreach ($cerrados as $curso) {
            if (! ($p = $pendAlumnos->get($curso->id))) {
                continue;
            }
            $limite = $curso->fecha_fin->copy()->addDays((int) config('fundae.dias_entregar_diploma', 60));
            $partes = array_filter([(int) $p->diplomas ? $p->diplomas . ' diplomas' : null, (int) $p->cuestionarios ? $p->cuestionarios . ' cuestionarios' : null]);
            $tareas[] = ['etiqueta' => 'Diplomas', 'color' => (int) $p->diplomas && $limite->lt($hoy) ? 'rojo' : 'azul', 'titulo' => $this->nombreCurso($curso),
                'detalle' => 'Faltan ' . implode(' y ', $partes) . ((int) $p->diplomas ? ' · diplomas como tarde el ' . $limite->format('d/m/Y') : ''),
                'accion' => 'Ver', 'url' => $enCurso($curso, 'cierre')];
        }

        // 5. Cursos que empiezan en los próximos 7 días con algo sin preparar
        $proximos   = $mios()->with(['formacion', 'alumnos.persona'])->whereDate('fecha_inicio', '>=', $hoy)->whereDate('fecha_inicio', '<=', $dentroDe7)->orderBy('fecha_inicio')->get();
        $conDocente = DB::table('curso_docente')->pluck('curso_id')->all();
        foreach ($proximos as $curso) {
            $empieza = 'Empieza el ' . $curso->fecha_inicio->locale('es')->isoFormat('dddd D/M');
            if (! $curso->aula && ! in_array($curso->id, $conAulaVirtual)) {
                $tareas[] = ['etiqueta' => 'Sin aula', 'color' => 'ambar', 'titulo' => $this->nombreCurso($curso), 'detalle' => $empieza, 'accion' => 'Asignar aula', 'url' => route('curso.editarCurso', $curso->id)];
            }
            if (! in_array($curso->id, $conDocente)) {
                $tareas[] = ['etiqueta' => 'Sin docente', 'color' => 'ambar', 'titulo' => $this->nombreCurso($curso), 'detalle' => $empieza, 'accion' => 'Asignar docente', 'url' => $enCurso($curso, 'docentes')];
            }
            if ($curso->alumnos->isEmpty()) {
                $tareas[] = ['etiqueta' => 'Sin alumnos', 'color' => 'ambar', 'titulo' => $this->nombreCurso($curso), 'detalle' => $empieza, 'accion' => 'Añadir alumnos', 'url' => $enCurso($curso, 'alumnos')];
            } elseif (($faltan = $curso->alumnos->filter(fn ($a) => $a->datosQueFaltan())->count()) > 0) {
                $tareas[] = ['etiqueta' => 'Datos', 'color' => 'ambar', 'titulo' => $this->nombreCurso($curso),
                    'detalle' => $empieza . ' · ' . $faltan . ($faltan === 1 ? ' alumno' : ' alumnos') . ' con datos sin rellenar para FUNDAE', 'accion' => 'Completar', 'url' => $enCurso($curso, 'fundae')];
            }
        }

        // 6. Logística
        if ($logisticaPendiente) {
            $tareas[] = ['etiqueta' => 'Logística', 'color' => 'azul',
                'titulo'  => $logisticaPendiente . ($logisticaPendiente === 1 ? ' petición pendiente' : ' peticiones pendientes'),
                'detalle' => 'Material de tus cursos por preparar', 'accion' => 'Revisar', 'url' => route('logistica.indice')];
        }

        // --- Agenda de la semana (lunes a viernes): sesiones reales del calendario ---
        $cursosSemana = $mios()->with(['formacion', 'calendario' => fn ($q) => $q->whereBetween('fecha', [$inicioSemana->toDateString(), $finSemana->toDateString()])])
            ->whereDate('fecha_inicio', '<=', $finSemana)->whereDate('fecha_fin', '>=', $inicioSemana)->get();

        $semana = [];
        for ($d = $inicioSemana->copy(); $d->lte($finSemana); $d->addDay()) {
            $dia = $d->copy();
            $semana[] = [
                'titulo' => ucfirst(str_replace('.', '', $dia->locale('es')->isoFormat('ddd D'))),
                'esHoy'  => $dia->isSameDay($hoy),
                'cursos' => $cursosSemana
                    ->map(fn ($c) => [$c, $c->calendario->first(fn ($s) => $s->fecha->isSameDay($dia))])
                    ->filter(fn ($par) => $par[1])
                    ->sortBy(fn ($par) => $par[1]->hora_inicio1)
                    ->map(fn ($par) => [
                        'nombre' => $this->nombreCurso($par[0]),
                        'hora'   => $par[1]->horario() ?: 'Sin horario',
                        'lugar'  => $par[0]->aula ?: (in_array($par[0]->id, $conAulaVirtual) ? 'Aula virtual' : 'Sin aula'),
                        'tarde'  => ($par[0]->turno instanceof BackedEnum ? $par[0]->turno->value : $par[0]->turno) === 'TARDE',
                        'url'    => $enCurso($par[0], 'asistencia'),
                    ])
                    ->values(),
            ];
        }

        return [
            'cursosEnMarcha'     => $cursosEnMarcha,
            'cursosEstaSemana'   => $cursosEstaSemana,
            'fundaePendientes'   => $fundaePendientes,
            'fundaeUrgentes'     => $fundaeUrgentes,
            'logisticaPendiente' => $logisticaPendiente,
            'aulas'              => $aulas,
            'aulasLibres'        => $aulasLibres,
            'tareas'             => $tareas,
            'semana'             => $semana,
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  COMERCIAL: empresas, presupuestos y catálogo                       */
    /* ------------------------------------------------------------------ */

    private function datosComercial(int $personaId): array
    {
        $hoy      = today();
        $anio     = $hoy->year;
        $abiertos = ['PENDIENTE', 'ENVIADO'];

        // Embudo: abiertos (todos) y cerrados este año
        $delAnio = fn ($q) => $q->whereYear(DB::raw('COALESCE(fecha_respuesta, fecha_bonificado)'), $anio);
        $embudo  = [];
        foreach (['PENDIENTE' => 'Sin enviar', 'ENVIADO' => 'Enviados', 'ACEPTADO' => 'Aceptados', 'RECHAZADO' => 'Rechazados'] as $estado => $texto) {
            $q = Presupuesto::where('estado_presupuesto', $estado)
                ->when(! in_array($estado, $abiertos, true), $delAnio)
                ->when(in_array($estado, $abiertos, true), fn ($q) => $q->where(fn ($w) => $w->whereNull('validez_hasta')->orWhereDate('validez_hasta', '>=', $hoy)));
            $embudo[$estado] = ['texto' => $texto, 'n' => (clone $q)->count(), 'importe' => (float) (clone $q)->sum('importe_bonificado')];
        }
        $caducados      = Presupuesto::whereIn('estado_presupuesto', $abiertos)->whereDate('validez_hasta', '<', $hoy)->count();
        $decididos      = $embudo['ACEPTADO']['n'] + $embudo['RECHAZADO']['n'];
        $tasaAceptacion = $decididos ? round(100 * $embudo['ACEPTADO']['n'] / $decididos) : null;

        $porCaducar = Presupuesto::with('empresa:id,nombre')->whereIn('estado_presupuesto', $abiertos)
            ->whereBetween('validez_hasta', [$hoy->toDateString(), $hoy->copy()->addDays(7)->toDateString()])
            ->orderBy('validez_hasta')->limit(8)->get();

        $agenda = AccionComercial::with(['empresa:id,nombre', 'contacto'])
            ->whereNotNull('proxima_fecha')->whereNull('proxima_hecha_at')->whereDate('proxima_fecha', '<=', $hoy)
            ->where(fn ($w) => $w->where('persona_id', $personaId)->orWhereIn('empresa_id', Empresa::where('comercial_id', $personaId)->select('id')))
            ->orderBy('proxima_fecha')->limit(10)->get();

        // Crédito libre estimado de los clientes este año (lo que caduca el 31/12)
        $creditoLibre = CreditoFormativo::with('empresa')->where('año', $anio)->get()
            ->filter(fn ($c) => $c->empresa)
            ->map(fn ($c) => ['empresa' => $c->empresa, 'libre' => max(0, $this->comercial->credito($c->empresa, $anio)['disponible'])])
            ->filter(fn ($f) => $f['libre'] > 0)->sortByDesc('libre')->values();

        // OJO: estos dos cálculos siguen en métodos estáticos de otros controladores
        $facturacion = EmpresaController::facturacion();
        $nombres     = Empresa::whereIn('id', $facturacion->keys())->pluck('nombre', 'id');
        $cobros      = $facturacion->map(fn ($f, $id) => ['id' => $id, 'nombre' => $nombres[$id] ?? '—', 'facturado' => (float) $f->facturado, 'pendiente' => (float) $f->pendiente])
            ->sortByDesc('pendiente')->values();

        $objetivo = (float) ObjetivoComercial::where('persona_id', $personaId)->where('anio', $anio)->value('importe');
        $vendido  = (float) (ComercialController::vendidoPorComercial($anio)[$personaId] ?? 0);

        return [
            'anio'              => $anio,
            'diasParaFinDeAnio' => (int) $hoy->diffInDays($hoy->copy()->endOfYear()),
            'embudo'            => $embudo,
            'caducados'         => $caducados,
            'tasaAceptacion'    => $tasaAceptacion,
            'porCaducar'        => $porCaducar,
            'agenda'            => $agenda,
            'creditoLibre'      => $creditoLibre->take(8),
            'totalCreditoLibre' => $creditoLibre->sum('libre'),
            'cobros'            => $cobros->take(8),
            'totalFacturado'    => $cobros->sum('facturado'),
            'totalPendiente'    => $cobros->sum('pendiente'),
            'objetivo'          => $objetivo,
            'vendido'           => $vendido,
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  LOGISTA: peticiones por servir, material fuera, stock bajo mínimo  */
    /*  y sus compras pendientes de pago                                   */
    /* ------------------------------------------------------------------ */

    private function datosLogista(int $personaId): array
    {
        $hoy = today();

        // Peticiones por servir, de la más urgente a la menos
        $porServir = PeticionesLogistica::with('curso.formacion', 'centro', 'peticionProductos.articulo')
            ->whereNull('almacen_destino_id')
            ->whereIn('estado', ['PENDIENTE', 'EN_PROCESO'])
            ->orderByRaw('fecha_necesaria IS NULL, fecha_necesaria')
            ->get();

        $peticiones = $porServir->take(6)->map(function ($p) use ($hoy) {
            $fecha = $p->fecha_necesaria;
            $dias  = $fecha ? $hoy->diffInDays($fecha, false) : null;

            return [
                'id'       => $p->id,
                'etiqueta' => $p->estado->value === 'EN_PROCESO' ? 'En proceso' : 'Pendiente',
                'color'    => $dias !== null && $dias <= 2 ? 'rojo' : ($p->estado->value === 'EN_PROCESO' ? 'azul' : 'ambar'),
                'titulo'   => $this->nombreCursoLogistica($p->curso) . ($p->centro ? ' · ' . $p->centro->nombre : ''),
                'detalle'  => ! $fecha ? 'Sin fecha'
                    : ($dias < 0 ? 'Se necesitaba el ' . $fecha->format('d/m') . ' · ¡atrasada!'
                    : ($dias == 0 ? 'Se necesita hoy' : 'Se necesita el ' . $fecha->format('d/m/Y') . ' (en ' . (int) $dias . ' días)')),
            ];
        })->values()->all();

        $urgentes = $porServir->filter(fn ($p) => $p->fecha_necesaria && $hoy->diffInDays($p->fecha_necesaria, false) <= 2)->count();

        // Material retornable fuera del almacén
        $materialFuera = (int) PeticionProducto::whereHas('articulo', fn ($q) => $q->where('retornable', 'SI'))
            ->sum(DB::raw('cantidad_servida - cantidad_devuelta - cantidad_perdida'));

        $devolucionesAtrasadas = PeticionesLogistica::whereIn('estado', ['ENTREGADA', 'EN_PROCESO'])
            ->whereDate('fecha_devolucion_prevista', '<', $hoy)
            ->whereHas('peticionProductos', fn ($q) => $q->whereRaw('cantidad_devuelta + cantidad_perdida < cantidad_servida'))
            ->count();

        // Artículos bajo mínimo
        $bajoMinimo = Articulo::where('activo', true)
            ->where('stock_minimo', '>', 0)
            ->withSum('stock as stock_total', 'cantidad')
            ->get()
            ->filter(fn ($a) => (int) $a->stock_total < $a->stock_minimo)
            ->values();

        // Sus compras pendientes de pago
        $comprasPendientes = FacturaEmpresaProveedora::where('persona_id', $personaId)
            ->where('estado', 'PENDIENTE')
            ->count();

        // Traspasos que otros almacenes piden a los suyos (o a todos si no es responsable de ninguno)
        $misAlmacenes       = Almacen::where('responsable_id', $personaId)->pluck('id');
        $traspasosPorEnviar = PeticionesLogistica::whereNotNull('almacen_destino_id')
            ->whereIn('estado', ['PENDIENTE', 'EN_PROCESO'])
            ->when($misAlmacenes->isNotEmpty(), fn ($q) => $q->whereIn('almacen_id', $misAlmacenes))
            ->count();

        return [
            'traspasosPorEnviar'    => $traspasosPorEnviar,
            'porServir'             => $porServir->count(),
            'urgentes'              => $urgentes,
            'materialFuera'         => $materialFuera,
            'devolucionesAtrasadas' => $devolucionesAtrasadas,
            'bajoMinimo'            => $bajoMinimo,
            'comprasPendientes'     => $comprasPendientes,
            'peticiones'            => $peticiones,
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Nombre de la formación o "Curso acción/grupo" (panel del coordinador)
    private function nombreCurso($curso): string
    {
        return $curso?->formacion?->nombre
            ?? ('Curso ' . ($curso ? $curso->codigo_accion . '/' . $curso->codigo_grupo : ''));
    }

    // Igual, pero "Sin curso" si la petición no tiene curso (panel del logista)
    private function nombreCursoLogistica($curso): string
    {
        return $curso ? $this->nombreCurso($curso) : 'Sin curso';
    }
}