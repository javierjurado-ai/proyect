<x-tabla.tabla vacio="Todavía no hay formaciones guardadas."
    :columnas="[['Acciones', 'center'],'Código acción', 'Nombre', 'Horas', 'Cursos', 'Activo']">
    @foreach ($formaciones as $formacion)
        {{-- Al pulsar la fila se abre la ficha (salvo si se pulsa un enlace o botón, como «Editar») --}}
        <tr class="cursor-pointer hover:bg-stone-50"
            onclick="if (!event.target.closest('a, button, form')) location.href = '{{ route('formacion.visualizar', $formacion->id) }}'">
            {{-- ACCIONES --}}
            <td class="px-4 py-3 text-center whitespace-nowrap">
                <div class="inline-flex items-center gap-2">
                    <x-tabla.boton-editar :href="route('formacion.editarFormacion', $formacion->id)" />
                    
                </div>
            </td>
            <td class="px-4 py-3 font-mono text-slate-700">{{ $formacion->codigo_accion ?? '—' }}</td>
            <td class="px-4 py-3 font-semibold text-slate-900">
                <a href="{{ route('formacion.visualizar', $formacion->id) }}" class="hover:text-marca-800 hover:underline">{{ $formacion->nombre }}</a>
            </td>
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                {{ $formacion->horas_totales ? (float) $formacion->horas_totales . ' h' : '—' }}
                @if ($formacion->modalidad)
                    <span class="block text-xs text-slate-500">{{ ucfirst(strtolower($formacion->modalidad->value)) }} · {{ $formacion->nivel?->texto() }}</span>
                @else
                    <span class="block text-xs text-amber-700">Sin datos de la acción</span>
                @endif
            </td>
            <td class="px-4 py-3 text-slate-700">{{ $formacion->cursos_count ?? '—' }}</td>
            <td class="px-4 py-3">
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $formacion->activo ? 'bg-green-100 text-green-800' : 'bg-stone-100 text-slate-600' }}">
                    {{ $formacion->activo ? 'Sí' : 'No' }}
                </span>
            </td>

            
        </tr>
    @endforeach
</x-tabla.tabla>