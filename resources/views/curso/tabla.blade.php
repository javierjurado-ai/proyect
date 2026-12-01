<<<<<<< HEAD
<x-tabla.tabla vacio="Todavía no hay cursos guardados." :columnas="[['Acciones', 'center'],'Acción / Grupo', 'Formación', 'Estado', 'Modalidad', 'Empresa formadora', 'Inicio', 'Fin', 'Turno', 'Horario', 'Aula']">
=======

@php
    $puedeGestionar = in_array($rol, [
        \App\Models\Enums\TipoRol::Administrador->value,
        \App\Models\Enums\TipoRol::Coordinador->value,
    ], true);

    $columnas = array_merge(
        $puedeGestionar ? [['Acciones', 'center']] : [],
        ['Acción / Grupo', 'Formación', 'Modalidad', 'Empresa formadora', 'Inicio', 'Fin', 'Turno', 'Horario', 'Aula']
    );
@endphp

<x-tabla.tabla vacio="Todavía no hay cursos guardados." :columnas="[['Acciones', 'center'],'Acción / Grupo', 'Formación', 'Modalidad', 'Empresa formadora', 'Empresa cliente', 'Inicio', 'Fin', 'Turno', 'Estado', 'Horario', 'Aula']">
>>>>>>> parent of d717457 (Merge pull request #124 from javierjurado-ai/arreglando-cosas-varias)
    @foreach ($cursos as $curso)
        @php
            $turno = $curso->turno->value ?? $curso->turno;
            $modalidad = $curso->modalidad->value ?? $curso->modalidad;
            $colorModalidad = match (strtoupper((string) $modalidad)) {
                'PRESENCIAL'    => 'bg-blue-100 text-blue-800',
                'TELEFORMACION' => 'bg-violet-100 text-violet-800',
                'MIXTA'         => 'bg-amber-100 text-amber-800',
                default         => 'bg-stone-100 text-slate-700',
            };
            $colorTurno =
                strtoupper((string) $turno) === 'TARDE' ? 'bg-violet-100 text-violet-800' : 'bg-blue-100 text-blue-800';
        @endphp
        <tr class="cursor-pointer hover:bg-stone-50" onclick="window.location='{{ route('curso.visualizar', $curso) }}'">
            {{-- ACCIONES --}}
            <td class="px-4 py-3 text-center whitespace-nowrap">
                <div class="inline-flex items-center gap-2">
                    <x-tabla.boton-editar :href="route('curso.edit', $curso->id)" />
                    <x-tabla.boton-eliminar :action="route('curso.destroy', $curso->id)" />
                </div>
            </td>
            <td class="px-4 py-3 font-mono text-slate-700">{{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }}</td>
            <td class="px-4 py-3 font-semibold text-slate-900">{{ $curso->formacion?->nombre ?? '—' }}</td>
            <td class="px-4 py-3">
                @if ($modalidad)
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $colorModalidad }}">
                        {{ $modalidad === 'TELEFORMACION' ? 'Teleformación' : \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::lower($modalidad)) }}
                    </span>
                @endif
            </td>
            <td class="px-4 py-3 text-slate-700">{{ $curso->empresa?->nombre ?? '—' }}</td>
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                {{ \Illuminate\Support\Carbon::parse($curso->fecha_inicio)->format('d/m/Y') }}
            </td>
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                {{ \Illuminate\Support\Carbon::parse($curso->fecha_fin)->format('d/m/Y') }}
            </td>
            <td class="px-4 py-3">
                @if ($turno)
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $colorTurno }}">
                        {{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::lower($turno)) }}
                    </span>
                @endif
            </td>
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                @if ($curso->hora_inicio)
                    {{ substr($curso->hora_inicio, 0, 5) }}{{ $curso->hora_final ? ' – ' . substr($curso->hora_final, 0, 5) : '' }}
                @else
                    —
                @endif
            </td>
            <td class="px-4 py-3 text-slate-700">
                {{ $curso->aula ?? '—' }}
            </td>

            
        </tr>
    @endforeach
</x-tabla.tabla>
