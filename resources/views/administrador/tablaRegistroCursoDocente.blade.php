@php
    $curso->docentes->loadMissing('persona', 'registros.persona.usuario');

    $registrosDocentes = $curso->docentes
        ->flatMap(fn ($cd) => $cd->registros->map(fn ($r) => $r->setRelation('cursoDocente', $cd)))
        ->sortByDesc(fn ($r) => $r->fecha->format('Y-m-d') . ' ' . $r->tiempo);

    $colores = [
        'MODIFICACION' => 'bg-amber-100 text-amber-800',
        'ALTA' => 'bg-green-100 text-green-800',
        'BAJA' => 'bg-rose-100 text-rose-800',
    ];
@endphp

<x-interfaz.panel.tarjeta titulo="Registro de actividad de docentes">
    <x-tabla.tabla vacio="Sin registros." :columnas="['Docente', 'Tipo', 'Fecha', 'Hora', 'Realizado por']">
        @foreach ($registrosDocentes as $registro)
            @php
                $tipo = $registro->tipo_registro->value;
                $docente = $registro->cursoDocente->persona;
            @endphp
            <tr>
                <td class="px-4 py-3 text-slate-700">
                    {{ $docente ? $docente->nombre . ' ' . $docente->primer_apellido . ' ' . $docente->segundo_apellido : '—' }}
                </td>
                <td class="px-4 py-3">
                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $colores[$tipo] ?? 'bg-stone-100 text-slate-600' }}">
                        {{ ucfirst(strtolower(str_replace('_', ' ', $tipo))) }}
                    </span>
                </td>
                <td class="px-4 py-3 text-slate-700">{{ $registro->fecha->format('d/m/Y') }}</td>
                <td class="px-4 py-3 text-slate-700">{{ $registro->tiempo }}</td>
                <td class="px-4 py-3 whitespace-nowrap">
                    @if ($registro->persona)
                        <a href="{{ route('persona.visualizar', $registro->persona) }}" class="text-teal-800 hover:underline">
                            {{ $registro->persona->nombre_completo }}
                        </a>
                        @if ($registro->persona->usuario)
                            <div class="mt-0.5 font-mono text-xs text-slate-400">{{ $registro->persona->usuario->usuario }}</div>
                        @endif
                    @else
                        <span class="text-slate-400">—</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-tabla.tabla>
</x-interfaz.panel.tarjeta>