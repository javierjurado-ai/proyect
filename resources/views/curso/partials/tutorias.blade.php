{{-- Tutorías de los docentes: en teleformación FUNDAE exige que el alumno tenga un tutor y un medio de contacto --}}
@php
    $tiposTutoria = ['CORREO_ELECTRONICO' => 'Correo electrónico', 'VIDEOCONFERENCIA' => 'Videoconferencia', 'FORO' => 'Foro', 'OTRAS' => 'Otras'];
    $tutorias = $coordinacion['tutorias'] ?? collect();
    $editableTut = ! $curso->estaCerrado() && $coordinacion['estado']->value !== 'CANCELADO';
@endphp

<x-interfaz.panel.tarjeta titulo="Tutorías (teleformación)" class="mt-6">
    <p class="mb-4 text-sm text-slate-600">
        En teleformación cada grupo necesita al menos un tutor con un medio de atención al alumno (correo, foro, videoconferencia…).
        En el detalle puedes poner el horario o la dirección, por ejemplo «L-V 16-18 h».
    </p>

    @if ($curso->docentes->isEmpty())
        <p class="text-sm text-slate-500">Añade primero los docentes del curso.</p>
    @else
        <ul class="divide-y divide-stone-100 text-sm">
            @foreach ($curso->docentes as $cd)
                @php $lista = $tutorias[$cd->id] ?? collect(); @endphp
                <li class="py-3">
                    <p class="font-semibold text-slate-800">{{ trim($cd->persona?->nombre . ' ' . $cd->persona?->primer_apellido) ?: 'Docente' }}</p>
                    @forelse ($lista as $t)
                        @php $tipoT = $t->tipo_tutoria instanceof \BackedEnum ? $t->tipo_tutoria->value : $t->tipo_tutoria; @endphp
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <span class="text-slate-700">{{ $tiposTutoria[$tipoT] ?? $tipoT }}{{ $t->descripcion ? ' · ' . $t->descripcion : '' }}</span>
                            @if ($editableTut)
                                <form method="POST" action="{{ route('curso.tutoria.borrar', [$curso, $t->id]) }}" onsubmit="return confirm('¿Borrar esta tutoría?')">
                                    @csrf @method('DELETE')
                                    <button class="text-xs font-semibold text-red-700 hover:underline">Borrar</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="mt-1 text-xs text-slate-500">Sin tutoría registrada.</p>
                    @endforelse

                    @if ($editableTut)
                        <form method="POST" action="{{ route('curso.tutoria.guardar', $curso) }}" class="mt-2 flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="curso_docente_id" value="{{ $cd->id }}">
                            <select name="tipo_tutoria" class="rounded-lg border border-stone-300 px-2 py-1 text-sm">
                                @foreach ($tiposTutoria as $v => $txt)<option value="{{ $v }}">{{ $txt }}</option>@endforeach
                            </select>
                            <input name="descripcion" maxlength="50" placeholder="Horario o dirección (opcional)" class="w-56 rounded-lg border border-stone-300 px-2 py-1 text-sm">
                            <button class="rounded-lg border border-stone-300 bg-white px-3 py-1 text-sm font-semibold text-slate-700 hover:bg-stone-50">Añadir tutoría</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-interfaz.panel.tarjeta>
