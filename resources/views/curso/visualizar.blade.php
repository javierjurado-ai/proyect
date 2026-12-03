<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3/dist/cdn.min.js"></script>
@php
    $formacion = $curso->formacion;
    $presupuesto = $curso->presupuesto;
    $peticionLogistica = $curso->peticionLogistica;
    $modalidad = $curso->modalidad->value ?? $curso->modalidad;

    $peticion = $curso->peticionLogistica;
    $fecha = fn($f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('Y-m-d') : '';
    $horaInicio = $curso->hora_inicio ? substr($curso->hora_inicio, 0, 5) : null;
    $horaFinal = $curso->hora_final ? substr($curso->hora_final, 0, 5) : null;
    $horario = $horaInicio ? $horaInicio . ($horaFinal ? ' – ' . $horaFinal : '') : 'Sin horario';

    // Eventos del calendario: un evento por tramo horario de cada día guardado
    // (cualquier día de la semana, también sábados y domingos)
    $eventosCalendario = $curso->calendario
        ->sortBy('fecha')
        ->flatMap(function ($dia) use ($curso) {
            $fecha = $dia->fecha->toDateString();
            $tramos = collect([[$dia->hora_inicio1, $dia->hora_fin1], [$dia->hora_inicio2, $dia->hora_fin2]])->filter(
                fn($t) => $t[0] && $t[1],
            );

            // Datos que usa la barra de acciones al seleccionar el día
            $datosDia = [
                'dia' => $dia->id,
                'horario' => $tramos->map(fn($t) => substr($t[0], 0, 5) . ' – ' . substr($t[1], 0, 5))->implode(' y '),
                'editar' => route('curso.calendario.edit', [$curso, $dia]),
                'cancelar' => route('curso.calendario.destroy', [$curso, $dia]),
            ];

            return $tramos->map(
                fn($t) => [
                    'title' => substr($t[0], 0, 5) . ' – ' . substr($t[1], 0, 5),
                    'start' => $fecha . 'T' . substr($t[0], 0, 5),
                    'end' => $fecha . 'T' . substr($t[1], 0, 5),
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
        @if ($pendFundae->isNotEmpty())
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

    <x-interfaz.layout.pestanas :inicial="in_array(
        request('pestana'),
        [
            'informacion',
            'alumnos',
            'docentes',
            'calendario',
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
            @if ($coordinacion && !in_array($coordinacion['estado']->value, ['CERRADO', 'CANCELADO'], true))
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

                    // Transiciones disponibles según el estado actual
                    $acciones = match (true) {
                        $estadoActual === 'CANCELADO' => [],
                        $estadoActual === 'CERRADO' => [
                            'reabrir' => [
                                'texto' => 'Reabrir curso',
                                'url' => route('curso.reabrir', $curso),
                                'confirmar' => '¿Reabrir el curso?',
                            ],
                        ],
                        default => [
                            'cerrar' => [
                                'texto' => 'Cerrar curso',
                                'url' => route('curso.cerrar', $curso),
                                'confirmar' => '¿Cerrar el curso?',
                            ],
                            'cancelar' => [
                                'texto' => 'Cancelar curso',
                                'url' => route('curso.cancelar', $curso),
                                'confirmar' =>
                                    '¿Cancelar el curso? Si el inicio ya se comunicó, habrá que comunicar la cancelación a FUNDAE.',
                            ],
                        ],
                    };
                @endphp

                <x-interfaz.panel.tarjeta titulo="Estado del curso">
                    <p class="mb-4 text-sm text-slate-600">
                        Estado actual:
                        <span class="rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                            {{ $curso->estado()->texto() }}
                        </span>
                    </p>

                    @if ($acciones)
                        <form method="POST" x-data="{ accion: '', acciones: @js($acciones) }" :action="accion ? acciones[accion].url : ''"
                            @submit="if (!accion || !confirm(acciones[accion].confirmar)) $event.preventDefault()"
                            class="flex flex-wrap items-end gap-3">
                            @csrf

                            <label class="text-xs text-slate-600">Cambiar estado
                                <select x-model="accion"
                                    class="mt-1 block w-56 rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm">
                                    <option value="">Selecciona una acción…</option>
                                    @foreach ($acciones as $clave => $a)
                                        <option value="{{ $clave }}">{{ $a['texto'] }}</option>
                                    @endforeach
                                </select>
                            </label>

                            {{-- El motivo solo se pide (y se envía) al cancelar --}}
                            <label x-show="accion === 'cancelar'" x-cloak class="flex-1 text-xs text-slate-600">Motivo
                                <input name="motivo_cancelacion" maxlength="200" :required="accion === 'cancelar'"
                                    :disabled="accion !== 'cancelar'"
                                    class="mt-1 w-full rounded-lg border border-stone-300 px-3 py-2 text-sm">
                            </label>

                            <button type="submit" :disabled="!accion"
                                class="rounded-lg bg-teal-800 px-4 py-2 text-sm font-medium text-white transition hover:bg-teal-900 disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-400">
                                Aplicar
                            </button>
                        </form>
                    @else
                        <p class="text-sm text-slate-500">El curso está cancelado y no admite más cambios de estado.
                        </p>
                    @endif
                </x-interfaz.panel.tarjeta>
            @endif
        </x-slot:informacion>

        {{-- Alumnos y docentes: datos personales, solo para administrador y coordinador --}}
        @if ($puedeVerPersonas)
            <x-slot:alumnos title="Alumnos">
                <x-interfaz.panel.tarjeta titulo="Alumnos matriculados">
                    <div class="mb-4 flex items-center justify-between">
                        <p class="text-sm text-slate-500">
                            {{ $curso->plazasOcupadas() }}
                            @if ($curso->plazasMaximas() !== null)
                                / {{ $curso->plazasMaximas() }}
                            @endif
                            registrados
                        </p>

                        @if ($curso->puedeAgregarAlumnos())
                            <a href="{{ route('curso.alumno.create', $curso) }}"
                                class="inline-flex items-center rounded-lg bg-teal-800 px-4 py-2 text-sm font-medium text-white transition hover:bg-teal-900">
                                + Nuevo alumno
                            </a>
                        @else
                            <span title="{{ $curso->motivoSinAlumnos() }}"
                                class="inline-flex cursor-not-allowed items-center rounded-lg bg-slate-200 px-4 py-2 text-sm font-medium text-slate-400">
                                + Nuevo alumno
                            </span>
                        @endif
                    </div>

                    @if ($motivo = $curso->motivoSinAlumnos())
                        <p class="mb-4 text-sm text-amber-700">{{ $motivo }}</p>
                    @endif

                    @unless ($curso->presupuesto_id)
                        <p class="mb-4 text-sm text-amber-700">
                            Asigna un presupuesto al curso para poder agregar alumnos.
                        </p>
                    @endunless

                    <x-tabla.tabla vacio="Todavía no hay alumnos matriculados en este curso." :columnas="[
                        'Nombre',
                        'DNI / NIE',
                        'Email',
                        'Teléfono',
                        'Nacimiento',
                        'Nacionalidad',
                        ['LOPD', 'center'],
                        ['Acciones', 'center'],
                    ]">

                        @foreach ($curso->alumnos as $cursoAlumno)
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
                                <td class="px-4 py-3 whitespace-nowrap text-slate-700">{{ $alumno?->telefono ?? '—' }}
                                </td>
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
                                    <div class="inline-flex items-center gap-2">
                                        <x-tabla.boton-eliminar :action="route('curso.alumno.destroy', [$curso->id, $cursoAlumno->id])" />
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </x-tabla.tabla>
                </x-interfaz.panel.tarjeta>
            </x-slot:alumnos>
            <x-slot:docentes title="Docentes">
                <x-interfaz.panel.tarjeta titulo="Docentes trabajando">
                    <div class="mb-4 flex items-center justify-between">
                        <p class="text-sm text-slate-500">{{ $curso->docentes->count() }} registrados</p>
                        <a href="{{ route('curso.docente.create', $curso) }}"
                            class="inline-flex items-center rounded-lg bg-teal-800 px-4 py-2 text-sm font-medium text-white transition hover:bg-teal-900">
                            + Nuevo docente
                        </a>
                    </div>

                    <x-tabla.tabla vacio="Todavía no hay docentes en este curso." :columnas="[
                        'Nombre',
                        'DNI / NIE',
                        'Email',
                        'Teléfono',
                        'Nacimiento',
                        'Nacionalidad',
                        ['LOPD', 'center'],
                        ['Acciones', 'center'],
                    ]">

                        @foreach ($curso->docentes as $cursoDocente)
                            @php
                                $docente = $cursoDocente->persona;
                                $lopd = $docente?->LOPD?->value ?? ($docente?->LOPD ?? 'NO');
                            @endphp

                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-medium text-slate-800">
                                    {{ $docente ? $docente->nombre . ' ' . $docente->primer_apellido . ' ' . $docente->segundo_apellido : '—' }}
                                </td>
                                <td class="px-4 py-3 font-mono text-slate-700">
                                    {{ $docente?->DNI ?? ($docente?->NIE ?? '—') }}
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ $docente?->email ?? '—' }}</td>
                                <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                                    {{ $docente?->telefono ?? '—' }}
                                </td>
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
                                    <div class="inline-flex items-center gap-2">
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </x-tabla.tabla>
                </x-interfaz.panel.tarjeta>
            </x-slot:docentes>
        @endif

        <x-slot:calendario title="Calendario">
            <x-calendario.calendario :url="route('curso.dia.create', $curso)" :inicial="\Illuminate\Support\Carbon::parse($curso->fecha_inicio)->toDateString()" :eventos="$eventosCalendario" />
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
                        <a href="{{ route('curso.logistica.store', $curso) }}"
                            class="inline-flex items-center rounded-lg bg-teal-800 px-4 py-2 text-sm font-medium text-white transition hover:bg-teal-900">
                            + Añadir material
                        </a>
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
                                    <form method="POST"
                                        action="{{ route('curso.logistica.quitar', [$curso, $linea->id]) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit"
                                            class="text-xs font-semibold text-red-700 hover:underline">Quitar</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </x-tabla.tabla>

                    @if ($productos->isNotEmpty())
                        <form method="POST" action="{{ route('curso.logistica.enviar', $curso) }}"
                            class="mt-5 grid gap-4 rounded-lg border border-stone-200 bg-stone-50 p-4 sm:grid-cols-2 lg:grid-cols-4">
                            @csrf
                            <div>
                                <label for="almacen_id" class="mb-1 block text-sm font-medium text-slate-700">Sale del
                                    almacén *</label>
                                <select id="almacen_id" name="almacen_id"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                    @foreach ($carrito['almacenes'] as $id => $nombreAlmacen)
                                        <option value="{{ $id }}" @selected((string) old('almacen_id', $carrito['almacen']?->id) === (string) $id)>
                                            {{ $nombreAlmacen }}</option>
                                    @endforeach
                                </select>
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

                            <div class="mt-2 flex justify-end">
                                <a href="{{ route('ticket.index', $curso) }}"
                                    class="inline-flex items-center rounded-md bg-teal-800 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-teal-900">
                                    Abrir Ticket
                                </a>
                            </div>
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
