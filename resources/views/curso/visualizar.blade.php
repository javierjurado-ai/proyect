<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3/dist/cdn.min.js"></script>
@php
    $formacion = $curso->formacion;
    $presupuesto = $curso->presupuesto;
    $peticionLogistica = $peticiones->first();
    $modalidad = $curso->modalidad->value ?? $curso->modalidad;

    $fecha = fn($f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('Y-m-d') : '';
    $horaInicio = $curso->hora_inicio ? substr($curso->hora_inicio, 0, 5) : null;
    $horaFinal = $curso->hora_final ? substr($curso->hora_final, 0, 5) : null;
    $horario = $horaInicio ? $horaInicio . ($horaFinal ? ' – ' . $horaFinal : '') : 'Sin horario';

    $bloqueado = in_array(
        $curso->estado(),
        [\App\Models\Enums\EstadoCurso::Finalizado, \App\Models\Enums\EstadoCurso::Cancelado],
        true,
    );

    // Eventos del calendario: un evento por tramo horario de cada día guardado
    // (cualquier día de la semana, también sábados y domingos)
    $eventosCalendario = $curso->calendario
        ->sortBy('fecha')
        ->flatMap(function ($dia) use ($curso, $horasDiaMaximas, $bloqueado) {
            $fecha = $dia->fecha->toDateString();
            $tramos = collect([[$dia->hora_inicio1, $dia->hora_fin1], [$dia->hora_inicio2, $dia->hora_fin2]])->filter(
                fn($t) => $t[0] && $t[1],
            );

            // Datos que usa la barra de acciones al seleccionar el día (con las horas del día)
            $horasDia = $dia->horas();
            // Curso mixto: el día es presencial o de teleformación (se pinta de otro color)
            $teleDia = $curso->modalidad === \App\Models\Enums\Modalidad::Mixta && $dia->esTeleformacion($curso);
            $datosDia = [
                'dia' => $dia->id,
                'horario' =>
                    $tramos->map(fn($t) => substr($t[0], 0, 5) . ' – ' . substr($t[1], 0, 5))->implode(' y ') .
                    ' · ' .
                    rtrim(rtrim(number_format($horasDia, 2, ',', ''), '0'), ',') .
                    ' h' .
                    ($horasDiaMaximas && $horasDia > $horasDiaMaximas
                        ? ' (más de ' . $horasDiaMaximas . ' h: FUNDAE no lo admite)'
                        : '') .
                    ($curso->modalidad === \App\Models\Enums\Modalidad::Mixta ? ($teleDia ? ' · Teleformación' : ' · Presencial') : ''),
                'editar' => $bloqueado ? null : route('curso.calendario.editarDia', [$curso, $dia]),
                'cancelar' => $bloqueado ? null : route('curso.calendario.eliminarDia', [$curso, $dia]),
            ];

            return $tramos->map(
                fn($t) => [
                    'title' => substr($t[0], 0, 5) . ' – ' . substr($t[1], 0, 5) . ($teleDia ? ' · Tele' : ''),
                    'start' => $fecha . 'T' . substr($t[0], 0, 5),
                    'end' => $fecha . 'T' . substr($t[1], 0, 5),
                    'classNames' => $teleDia ? ['dia-teleformacion'] : [],
                    'extendedProps' => $datosDia,
                ],
            );
        })
        ->values();

    // Periodo del curso como fondo, para ver de un vistazo qué días entran
    if ($curso->fecha_inicio && $curso->fecha_fin) {
        $eventosCalendario->push([
            'start' => \Illuminate\Support\Carbon::parse($curso->fecha_inicio)->toDateString(),
            'end' => \Illuminate\Support\Carbon::parse($curso->fecha_fin)->addDay()->toDateString(),
            'display' => 'background',
            'classNames' => ['periodo-curso'],
        ]);
    }

    $eventosCalendario = $eventosCalendario->all();
    $diasConSesion = $curso->calendario->count();
    $horasCalendario = $curso->calendario->sum(fn($d) => $d->horas());
    // Curso mixto: horas del calendario por modalidad del día
    $horasTeleCalendario = $curso->modalidad === \App\Models\Enums\Modalidad::Mixta
        ? $curso->calendario->filter(fn($d) => $d->esTeleformacion($curso))->sum(fn($d) => $d->horas())
        : null;
@endphp
<x-interfaz.layout.app titulo="Curso {{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }}" :rol="$rol"
    :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="{{ $curso->formacion?->nombre ?? 'Curso' }}"
        subtitulo="Acción {{ $curso->codigo_accion }} · Grupo {{ $curso->codigo_grupo }} · {{ $curso->estado()->texto() }}">
        <x-slot:acciones>
            @if (in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true))
                <a href="{{ route('materialAlumnos.ver', $curso) }}"
                    class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-5 py-2 text-sm font-semibold text-marca-900 hover:bg-stone-50">
                    Material de alumnos
                </a>
            @endif
            <a href="{{ route('curso.crearTablaCurso') }}"
                class="inline-flex items-center rounded-lg border border-slate-300 px-5 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-50">
                Volver
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    {{-- Mensajes (una sola vez para todas las pestañas) --}}
    @if (session('ok'))
        <div class="mb-4 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('ok') }}
        </div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $errors->first() }}
        </div>
    @endif

    @if ($curso->cancelado_at)
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            Curso cancelado el
            {{ $curso->cancelado_at->format('d/m/Y') }}{{ $curso->motivo_cancelacion ? ': ' . $curso->motivo_cancelacion : '' }}.
        </div>
    @endif
    @if ($coordinacion)
        @php
            $pendFundae = $coordinacion['comunicaciones']->reject->enviada();
            $vencidaFundae = $pendFundae->first(
                fn($c) => $c->fecha_limite && $c->fecha_limite->lte(today()->addDays(3)),
            );
        @endphp
        @if (!$bloqueado && $pendFundae->isNotEmpty())
            <a href="{{ route('curso.visualizar', [$curso, 'pestana' => 'fundae']) }}"
                class="mb-4 block rounded-lg border px-4 py-3 text-sm {{ $vencidaFundae ? 'border-red-300 bg-red-50 text-red-800' : 'border-amber-300 bg-amber-50 text-amber-900' }}">
                <strong>FUNDAE:</strong>
                {{ $pendFundae->map(fn($c) => $c->tipoTexto() . ' (' . mb_strtolower($c->situacion()[0]) . ')')->implode(' · ') }}
                <span class="underline">Ir a comunicaciones</span>
            </a>
        @endif
    @endif

    @php $avisosEmpresas = $empresasCurso->filter(fn ($f) => $f['avisos']); @endphp
    @if ($empresasCurso->isEmpty())
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Este curso aún no tiene ninguna empresa cliente: añádela en la pestaña «Empresas y precio» para poder
            facturar y bonificar.
        </div>
    @elseif ($avisosEmpresas->isNotEmpty())
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-semibold">Documentación FUNDAE pendiente</p>
            @foreach ($avisosEmpresas as $f)
                <p>{{ $f['empresa']->nombre }}: {{ implode(', ', $f['avisos']) }}.</p>
            @endforeach
        </div>
    @endif

    {{-- Límites de impartición de FUNDAE que el curso no cumple (cursos anteriores a la comprobación) --}}
    @if ($problemasImparticion)
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-semibold">Fuera de los límites de impartición de FUNDAE</p>
            @foreach ($problemasImparticion as $problema)
                <p>{{ $problema }}</p>
            @endforeach
        </div>
    @endif

    <x-interfaz.layout.pestanas :inicial="in_array(
        request('pestana'),
        [
            'informacion',
            'alumnos',
            'docentes',
            'calendario',
            'carrito',
            'pedidos',
            'empresas',
            'fundae',
            'asistencia',
            'cierre',
            'expediente',
        ],
        true,
    )
        ? request('pestana')
        : null">

        {{-- Curso --}}
        <x-slot:informacion title="Información">
            <x-interfaz.panel.tarjeta titulo="Curso">
                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-slate-500">Código de acción</dt>
                        <dd class="font-mono">{{ $curso->codigo_accion }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Código de grupo</dt>
                        <dd class="font-mono">{{ $curso->codigo_grupo }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Modalidad</dt>
                        <dd>{{ $modalidad === 'TELEFORMACION' ? 'Teleformación' : ($modalidad ? ucfirst(strtolower($modalidad)) : '—') }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Horas</dt>
                        <dd>
                            Presenciales: {{ $curso->horas_presenciales ?? '—' }} ·
                            Teleformación: {{ $curso->horas_teleformacion ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Nivel de formación</dt>
                        <dd>{{ $curso->nivel_formacion ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Empresa formadora</dt>
                        <dd>{{ $curso->empresa_formadora ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Turno</dt>
                        <dd>{{ $curso->turno->value ?? ($curso->turno ?? '—') }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Horario</dt>
                        <dd>{{ $horaInicio ? $horario : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Inicio</dt>
                        <dd>{{ \Illuminate\Support\Carbon::parse($curso->fecha_inicio)->format('d/m/Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Fin</dt>
                        <dd>{{ \Illuminate\Support\Carbon::parse($curso->fecha_fin)->format('d/m/Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Aula</dt>
                        <dd>{{ $curso->aula ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Técnico comunidad</dt>
                        <dd>{{ $curso->tecnico_comunidad ?? '—' }}</dd>
                    </div>
                    <div class="col-span-2">
                        <dt class="text-slate-500">Objetivos</dt>
                        <dd class="whitespace-pre-line">{{ $curso->objetivos ?? '—' }}</dd>
                    </div>
                    <div class="col-span-2">
                        <dt class="text-slate-500">Contenido</dt>
                        <dd class="whitespace-pre-line">{{ $curso->contenido ?? '—' }}</dd>
                    </div>
                    @if ($curso->observaciones)
                        <div class="col-span-2">
                            <dt class="text-slate-500">Observaciones</dt>
                            <dd class="whitespace-pre-line">{{ $curso->observaciones }}</dd>
                        </div>
                    @endif
                </dl>
            </x-interfaz.panel.tarjeta>
            <x-interfaz.panel.tarjeta titulo="Formación">
                @if ($formacion)
                    <dl class="grid grid-cols-2 gap-4 text-sm">
                        <div>
                            <dt class="text-slate-500">Nombre</dt>
                            <dd class="font-semibold">{{ $formacion->nombre ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Código de acción</dt>
                            <dd class="font-mono">{{ $formacion->codigo_accion ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Horas totales</dt>
                            <dd>{{ $formacion->horas_totales ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Estado</dt>
                            <dd>
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-xs font-semibold
                                    {{ $formacion->activo ? 'bg-green-100 text-green-800' : 'bg-slate-200 text-slate-700' }}">
                                    {{ $formacion->activo ? 'Activa' : 'Inactiva' }}
                                </span>
                            </dd>
                        </div>
                    </dl>
                @else
                    <p class="text-sm text-slate-500">Este curso no tiene una formación asociada.</p>
                @endif
            </x-interfaz.panel.tarjeta>
            <x-interfaz.panel.tarjeta titulo="Presupuesto" :enlace="$presupuesto ? route('presupuesto.ver', $presupuesto->id) : null" textoEnlace="Ver presupuesto">
                @if ($presupuesto)
                    <dl class="grid grid-cols-2 gap-4 text-sm">
                        <div>
                            <dt class="text-slate-500">Número</dt>
                            <dd class="font-semibold">{{ $presupuesto->numero }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Empresa</dt>
                            <dd>{{ $presupuesto->empresa?->nombre ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Alumnos · horas</dt>
                            <dd>{{ $presupuesto->numero_alumnos ?? '—' }} ·
                                {{ $presupuesto->horas_totales ? (float) $presupuesto->horas_totales . ' h' : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Importe</dt>
                            <dd>{{ number_format((float) $presupuesto->importe_bonificado, 2, ',', '.') }} €</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Fecha bonificada</dt>
                            <dd>{{ $presupuesto->fecha_bonificado?->format('d/m/Y') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Estado</dt>
                            <dd>{{ $presupuesto->estado_presupuesto?->texto() ?? '—' }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="text-sm text-slate-500">Este curso no tiene presupuesto.</p>
                @endif
            </x-interfaz.panel.tarjeta>
            @if ($puedePedirMaterial)
                <x-interfaz.panel.tarjeta titulo="Logística">
                    @if ($peticionLogistica)
                        <dl class="grid grid-cols-2 gap-4 text-sm">
                            <div>
                                <dt class="text-slate-500">Fecha</dt>
                                <dd class="font-semibold">{{ $peticionLogistica->fecha?->format('d/m/Y') ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Estado de la petición</dt>
                                <dd>{{ $peticionLogistica->estado ? ucfirst(strtolower(str_replace('_', ' ', $peticionLogistica->estado->value))) : '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Observaciones</dt>
                                <dd>{{ $peticionLogistica->observaciones ?? '—' }}</dd>
                            </div>
                        </dl>
                    @else
                        <p class="text-sm text-slate-500">Este curso no tiene petición de logística.</p>
                    @endif
                </x-interfaz.panel.tarjeta>
            @endif
            @if ($coordinacion && !$curso->estaCerrado() && $coordinacion['estado']->value !== 'CANCELADO')
                <details class="rounded-xl border border-stone-200 bg-white p-5">
                    <summary class="cursor-pointer text-sm font-semibold text-red-700">Cancelar el curso</summary>
                    <form method="POST" action="{{ route('curso.cancelar', $curso) }}"
                        class="mt-3 flex flex-wrap items-end gap-2"
                        onsubmit="return confirm('¿Cancelar el curso? Si el inicio ya se comunicó, habrá que comunicar la cancelación a FUNDAE.')">
                        @csrf
                        <label class="flex-1 text-xs text-slate-600">Motivo
                            <input name="motivo_cancelacion" required maxlength="200"
                                class="w-full rounded-lg border border-stone-300 px-3 py-2 text-sm">
                        </label>
                        <button
                            class="rounded-lg border border-red-300 bg-white px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Cancelar
                            curso</button>
                    </form>
                </details>
            @endif
            @if ($coordinacion)
                @php
                    $estadoActual = $curso->estado()->value;

                    // Transiciones disponibles según el estado actual.
                    // Cerrar no está aquí: hay que marcar quién finaliza, y eso se hace en la pestaña Cierre.
                    $acciones = match (true) {
                        $estadoActual === 'CANCELADO' => [],
                        $curso->estaCerrado() => [
                            'reabrir' => [
                                'texto' => 'Reabrir curso',
                                'url' => route('curso.reabrir', $curso),
                                'confirmar' => '¿Reabrir el curso?',
                            ],
                        ],
                        default => [
                            'cancelar' => [
                                'texto' => 'Cancelar curso',
                                'url' => route('curso.cancelar', $curso),
                                'confirmar' =>
                                    '¿Cancelar el curso? Si el inicio ya se comunicó, habrá que comunicar la cancelación a FUNDAE.',
                            ],
                        ],
                    };
                @endphp
            @endif
        </x-slot:informacion>

        {{-- Alumnos y docentes: datos personales, solo para administrador y coordinador --}}
        @if ($puedeVerPersonas)
            <x-slot:alumnos title="Alumnos">
                @php
                    [$bajas, $activos] = $curso->alumnos->partition(
                        fn($ca) => strtoupper((string) ($ca->baja_alumno?->value ?? $ca->baja_alumno)) === 'SI',
                    );

                    $grupos = [
                        [
                            'titulo' => 'Alumnos matriculados',
                            'alumnos' => $activos,
                            'vacio' => 'Todavía no hay alumnos matriculados en este curso.',
                            'esBaja' => false,
                        ],
                        [
                            'titulo' => 'Alumnos de baja',
                            'alumnos' => $bajas,
                            'vacio' => 'No hay alumnos de baja en este curso.',
                            'esBaja' => true,
                        ],
                    ];
                @endphp

                @foreach ($grupos as $grupo)
                    <x-interfaz.panel.tarjeta :titulo="$grupo['titulo']">
                        <div class="mb-4 flex items-center justify-between">
                            @if ($grupo['esBaja'])
                                <p class="text-sm text-slate-500">{{ $grupo['alumnos']->count() }} de baja</p>
                            @else
                                <p class="text-sm text-slate-500">
                                    {{ $grupo['alumnos']->count() }}/{{ $plazas['maximo'] }} plazas
                                    <span class="text-xs">(FUNDAE: {{ $plazas['texto'] }})</span>
                                </p>

                                @if (
                                    !in_array(
                                        $curso->estado(),
                                        [\App\Models\Enums\EstadoCurso::Finalizado, \App\Models\Enums\EstadoCurso::Cancelado],
                                        true))
                                    <a href="{{ route('curso.alumno.agregarAlumno', $curso) }}"
                                        class="inline-flex items-center rounded-lg bg-teal-800 px-4 py-2 text-sm font-medium text-white transition hover:bg-teal-900">
                                        + Nuevo alumno
                                    </a>
                                @endif
                            @endif
                        </div>

                        <x-tabla.tabla :vacio="$grupo['vacio']" :columnas="[
                            'Nombre',
                            'DNI / NIE',
                            'Email',
                            'Teléfono',
                            'Nacimiento',
                            'Nacionalidad',
                            ['LOPD', 'center'],
                            ['Acciones', 'center'],
                        ]">
                            @foreach ($grupo['alumnos'] as $cursoAlumno)
                                @php
                                    $alumno = $cursoAlumno->persona;
                                    $lopd = $alumno?->LOPD?->value ?? ($alumno?->LOPD ?? 'NO');
                                @endphp

                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-3 font-medium text-slate-800">
                                        {{ $alumno ? $alumno->nombre . ' ' . $alumno->primer_apellido . ' ' . $alumno->segundo_apellido : '—' }}
                                    </td>
                                    <td class="px-4 py-3 font-mono text-slate-700">
                                        {{ $alumno?->DNI ?? ($alumno?->NIE ?? '—') }}
                                    </td>
                                    <td class="px-4 py-3 text-slate-700">{{ $alumno?->email ?? '—' }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                                        {{ $alumno?->telefono ?? '—' }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                                        {{ $alumno?->fecha_nacimiento ? \Illuminate\Support\Carbon::parse($alumno->fecha_nacimiento)->format('d/m/Y') : '—' }}
                                    </td>
                                    <td class="px-4 py-3 text-slate-700">{{ $alumno?->nacionalidad ?? '—' }}</td>

                                    <td class="px-4 py-3 text-center">
                                        @if (strtoupper((string) $lopd) === 'SI')
                                            <span
                                                class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800">Sí</span>
                                        @else
                                            <span
                                                class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">No</span>
                                        @endif
                                    </td>

                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @unless ($bloqueado)
                                            @if ($grupo['esBaja'])
                                                <form method="POST"
                                                    action="{{ route('curso.alumno.altaAlumno', [$curso->id, $cursoAlumno->id]) }}"
                                                    onsubmit="return confirm('¿Seguro que quieres dar de alta a este alumno?')">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit"
                                                        class="rounded-lg bg-green-700 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-green-800">
                                                        Dar de alta
                                                    </button>
                                                </form>
                                            @else
                                                <x-tabla.boton-eliminar :action="route('curso.alumno.bajaAlumno', [
                                                    $curso->id,
                                                    $cursoAlumno->id,
                                                ])" texto="Baja Alumno"
                                                    mensaje="¿Seguro que quieres dar de baja a este alumno?" />
                                            @endif
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </x-tabla.tabla>
                    </x-interfaz.panel.tarjeta>
                @endforeach

                @includeWhen($rol === 'ADMINISTRADOR', 'administrador.tablaRegistroCursoAlumno', [
                    'registros' => $curso->alumnos
                        ->loadMissing('registros.persona.usuario')
                        ->flatMap(fn ($a) => $a->registros->each->setRelation('cursoAlumno', $a))
                        ->sortByDesc(fn ($r) => $r->fecha->format('Y-m-d') . ' ' . $r->tiempo),
                ])
            </x-slot:alumnos>
            <x-slot:docentes title="Docentes">
                @php
                    [$docentesBaja, $docentesActivos] = $curso->docentes->partition(
                        fn($cd) => strtoupper((string) $cd->baja_docente) === 'SI',
                    );

                    $gruposDocentes = [
                        [
                            'titulo' => 'Docentes trabajando',
                            'docentes' => $docentesActivos,
                            'vacio' => 'Todavía no hay docentes en este curso.',
                            'esBaja' => false,
                        ],
                        [
                            'titulo' => 'Docentes de baja',
                            'docentes' => $docentesBaja,
                            'vacio' => 'No hay docentes de baja en este curso.',
                            'esBaja' => true,
                        ],
                    ];
                @endphp

                @foreach ($gruposDocentes as $grupo)
                    <x-interfaz.panel.tarjeta :titulo="$grupo['titulo']">
                        <div class="mb-4 flex items-center justify-between">
                            <p class="text-sm text-slate-500">{{ $grupo['docentes']->count() }} registrados</p>

                            @if (
                                !$grupo['esBaja'] &&
                                    !in_array(
                                        $curso->estado(),
                                        [\App\Models\Enums\EstadoCurso::Finalizado, \App\Models\Enums\EstadoCurso::Cancelado],
                                        true))
                                <a href="{{ route('curso.docente.agregarDocente', $curso) }}"
                                    class="inline-flex items-center rounded-lg bg-teal-800 px-4 py-2 text-sm font-medium text-white transition hover:bg-teal-900">
                                    + Nuevo docente
                                </a>
                            @endif
                        </div>

                        <x-tabla.tabla :vacio="$grupo['vacio']" :columnas="[
                            'Nombre',
                            'DNI / NIE',
                            'Email',
                            'Teléfono',
                            'Nacimiento',
                            'Nacionalidad',
                            ['LOPD', 'center'],
                            ['Acciones', 'center'],
                        ]">
                            @foreach ($grupo['docentes'] as $cursoDocente)
                                @php
                                    $docente = $cursoDocente->persona;
                                    $lopd = $docente?->LOPD?->value ?? ($docente?->LOPD ?? 'NO');
                                @endphp

                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-3 font-medium text-slate-800">
                                        {{ $docente ? $docente->nombre . ' ' . $docente->primer_apellido . ' ' . $docente->segundo_apellido : '—' }}
                                    </td>
                                    <td class="px-4 py-3 font-mono text-slate-700">
                                        {{ $docente?->DNI ?? ($docente?->NIE ?? '—') }}</td>
                                    <td class="px-4 py-3 text-slate-700">{{ $docente?->email ?? '—' }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                                        {{ $docente?->telefono ?? '—' }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                                        {{ $docente?->fecha_nacimiento ? \Illuminate\Support\Carbon::parse($docente->fecha_nacimiento)->format('d/m/Y') : '—' }}
                                    </td>
                                    <td class="px-4 py-3 text-slate-700">{{ $docente?->nacionalidad ?? '—' }}</td>

                                    <td class="px-4 py-3 text-center">
                                        @if (strtoupper((string) $lopd) === 'SI')
                                            <span
                                                class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800">Sí</span>
                                        @else
                                            <span
                                                class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">No</span>
                                        @endif
                                    </td>

                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @unless ($bloqueado)
                                            @php
                                                $accion = $grupo['esBaja'] ? 'altaDocente' : 'bajaDocente';
                                            @endphp
                                            <form method="POST"
                                                action="{{ route('curso.docente.' . $accion, [$curso->id, $cursoDocente->id]) }}"
                                                onsubmit="return confirm('¿Seguro que quieres continuar?')">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                    class="rounded-lg px-3 py-1.5 text-xs font-medium text-white transition {{ $grupo['esBaja'] ? 'bg-green-700 hover:bg-green-800' : 'bg-red-700 hover:bg-red-800' }}">
                                                    {{ $grupo['esBaja'] ? 'Dar de alta' : 'Dar de baja' }}
                                                </button>
                                            </form>
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </x-tabla.tabla>
                    </x-interfaz.panel.tarjeta>
                @endforeach
                @includeWhen($rol === 'ADMINISTRADOR', 'administrador.tablaRegistroCursoDocente')
                @if ($coordinacion && $curso->tieneTeleformacion())
                    @include('curso.partials.tutorias')
                @endif
            </x-slot:docentes>
        @endif

        <x-slot:calendario title="Calendario">
            <p class="mb-3 text-sm text-slate-500">
                {{ $diasConSesion }} {{ $diasConSesion === 1 ? 'sesión' : 'sesiones' }} ·
                {{ rtrim(rtrim(number_format($horasCalendario, 2, ',', '.'), '0'), ',') }} h en el calendario

                @if ($horasTeleCalendario !== null)
                    ({{ rtrim(rtrim(number_format($horasCalendario - $horasTeleCalendario, 2, ',', '.'), '0'), ',') }} de {{ (float) $curso->horas_presenciales }} h presenciales
                    y {{ rtrim(rtrim(number_format($horasTeleCalendario, 2, ',', '.'), '0'), ',') }} de {{ (float) $curso->horas_teleformacion }} h de teleformación;
                    <span class="font-medium text-amber-800">los días de teleformación salen en otro color</span>)
                @elseif ($curso->horas_presenciales)
                    de {{ (float) $curso->horas_presenciales }} h presenciales
                @endif
                @if ($horasDiaMaximas)
                    · máximo {{ $horasDiaMaximas }} h al día
                @endif
                @if ($bloqueado)
                    · curso {{ mb_strtolower($curso->estado()->texto()) }}: calendario solo de consulta
                @endif
            </p>
            <x-calendario.calendario :url="$bloqueado ? null : route('curso.dia.crearCalendario', $curso)" :seleccionable="!$bloqueado" :inicial="\Illuminate\Support\Carbon::parse($curso->fecha_inicio)->toDateString()" :eventos="$eventosCalendario" />
        </x-slot:calendario>

        {{-- Carrito y pedidos de material: solo administrador y coordinador --}}
        @if ($puedePedirMaterial)
            <x-slot:carrito title="Carrito">
                <x-interfaz.panel.tarjeta titulo="Carrito de material">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm text-slate-500">
                            {{ $productos->count() }} {{ $productos->count() === 1 ? 'artículo' : 'artículos' }} sin
                            enviar
                            @if ($carrito['almacen'] && $productos->isNotEmpty())
                                · disponibilidad en {{ $carrito['almacen']->nombre }} del
                                {{ $carrito['desde']->format('d/m') }} al {{ $carrito['hasta']->format('d/m/Y') }}
                            @endif
                        </p>
                        @unless ($bloqueado)
                            <a href="{{ route('curso.logistica.formularioLogistica', $curso) }}" class="...">+ Añadir
                                material</a>
                        @endunless
                    </div>

                    <x-tabla.tabla
                        vacio="El carrito está vacío. Añade el material que necesita el curso y envíalo a logística."
                        :columnas="['Material', ['Cantidad', 'right'], 'Tipo', ['Disponible', 'right'], '']">
                        @foreach ($productos as $linea)
                            @php
                                $libre = $linea->articulo_id ? $carrito['libres'][$linea->articulo_id] ?? null : null;
                                $retornable = $linea->articulo?->retornable?->value === 'SI';
                            @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 text-slate-700">
                                    {{ $linea->articulo?->nombre ?? $linea->producto }}
                                    @unless ($linea->articulo_id)
                                        <p class="text-xs text-amber-700">No es del catálogo: logística lo identificará</p>
                                    @endunless
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-slate-700">{{ $linea->cantidad }}
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">
                                    {{ $linea->articulo_id ? ($retornable ? 'Se devuelve' : 'Se lo quedan') : '—' }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if ($libre === null)
                                        <span class="text-slate-400">—</span>
                                    @else
                                        <span
                                            class="font-semibold {{ $libre >= $linea->cantidad ? 'text-emerald-700' : 'text-red-700' }}">{{ max(0, $libre) }}</span>
                                        @if ($libre < $linea->cantidad)
                                            <p class="text-xs text-red-700">faltan
                                                {{ $linea->cantidad - max(0, $libre) }}</p>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @unless ($bloqueado)
                                        <form method="POST"
                                            action="{{ route('curso.logistica.quitar', [$curso, $linea->id]) }}">
                                            @csrf @method('DELETE')
                                            <button type="submit"
                                                class="text-xs font-semibold text-red-700 hover:underline">Quitar</button>
                                        </form>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </x-tabla.tabla>

                    @if ($productos->isNotEmpty() && !$bloqueado)
                        <form method="POST" action="{{ route('curso.logistica.enviar', $curso) }}"
                            class="mt-5 grid gap-4 rounded-lg border border-stone-200 bg-stone-50 p-4 sm:grid-cols-2 lg:grid-cols-4">
                            @csrf
                            <div>
                                <span class="mb-1 block text-sm font-medium text-slate-700">Para el almacén de:</span>
                                <p
                                    class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900">
                                    {{ $carrito['almacen']?->nombre ?? 'Lo asigna logística' }}
                                </p>

                            </div>
                            <x-formulario.entrada name="fecha_necesaria" label="Se necesita el *" type="date"
                                :value="old('fecha_necesaria', $carrito['desde']?->toDateString())" />
                            <x-formulario.entrada name="fecha_devolucion_prevista" label="Se devuelve el *"
                                type="date" :value="old('fecha_devolucion_prevista', $carrito['hasta']?->toDateString())" />
                            <x-formulario.entrada name="direccion_envio" label="Dirección de envío" maxlength="150"
                                :value="old('direccion_envio', $curso->centro->direccion ?? '')" />
                            <p class="text-xs text-slate-500 sm:col-span-2 lg:col-span-3">
                                Por defecto, las fechas del curso. El material que se devuelve queda reservado para el
                                curso entre esas dos fechas.
                            </p>
                            <div class="flex items-end justify-end">
                                <button type="submit"
                                    class="w-full rounded-lg bg-teal-800 px-4 py-2 text-sm font-medium text-white transition hover:bg-teal-900">
                                    Enviar a logística
                                </button>
                            </div>
                        </form>
                    @endif
                </x-interfaz.panel.tarjeta>
            </x-slot:carrito>

            <x-slot:pedidos title="Pedidos">
                <x-interfaz.panel.tarjeta titulo="Pedidos Logistica">
                    <div class="mb-4 flex items-center justify-between">
                        <p class="text-sm text-slate-500">{{ $peticiones->count() }} pedidos</p>
                    </div>

                    @forelse ($peticiones as $peticion)
                        <div class="mb-6">
                            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-medium text-slate-700">
                                    Pedido #{{ $peticion->id }}
                                    · {{ $peticion->fecha?->format('d/m/Y') ?? '—' }}
                                </p>
                                <span
                                    class="rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                    {{ ucfirst(strtolower(str_replace('_', ' ', $peticion->estado->value))) }}
                                </span>
                            </div>

                            <x-tabla.tabla vacio="Este pedido no tiene productos." :columnas="['Nombre', 'Cantidad']">
                                @foreach ($peticion->peticionProductos as $linea)
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                                            {{ $linea->articulo?->nombre ?? $linea->producto }}</td>
                                        <td class="px-4 py-3 whitespace-nowrap text-slate-700">{{ $linea->cantidad }}
                                        </td>
                                    </tr>
                                @endforeach
                            </x-tabla.tabla>

                            @unless ($bloqueado)
                                <div class="mt-2 flex justify-end">
                                    <a href="{{ route('ticket.indice', $curso) }}" class="...">Abrir Ticket</a>
                                </div>
                            @endunless
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Todavía no hay pedidos.</p>
                    @endforelse
                </x-interfaz.panel.tarjeta>
            </x-slot:pedidos>
        @endif
        <x-slot:empresas title="Empresas y precio">
            @include('curso.partials.empresas')
        </x-slot:empresas>
        @if ($coordinacion)
            <x-slot:fundae
                title="FUNDAE{{ $pendFundae->isNotEmpty() ? ' (' . $pendFundae->count() . ')' : '' }}">
                @include('curso.partials.fundae')
            </x-slot:fundae>
            <x-slot:asistencia title="Asistencia">
                @include('curso.partials.asistencia')
            </x-slot:asistencia>
            <x-slot:cierre title="Cierre y diplomas">
                @include('curso.partials.cierre')
            </x-slot:cierre>
            <x-slot:expediente
                title="Expediente ({{ $coordinacion['progreso'][0] }}/{{ $coordinacion['progreso'][1] }})">
                @include('curso.partials.expediente')
            </x-slot:expediente>
        @endif
    </x-interfaz.layout.pestanas>
</x-interfaz.layout.app>
