{{-- Cierre del grupo, diplomas y cuestionarios de calidad --}}
@php
    $estadoC = $coordinacion['estado'];
    $as = $coordinacion['asistencia'];
    $minimo = (int) config('fundae.asistencia_minima', 75);
    $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    $limiteDiploma = $curso->fecha_fin?->copy()->addDays((int) config('fundae.dias_entregar_diploma', 60));
@endphp

@if ($estadoC->value === 'CANCELADO')
    <x-interfaz.panel.tarjeta titulo="Curso cancelado">
        <p class="text-sm text-slate-600">Un curso cancelado no se cierra ni tiene diplomas.</p>
    </x-interfaz.panel.tarjeta>
@elseif (in_array($estadoC->value, ['NO_INICIADO', 'EN_PROCESO'], true))
    <x-interfaz.panel.tarjeta titulo="Cierre del grupo">
        <p class="text-sm text-slate-600">
            El grupo se cierra cuando termina el curso ({{ $curso->fecha_fin?->format('d/m/Y') }}). Entonces se marca quién finaliza
            (el {{ $minimo }} % de asistencia o más), se genera la comunicación de finalización y se imprimen los diplomas.
        </p>
        @if ($as['alumnos']->isNotEmpty())
            <p class="mt-3 text-sm">Hoy, {{ $as['alumnos']->where('llega', true)->count() }} de {{ $as['alumnos']->count() }} alumnos llegan al {{ $minimo }} %.</p>
        @endif
    </x-interfaz.panel.tarjeta>
@elseif ($estadoC->value === 'FINALIZADO' && ! $curso->estaCerrado())
    <x-interfaz.panel.tarjeta titulo="Cerrar el grupo">
        @if ($as['sin_lista']->isNotEmpty())
            <p class="mb-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Antes de cerrar, pasa lista de las {{ $as['sin_lista']->count() }} sesiones que faltan (pestaña Asistencia): cuentan como ausencias.
            </p>
        @endif
        @if ($as['alumnos']->isEmpty())
            <p class="text-sm text-slate-500">El curso no tiene alumnos.</p>
        @else
            <form method="POST" action="{{ route('curso.cerrar', $curso) }}" onsubmit="return confirm('¿Cerrar el grupo? Se fija quién finaliza y se genera la comunicación de finalización.')">
                @csrf
                <p class="mb-3 text-sm text-slate-600">Se propone «Finaliza» para quien llega al {{ $minimo }} %. Puedes corregirlo (por ejemplo, con un justificante de una falta presencial){{ $curso->tieneTeleformacion() ? '; la parte en línea no admite justificantes: sin el ' . $minimo . ' % de actividades y de conexión no puede finalizar' : '' }}. «Apto» decide si recibe diploma (evaluación superada) o certificado de asistencia.</p>
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-stone-200 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <th class="px-2 py-2">Alumno</th>
                            <th class="px-2 py-2 text-right">Asistencia</th>
                            <th class="px-2 py-2">Finaliza</th>
                            <th class="px-2 py-2">Evaluación</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($as['alumnos'] as $id => $fila)
                            <tr>
                                <td class="px-2 py-2">{{ $fila['alumno']->persona?->primer_apellido }} {{ $fila['alumno']->persona?->segundo_apellido }}, {{ $fila['alumno']->persona?->nombre }}</td>
                                <td class="px-2 py-2 text-right font-semibold {{ $fila['llega'] ? 'text-emerald-700' : 'text-red-700' }}">
                                    {{ $num($fila['porcentaje']) }} %
                                    @if (! $fila['llega'])
                                        <span class="block text-xs font-normal">
                                            @if (! $fila['presencial_ok'])presencial {{ $num($fila['presencial']) }} %@endif
                                            @if (! $fila['tele']['ok']){{ ! $fila['presencial_ok'] ? ' · ' : '' }}{{ $fila['tele']['sin_dato'] ? 'en línea sin datos' : 'en línea por debajo del ' . $minimo . ' %' }}@endif
                                        </span>
                                    @endif
                                </td>
                                <td class="px-2 py-2">
                                    <select name="finalizado[{{ $id }}]" class="rounded-lg border border-stone-300 px-2 py-1 text-sm">
                                        <option value="SI" @selected($fila['llega'])>Sí</option>
                                        <option value="NO" @selected(! $fila['llega'])>No</option>
                                    </select>
                                </td>
                                <td class="px-2 py-2">
                                    <select name="apto[{{ $id }}]" class="rounded-lg border border-stone-300 px-2 py-1 text-sm">
                                        <option value="SI">Apto (diploma)</option>
                                        <option value="NO">No apto (certificado de asistencia)</option>
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <button class="mt-4 rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">Cerrar el grupo</button>
            </form>
        @endif
    </x-interfaz.panel.tarjeta>
@else
    {{-- Cerrado --}}
    @php
        $alumnosCurso = $curso->alumnos->sortBy(fn ($a) => mb_strtolower($a->persona?->primer_apellido . ' ' . $a->persona?->nombre));
        $finalizan = $alumnosCurso->where('finalizado', 'SI');
    @endphp
    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-interfaz.panel.metrica titulo="Finalizan" :valor="$finalizan->count() . ' de ' . $alumnosCurso->count()" :detalle="'Cerrado el ' . $curso->cerrado_at->format('d/m/Y')" />
        <x-interfaz.panel.metrica titulo="Diplomas entregados" :valor="$finalizan->whereNotNull('diploma_entregado')->count() . ' de ' . $finalizan->count()"
            :detalle="$limiteDiploma ? 'Como tarde el ' . $limiteDiploma->format('d/m/Y') : null"
            :tono="$finalizan->whereNull('diploma_entregado')->isNotEmpty() && $limiteDiploma?->lt(today()) ? 'aviso' : 'normal'" />
        <x-interfaz.panel.metrica titulo="Cuestionarios recibidos" :valor="$finalizan->whereNotNull('cuestionario_recibido')->count() . ' de ' . $finalizan->count()" />
        <div class="flex flex-col justify-center gap-2 rounded-xl border border-stone-200 bg-white p-5">
            @if ($finalizan->isNotEmpty())
                <a href="{{ route('curso.diplomas', $curso) }}" target="_blank" class="rounded-lg bg-marca-800 px-4 py-2 text-center text-sm font-semibold text-white hover:bg-marca-900">Imprimir todos los diplomas</a>
            @endif
            @if ($coordinacion['esAdmin'])
                <form method="POST" action="{{ route('curso.reabrir', $curso) }}" onsubmit="return confirm('¿Reabrir el grupo?')">
                    @csrf
                    <button class="w-full rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-50">Reabrir el grupo</button>
                </form>
            @endif
        </div>
    </div>

    <x-interfaz.panel.tarjeta titulo="Diplomas y cuestionarios de calidad">
        <p class="mb-3 text-sm text-slate-500">
            El cuestionario de calidad de FUNDAE se entrega a todos los que finalizan y se guarda el que devuelven.
            Lo que marques hoy se guarda con la fecha de hoy. Sube los cuestionarios escaneados en la pestaña Expediente.
        </p>
        <form method="POST" action="{{ route('curso.seguimiento', $curso) }}">
            @csrf
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-stone-200 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <th class="px-2 py-2">Alumno</th>
                        <th class="px-2 py-2">Resultado</th>
                        <th class="px-2 py-2 text-center">Diploma entregado</th>
                        <th class="px-2 py-2 text-center">Cuestionario entregado</th>
                        <th class="px-2 py-2 text-center">Cuestionario recibido</th>
                        <th class="px-2 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    @foreach ($alumnosCurso as $a)
                        <tr class="{{ $a->finalizado === 'SI' ? '' : 'text-slate-400' }}">
                            <td class="px-2 py-2">{{ $a->persona?->primer_apellido }} {{ $a->persona?->segundo_apellido }}, {{ $a->persona?->nombre }}</td>
                            <td class="px-2 py-2">
                                @if ($a->finalizado === 'SI')
                                    <x-interfaz.panel.etiqueta :color="$a->apto === 'NO' ? 'azul' : 'verde'">{{ $a->apto === 'NO' ? 'Certificado de asistencia' : 'Diploma' }}</x-interfaz.panel.etiqueta>
                                @else
                                    No finaliza
                                @endif
                            </td>
                            @foreach (['diploma' => 'diploma_entregado', 'entregado' => 'cuestionario_entregado', 'recibido' => 'cuestionario_recibido'] as $clave => $campoFecha)
                                <td class="px-2 py-2 text-center">
                                    @if ($a->finalizado === 'SI')
                                        <label class="inline-flex items-center gap-1">
                                            <input type="checkbox" name="{{ $clave }}[{{ $a->id }}]" value="1" @checked($a->$campoFecha) class="h-4 w-4">
                                            <span class="text-xs text-slate-500">{{ $a->$campoFecha?->format('d/m') }}</span>
                                        </label>
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-2 py-2 text-right">
                                @if ($a->finalizado === 'SI')
                                    <a href="{{ route('curso.diplomas', [$curso, 'alumno' => $a->id]) }}" target="_blank" class="text-xs font-semibold text-marca-800 hover:underline">Imprimir</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($finalizan->isNotEmpty())
                <button class="mt-4 rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">Guardar</button>
            @endif
        </form>
    </x-interfaz.panel.tarjeta>
@endif
