{{-- Asistencia: lista por sesión, porcentaje por alumno (mínimo 75 %) y hojas de firmas --}}
@php
    $as = $coordinacion['asistencia'];
    $sesion = $coordinacion['sesion'];
    $modalidadCurso = $curso->modalidad?->value ?? 'PRESENCIAL';
    $minimo = (int) config('fundae.asistencia_minima', 75);
    $registros = $sesion ? ($as['registros'][$sesion->id] ?? collect()) : collect();
    $yaLista = $sesion && $as['conLista']->contains($sesion->id);
    $editable = ! $curso->estaCerrado() && $coordinacion['estado']->value !== 'CANCELADO';
    $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
@endphp

@if ($as['sin_lista']->isNotEmpty())
    <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Hay {{ $as['sin_lista']->count() }} {{ $as['sin_lista']->count() === 1 ? 'sesión pasada' : 'sesiones pasadas' }} sin pasar lista:
        @foreach ($as['sin_lista']->take(8) as $s)
            <a href="{{ route('curso.visualizar', [$curso, 'pestana' => 'asistencia', 'sesion' => $s->id]) }}" class="font-semibold underline">{{ $s->fecha->format('d/m') }}</a>{{ $loop->last ? '' : ',' }}
        @endforeach
    </div>
@endif

<div class="grid grid-cols-1 gap-6 xl:grid-cols-5">
    {{-- Resumen por alumno --}}
    <div class="xl:col-span-2">
        <x-interfaz.panel.tarjeta titulo="Asistencia por alumno">
            <p class="mb-3 text-xs text-slate-500">
                Curso de {{ $num($as['total']) }} h{{ $as['horasPres'] && $as['horasTele'] ? ' (' . $num($as['horasPres']) . ' presenciales + ' . $num($as['horasTele']) . ' en línea)' : '' }}.
                Para finalizar hace falta el {{ $minimo }} %.
            </p>
            @if ($as['alumnos']->isEmpty())
                <p class="text-sm text-slate-500">No hay alumnos.</p>
            @else
                @php
                    $terminado = $curso->fecha_fin && $curso->fecha_fin->lt(today());
                    $colores = ['ok' => ['text-emerald-700', 'bg-emerald-600'], 'riesgo' => ['text-amber-700', 'bg-amber-500'], 'imposible' => ['text-red-700', 'bg-red-500']];
                @endphp
                <p class="mb-3 text-xs text-slate-500">
                    {{ $terminado ? 'Porcentaje sobre el total del curso.' : 'Porcentaje sobre lo impartido hasta hoy (' . $num($as['pasadas'] + $as['horasTele']) . ' h). En rojo, quien ya no llega al ' . $minimo . ' % aunque venga a todo lo que queda.' }}
                </p>
                <ul class="space-y-3 text-sm">
                    @foreach ($as['alumnos'] as $fila)
                        @php
                            $situ = $terminado ? ($fila['llega'] ? 'ok' : 'imposible') : $fila['situacion'];
                            $mostrar = $terminado ? $fila['porcentaje'] : ($fila['hasta_hoy'] ?? $fila['porcentaje']);
                            [$cText, $cBarra] = $colores[$situ];
                        @endphp
                        <li>
                            <div class="flex justify-between gap-2">
                                <span>{{ $fila['alumno']->persona?->primer_apellido }} {{ $fila['alumno']->persona?->segundo_apellido }}, {{ $fila['alumno']->persona?->nombre }}</span>
                                <span class="font-semibold {{ $cText }}">{{ $num($mostrar) }} %</span>
                            </div>
                            <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-stone-200">
                                <div class="h-full rounded-full {{ $cBarra }}" style="width: {{ min(100, $mostrar) }}%"></div>
                            </div>
                            <p class="text-xs text-slate-500">
                                @if ($as['horasPres']){{ $num($fila['horas']) }} h presenciales{{ $fila['presencial'] !== null && $as['horasTele'] ? ' (' . $num($fila['presencial']) . ' %)' : '' }}@endif
                                @if ($as['horasTele'])
                                    @php $t = $fila['tele']; @endphp
                                    {{ $as['horasPres'] ? ' · ' : '' }}en línea:
                                    @if ($t['sin_dato'])
                                        <span class="text-amber-700">sin datos de la plataforma</span>
                                    @else
                                        <span class="{{ $t['ok'] ? '' : 'text-red-700' }}">{{ $num($t['actividades']) }} % actividades, {{ $num($t['conexion']) }} h conectado</span>
                                    @endif
                                @endif
                                @if (! $terminado && $situ !== 'ok') · como mucho llegará al {{ $num($fila['maximo']) }} % @endif
                            </p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-interfaz.panel.tarjeta>

        @if ($as['horasTele'] > 0 && $as['alumnos']->isNotEmpty())
            <x-interfaz.panel.tarjeta titulo="Teleformación" class="mt-6">
                <p class="mb-3 text-xs text-slate-500">
                    Datos del informe de la plataforma. Para finalizar la parte en línea hacen falta <strong>las dos cosas</strong>:
                    el {{ $minimo }} % de las actividades y al menos {{ $num($as['horasTele'] * $minimo / 100) }} h de conexión
                    ({{ $minimo }} % de {{ $num($as['horasTele']) }} h).{{ $as['horasPres'] ? ' La parte presencial tiene que llegar también al ' . $minimo . ' % por su lado.' : '' }}
                </p>
                <form method="POST" action="{{ route('curso.asistencia.teleformacion', $curso) }}">
                    @csrf
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-stone-200 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <th class="py-2 pr-2">Alumno</th>
                                <th class="px-1 py-2 text-right">Actividades</th>
                                <th class="px-1 py-2 text-right">Conexión</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            @foreach ($as['alumnos'] as $id => $fila)
                                @php
                                    $t = $fila['tele'];
                                    $rojoAct = $t['actividades'] !== null && $t['actividades'] < $minimo;
                                    $rojoCon = $t['conexion'] !== null && $t['conexion'] < $t['conexion_minima'];
                                @endphp
                                <tr>
                                    <td class="py-2 pr-2">{{ $fila['alumno']->persona?->nombre }} {{ $fila['alumno']->persona?->primer_apellido }}</td>
                                    <td class="px-1 py-2 text-right whitespace-nowrap">
                                        <input type="number" name="actividades[{{ $id }}]" min="0" max="100" step="0.1" value="{{ $t['actividades'] !== null ? $t['actividades'] : '' }}"
                                               class="w-20 rounded-lg border px-2 py-1 text-right text-sm {{ $rojoAct ? 'border-red-400 text-red-700' : 'border-stone-300' }}" @disabled(! $editable)> %
                                    </td>
                                    <td class="px-1 py-2 text-right whitespace-nowrap">
                                        <input type="number" name="conexion[{{ $id }}]" min="0" step="0.25" value="{{ $t['conexion'] !== null ? $t['conexion'] : '' }}"
                                               class="w-20 rounded-lg border px-2 py-1 text-right text-sm {{ $rojoCon ? 'border-red-400 text-red-700' : 'border-stone-300' }}" @disabled(! $editable)> h
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($editable)
                        <button class="mt-3 rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">Guardar datos de teleformación</button>
                    @endif
                </form>
                <p class="mt-3 text-xs text-slate-500">Sube el informe de conexiones que da la plataforma en la pestaña Expediente (tipo «Registro de conexiones»).</p>
            </x-interfaz.panel.tarjeta>
        @endif

        @include('curso.partials.plataforma')
    </div>

    {{-- Lista de una sesión --}}
    <div class="xl:col-span-3">
        @if ($modalidadCurso === 'TELEFORMACION')
            {{-- En teleformación no hay sesiones presenciales: ni lista ni hojas de firmas --}}
            <x-interfaz.panel.tarjeta titulo="Asistencia en teleformación">
                <div class="space-y-2 text-sm text-slate-600">
                    <p>En teleformación no se pasa lista ni hay hojas de firmas: la asistencia sale de la plataforma.</p>
                    <ul class="list-disc space-y-1 pl-5">
                        <li>Apunta el % de actividades y las horas de conexión de cada alumno en la tarjeta «Teleformación».</li>
                        <li>Sube el informe de conexiones de la plataforma en la pestaña Expediente (tipo «Registro de conexiones»).</li>
                        <li>Guarda el acceso a la plataforma para los controles de FUNDAE.</li>
                    </ul>
                </div>
            </x-interfaz.panel.tarjeta>
        @else
        <x-interfaz.panel.tarjeta titulo="Pasar lista">
            @if ($as['sesiones']->isEmpty())
                <p class="text-sm text-slate-500">El curso no tiene sesiones en el calendario.</p>
            @else
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <form method="GET" action="{{ route('curso.visualizar', $curso) }}" class="flex items-center gap-2">
                        <input type="hidden" name="pestana" value="asistencia">
                        <select name="sesion" onchange="this.form.submit()" class="rounded-lg border border-stone-300 px-3 py-2 text-sm">
                            @foreach ($as['sesiones'] as $s)
                                <option value="{{ $s->id }}" @selected($sesion?->id === $s->id)>
                                    {{ $s->fecha->locale('es')->isoFormat('ddd D/MM/YYYY') }} · {{ $s->horario() }}{{ $as['conLista']->contains($s->id) ? ' ✓' : ($s->fecha->lte(today()) ? ' · sin lista' : '') }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                    <div class="flex flex-wrap gap-2 text-sm">
                        <a href="{{ route('curso.firmas.hoja', [$curso, 'dia' => $sesion->id]) }}" target="_blank" class="rounded-lg border border-stone-300 bg-white px-3 py-2 font-semibold text-slate-700 hover:bg-stone-50">Hoja de firmas</a>
                        <a href="{{ route('curso.firmas.hoja', [$curso, 'dia' => 'todas']) }}" target="_blank" class="rounded-lg border border-stone-300 bg-white px-3 py-2 font-semibold text-slate-700 hover:bg-stone-50">Todas las hojas</a>
                    </div>
                </div>

                @if ($sesion->fecha->gt(today()))
                    <p class="rounded-lg bg-stone-50 px-4 py-3 text-sm text-slate-600">Esta sesión es el {{ $sesion->fecha->format('d/m/Y') }}: la lista se pasa ese día. Puedes imprimir ya la hoja de firmas.</p>
                @else
                    <form method="POST" action="{{ route('curso.asistencia.guardar', [$curso, $sesion->id]) }}">
                        @csrf
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="border-b border-stone-200 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    <th class="px-2 py-2">Alumno</th>
                                    <th class="px-2 py-2 text-center">Asiste</th>
                                    <th class="px-2 py-2">Horas ({{ $num($as['horasSesion'][$sesion->id] ?? 0) }})</th>
                                    <th class="px-2 py-2">Observaciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-100">
                                @foreach ($as['alumnos'] as $id => $fila)
                                    @php $r = $registros[$id] ?? null; @endphp
                                    <tr>
                                        <td class="px-2 py-2">{{ $fila['alumno']->persona?->primer_apellido }} {{ $fila['alumno']->persona?->segundo_apellido }}, {{ $fila['alumno']->persona?->nombre }}</td>
                                        <td class="px-2 py-2 text-center">
                                            <input type="checkbox" name="asistencia[{{ $id }}][asiste]" value="1" @checked($r ? $r->asiste : ! $yaLista) @disabled(! $editable) class="h-4 w-4">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" name="asistencia[{{ $id }}][horas]" min="0" max="24" step="0.25" value="{{ $r?->horas !== null ? (float) $r->horas : '' }}"
                                                   placeholder="Toda" class="w-20 rounded-lg border border-stone-300 px-2 py-1 text-sm" @disabled(! $editable)>
                                        </td>
                                        <td class="px-2 py-2">
                                            <input name="asistencia[{{ $id }}][observaciones]" maxlength="200" value="{{ $r?->observaciones }}" placeholder="Llegó tarde, justificante…"
                                                   class="w-full rounded-lg border border-stone-300 px-2 py-1 text-sm" @disabled(! $editable)>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if ($editable && $as['alumnos']->isNotEmpty())
                            <div class="mt-3 flex items-center justify-between gap-2">
                                <p class="text-xs text-slate-500">Deja «Horas» vacío si estuvo toda la sesión.</p>
                                <button class="rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">{{ $yaLista ? 'Guardar cambios' : 'Guardar asistencia' }}</button>
                            </div>
                        @endif
                    </form>

                    <div class="mt-5 border-t border-stone-200 pt-4 text-sm">
                        @if ($sesion->firmas_documento)
                            <p>Hoja firmada guardada · <a href="{{ route('curso.firmas.ver', [$curso, $sesion->id]) }}" target="_blank" class="font-semibold text-marca-800 hover:underline">Ver</a></p>
                        @endif
                        <form method="POST" action="{{ route('curso.firmas.subir', [$curso, $sesion->id]) }}" enctype="multipart/form-data" class="mt-2 flex flex-wrap items-center gap-2">
                            @csrf
                            <span class="text-slate-600">{{ $sesion->firmas_documento ? 'Cambiar' : 'Subir' }} la hoja firmada (PDF o foto):</span>
                            <input type="file" name="firmas" accept=".pdf,.jpg,.jpeg,.png" required class="text-sm">
                            <button class="rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-50">Subir</button>
                        </form>
                    </div>
                @endif
            @endif
        </x-interfaz.panel.tarjeta>
        @endif
    </div>
</div>
