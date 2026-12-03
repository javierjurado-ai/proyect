{{-- Datos de la plataforma por alumno: % de actividades y horas de conexión (teleformación y parte en línea de la mixta) --}}
@php
    $soloTele = ($curso->modalidad?->value ?? '') === 'TELEFORMACION';
    $terminadoTele = $curso->fecha_fin && $curso->fecha_fin->lt(today());
@endphp
@if ($as['horasTele'] > 0)
    @if ($as['alumnos']->isEmpty())
        <x-interfaz.panel.tarjeta titulo="Asistencia en teleformación" :class="$claseTele">
            <p class="text-sm text-slate-500">No hay alumnos.</p>
        </x-interfaz.panel.tarjeta>
    @else
            <x-interfaz.panel.tarjeta titulo="{{ $soloTele ? 'Asistencia en teleformación' : 'Parte en línea' }}" :class="$claseTele">
                <p class="mb-3 text-xs text-slate-500">
                    @if ($terminadoTele)Curso terminado: estos datos deciden quién finaliza.@else Puedes ir actualizándolos mientras dura el curso.@endif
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
                                <th class="py-2 pl-3 text-right">Resultado</th>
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
                                    <td class="py-2 pl-3 text-right whitespace-nowrap">
                                        @if ($t['sin_dato'])
                                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Sin datos</span>
                                        @elseif ($t['ok'])
                                            <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Llega · {{ $num($t['cumplido']) }} %</span>
                                        @else
                                            <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">No llega · {{ $num($t['cumplido']) }} %</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($editable)
                        <button class="mt-3 rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">Guardar datos de teleformación</button>
                    @endif
                </form>
                @if (! $soloTele)
                <p class="mt-3 text-xs text-slate-500">Sube el informe de conexiones que da la plataforma en la pestaña Expediente (tipo «Registro de conexiones»).</p>
                @endif
            </x-interfaz.panel.tarjeta>
    @endif
@endif
