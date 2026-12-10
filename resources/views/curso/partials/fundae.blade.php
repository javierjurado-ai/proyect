{{-- Comunicaciones del grupo a FUNDAE: se generan solas; aquí se marcan como enviadas --}}
@php
    $comunicaciones = $coordinacion['comunicaciones'];
    $incompletos = $coordinacion['incompletos'];
    $campo = 'w-full rounded-lg border border-stone-300 px-3 py-2 text-sm';
@endphp

<div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
    <div class="space-y-6 xl:col-span-2">
        <x-interfaz.panel.tarjeta titulo="Comunicaciones a FUNDAE">
            <p class="mb-4 text-sm text-slate-500">
                Se crean solas: el inicio al crear el curso (como mínimo 2 días naturales antes de empezar), una
                modificación
                si cambias fechas, horario, aula o sesiones después de comunicar el inicio, la cancelación y la
                finalización al cerrar el grupo.
                Hazlas en la aplicación de FUNDAE y márcalas aquí con su justificante.
            </p>

            @forelse ($comunicaciones as $c)
                @php [$texto, $color] = $c->situacion(); @endphp
                <article
                    class="mb-3 rounded-lg border {{ $c->enviada() ? 'border-stone-200' : ($color === 'rojo' ? 'border-red-300 bg-red-50/40' : 'border-amber-200 bg-amber-50/40') }} p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-semibold text-slate-900">{{ $c->tipoTexto() }}</p>
                        <div class="flex items-center gap-2">
                            <x-interfaz.panel.etiqueta :color="$color">{{ $texto }}</x-interfaz.panel.etiqueta>
                            @if ($c->justificante)
                                <a href="{{ route('curso.fundae.justificante', [$curso, $c]) }}" target="_blank"
                                    class="text-xs font-semibold text-marca-800 hover:underline">Justificante</a>
                            @endif
                        </div>
                    </div>
                    @if ($c->fecha_limite && !$c->enviada())
                        <p class="text-xs text-slate-500">Fecha límite: {{ $c->fecha_limite->format('d/m/Y') }}</p>
                    @endif
                    @if ($c->detalle)
                        <p class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ $c->detalle }}</p>
                    @endif
                    @if ($c->enviada() && $c->persona)
                        <p class="mt-1 text-xs text-slate-500">Marcada por {{ $c->persona->nombre }}
                            {{ $c->persona->primer_apellido }}</p>
                    @endif
                    @unless ($bloqueado)
                        @if (!$c->enviada())
                            <form method="POST" action="{{ route('curso.fundae.enviar', [$curso, $c]) }}"
                                enctype="multipart/form-data"
                                class="mt-3 flex flex-wrap items-end gap-2 border-t border-stone-200 pt-3">
                                @csrf @method('PATCH')
                                <label class="text-xs text-slate-600">Enviada el
                                    <input type="date" name="fecha_envio" value="{{ today()->toDateString() }}"
                                        max="{{ today()->toDateString() }}" required class="{{ $campo }}">
                                </label>
                                <label class="flex-1 text-xs text-slate-600">Justificante de FUNDAE (PDF)
                                    <input type="file" name="justificante" accept=".pdf,.jpg,.jpeg,.png"
                                        class="block w-full text-sm">
                                </label>
                                <button
                                    class="rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">Marcar
                                    como enviada</button>
                            </form>
                            @if ($c->tipo?->value === 'MODIFICACION')
                                <form method="POST" action="{{ route('curso.fundae.borrar', [$curso, $c]) }}"
                                    class="mt-2 text-right"
                                    onsubmit="return confirm('¿Borrar esta modificación? Hazlo solo si el cambio no hay que comunicarlo.')">
                                    @csrf @method('DELETE')
                                    <button class="text-xs font-semibold text-red-700 hover:underline">No hay que
                                        comunicarla</button>
                                </form>
                            @endif
                        @elseif (!$c->justificante)
                            <form method="POST" action="{{ route('curso.fundae.enviar', [$curso, $c]) }}"
                                enctype="multipart/form-data" class="mt-2 flex flex-wrap items-end gap-2">
                                @csrf @method('PATCH')
                                <input type="hidden" name="fecha_envio" value="{{ $c->fecha_envio->toDateString() }}">
                                <input type="file" name="justificante" accept=".pdf,.jpg,.jpeg,.png" required
                                    class="text-sm">
                                <button
                                    class="rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-50">Subir
                                    justificante</button>
                            </form>
                        @endif
                    @endunless
                </article>
            @empty
                <p class="text-sm text-slate-500">Este curso no tiene comunicaciones.</p>
            @endforelse
        </x-interfaz.panel.tarjeta>

        @include('curso.partials.xml-fundae')

        @if (!$curso->estaCerrado() && $coordinacion['estado']->value !== 'CANCELADO')
            @unless ($bloqueado)
                <details class="rounded-xl border border-stone-200 bg-white p-5">
                    <summary class="cursor-pointer text-sm font-semibold text-marca-800">Añadir una comunicación a mano
                    </summary>
                    <p class="mt-2 text-xs text-slate-500">Para cambios que no se detectan solos, como un cambio de docente
                        o de participantes.</p>
                    <form method="POST" action="{{ route('curso.fundae.nueva', $curso) }}"
                        class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-3">
                        @csrf
                        <select name="tipo" class="{{ $campo }}">
                            <option value="MODIFICACION">Modificación</option>
                            <option value="INICIO">Inicio</option>
                        </select>
                        <input type="date" name="fecha_limite" value="{{ today()->toDateString() }}" required
                            class="{{ $campo }}">
                        <input name="detalle" required maxlength="500" placeholder="Qué hay que comunicar"
                            class="{{ $campo }}">
                        <div><button
                                class="rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">Añadir</button>
                        </div>
                    </form>
                </details>
            @endunless
        @endif
    </div>

    <x-interfaz.panel.tarjeta titulo="Datos de los participantes">
        @php
            $A = \App\Models\CursoAlumno::class;
            $editable = fn($faltan) => array_intersect(
                [$A::FALTA_CCC, $A::FALTA_CCC_ALTA, $A::FALTA_HORAS, $A::FALTA_AREA],
                $faltan,
            );
            $sel = 'mt-1 w-full rounded-lg border border-stone-300 px-2 py-1.5 text-xs';
        @endphp
        @if ($curso->alumnos->isEmpty())
            <p class="text-sm text-slate-500">No hay alumnos matriculados.</p>
        @elseif ($incompletos->isEmpty())
            <p class="text-sm text-emerald-700">Los {{ $curso->alumnos->count() }} alumnos tienen todos los datos que
                pide FUNDAE.</p>
        @else
            <p class="mb-3 text-sm text-amber-800">Antes de comunicar, completa los datos de
                {{ $incompletos->count() }} {{ $incompletos->count() === 1 ? 'alumno' : 'alumnos' }}:</p>
            @unless ($bloqueado)
                <form method="POST" action="{{ route('curso.alumnos.datos', $curso) }}">
                @endunless
                @csrf
                <ul class="space-y-4 text-sm">
                    @foreach ($incompletos as $a)
                        @php
                            $faltan = $a->datosQueFaltan();
                            $cuentas = $a->empresa?->ccc?->where('activo', true) ?? collect();
                        @endphp
                        <li class="border-b border-stone-100 pb-3 last:border-0">
                            <a href="{{ route('alumno.visualizar', $a->persona_id) }}"
                                class="font-semibold text-marca-800 hover:underline">
                                {{ $a->persona?->nombre }} {{ $a->persona?->primer_apellido }}
                            </a>
                            <span class="text-xs text-slate-500">· {{ $a->empresa?->nombre }}</span>
                            <span class="block text-xs text-slate-500">Falta: {{ implode(', ', $faltan) }}</span>

                            @if (in_array($A::FALTA_CCC, $faltan, true))
                                @if ($cuentas->isEmpty())
                                    <p class="mt-1 text-xs text-red-700">
                                        La empresa no tiene cuentas de cotización:
                                        <a href="{{ route('empresa.visualizar', $a->empresa_id) }}"
                                            class="font-semibold underline">añádelas en su ficha</a>.
                                    </p>
                                @else
                                    <select name="ccc[{{ $a->id }}]" class="{{ $sel }}">
                                        <option value="">Cuenta de cotización…</option>
                                        @foreach ($cuentas as $cc)
                                            <option value="{{ $cc->id }}">
                                                {{ $cc->formateada() }}{{ $cc->provincia ? ' · ' . $cc->provincia : '' }}{{ $cc->dadaDeAlta() ? '' : ' (sin alta en FUNDAE)' }}
                                            </option>
                                        @endforeach
                                    </select>
                                @endif
                            @elseif (in_array($A::FALTA_CCC_ALTA, $faltan, true))
                                <p class="mt-1 text-xs text-amber-800">
                                    La cuenta {{ $a->empresaCcc?->formateada() }} no está dada de alta en FUNDAE: dala
                                    de alta en la aplicación de FUNDAE y márcala en la
                                    <a href="{{ route('empresa.visualizar', $a->empresa_id) }}"
                                        class="font-semibold underline">ficha de la empresa</a>.
                                </p>
                            @endif

                            @if (in_array($A::FALTA_HORAS, $faltan, true))
                                <select name="ccc[{{ $a->id }}]" @disabled($bloqueado)
                                    class="{{ $sel }}">
                                    <input type="number" name="horas[{{ $a->id }}]" step="0.5"
                                        min="0" max="{{ $coordinacion['horasCurso'] }}"
                                        placeholder="Horas dentro de la jornada (de {{ (float) $coordinacion['horasCurso'] }} h)"
                                        class="{{ $sel }}">
                                    <select name="area[{{ $a->id }}]" @disabled($bloqueado)
                                        class="{{ $sel }}">
                            @endif

                            @if (in_array($A::FALTA_AREA, $faltan, true))
                                <select name="area[{{ $a->id }}]" class="{{ $sel }}">
                                    <option value="">Área funcional…</option>
                                    @foreach (\App\Models\Enums\AreaFuncional::opciones() as $v => $t)
                                        <option value="{{ $v }}">{{ $t }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if (! $bloqueado && $incompletos->contains(fn ($a) => $editable($a->datosQueFaltan())))
                    <button
                        class="mt-3 rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">Guardar
                        datos</button>
                @endif
            </form>
            <p class="mt-3 text-xs text-slate-500">El DNI/NIE se completa en la ficha de la persona (pincha en su
                nombre). Desde 2026 FUNDAE toma de la Seguridad Social el nombre, el NISS, la fecha de nacimiento, el
                sexo y el grupo de cotización.</p>
        @endif
    </x-interfaz.panel.tarjeta>
</div>
