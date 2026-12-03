<x-tabla.tabla vacio="Todavía no hay personas guardadas." :columnas="['Acciones', 'Nombre', 'DNI / NIE', 'Email', 'Teléfono', 'Género', 'LOPD']">
    @foreach ($personas as $persona)
        @php
            $genero = $persona->genero->value ?? $persona->genero;
            $lopd = $persona->LOPD->value ?? $persona->LOPD;
        @endphp
        <tr data-href="{{ route('persona.visualizar', $persona) }}" class="cursor-pointer hover:bg-slate-50">
            {{-- ACCIONES (primera columna) --}}
            <td class="px-4 py-3 whitespace-nowrap">
                <div class="inline-flex items-center gap-2">
                    <x-tabla.boton-editar :href="route('persona.edit', $persona->id)" />
                    <x-tabla.boton-eliminar :action="route('persona.eliminar', $persona->id)" />
                </div>
            </td>

            <td class="px-4 py-3 font-semibold text-slate-900">
                <a href="{{ route('persona.visualizar', $persona) }}" class="text-teal-800 hover:underline">
                    {{ trim($persona->nombre . ' ' . $persona->primer_apellido . ' ' . $persona->segundo_apellido) }}
                </a>
            </td>
            <td class="px-4 py-3 font-mono text-slate-700">{{ $persona->DNI ?: $persona->NIE ?: '—' }}</td>
            <td class="px-4 py-3 text-slate-700">{{ $persona->email ?? '—' }}</td>
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">{{ $persona->telefono ?? '—' }}</td>
            <td class="px-4 py-3 text-slate-700">
                {{ $genero ? \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::lower($genero)) : '—' }}
            </td>
            <td class="px-4 py-3">
                <span
                    class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ strtoupper((string) $lopd) === 'SI' ? 'bg-green-100 text-green-800' : 'bg-stone-100 text-slate-600' }}">
                    {{ strtoupper((string) $lopd) === 'SI' ? 'Sí' : 'No' }}
                </span>
            </td>
        </tr>
    @endforeach
</x-tabla.tabla>

<script>
    document.querySelectorAll('tr[data-href]').forEach(fila => {
        fila.addEventListener('click', e => {
            // No navegar si se pulsa un botón, enlace o formulario de la fila (editar, eliminar, nombre...)
            if (e.target.closest('a, button, form')) return;
            window.location.href = fila.dataset.href;
        });
    });
</script>
