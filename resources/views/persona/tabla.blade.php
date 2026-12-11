@php
    $baja = \App\Models\Enums\EstadoRol::Baja->value;
    // Color de la etiqueta de cada rol (clave en mayúsculas)
    $coloresRol = [
        'ADMINISTRADOR' => 'bg-purple-100 text-purple-800',
        'COORDINADOR' => 'bg-blue-100 text-blue-800',
        'COMERCIAL' => 'bg-amber-100 text-amber-800',
        'DOCENTE' => 'bg-emerald-100 text-emerald-800',
        'ALUMNO' => 'bg-sky-100 text-sky-800',
        'LOGISTICA' => 'bg-rose-100 text-rose-800',
    ];
@endphp

<x-tabla.tabla vacio="Todavía no hay personas guardadas." :columnas="['Acciones', 'Nombre', 'Usuario', 'Rol', 'DNI / NIE', 'Email', 'Teléfono', 'Género', 'Relación', 'LOPD']">
    @foreach ($personas as $persona)
        @php
            $genero = $persona->genero->value ?? $persona->genero;
            $lopd = $persona->LOPD->value ?? $persona->LOPD;
            // De baja si tiene roles y todos están en estado BAJA
            $deBaja = $persona->roles->isNotEmpty() && $persona->roles->every(fn($r) => $r->pivot->estado === $baja);
            // Persona relacionada: solo la de su propio persona_id (si no tiene, no aparece)
            $relacion = $persona->coordinador;
            $relacionDeBaja =
                $relacion &&
                $relacion->roles->isNotEmpty() &&
                $relacion->roles->every(fn($r) => $r->pivot->estado === $baja);
        @endphp
        <tr data-href="{{ route('persona.visualizar', $persona) }}" class="cursor-pointer hover:bg-slate-50">
            {{-- ACCIONES --}}
            <td class="px-4 py-3 whitespace-nowrap">
                <div class="inline-flex items-center gap-2">
                    @if ($deBaja)
                        <x-tabla.boton-editar :href="route('persona.alta', $persona->id)" texto="Alta persona" variante="alta" />
                    @else
                        <x-tabla.boton-editar :href="route('persona.editarPersona', $persona->id)" />
                        <x-tabla.boton-editar :href="route('persona.baja', $persona->id)" texto="Baja persona" variante="baja" />
                    @endif
                </div>
            </td>

            {{-- NOMBRE --}}
            <td class="px-4 py-3 font-semibold text-slate-900">
                <a href="{{ route('persona.visualizar', $persona) }}" class="text-teal-800 hover:underline">
                    {{ $persona->nombre_completo }}
                </a>
            </td>

            {{-- USUARIO --}}
            <td class="px-4 py-3 whitespace-nowrap">
                @if ($persona->usuario)
                    <span class="font-mono text-slate-700">{{ $persona->usuario->usuario }}</span>
                @else
                    <span class="text-slate-400">Sin usuario</span>
                @endif
            </td>

            {{-- ROL (de dos en dos) --}}
            <td class="px-4 py-3">
                @if ($persona->roles->isNotEmpty())
                    <div class="grid w-max grid-cols-2 gap-1">
                        @foreach ($persona->roles as $r)
                            @php
                                $nombreRol = $r->rol->value ?? $r->rol;
                                $deBajaRol = $r->pivot->estado === $baja;
                                $color = $deBajaRol
                                    ? 'bg-stone-100 text-slate-500 line-through'
                                    : $coloresRol[strtoupper($nombreRol)] ?? 'bg-teal-50 text-teal-800';
                            @endphp
                            <span class="rounded-full px-2 py-0.5 text-center text-xs font-semibold {{ $color }}"
                                title="{{ $deBajaRol ? 'De baja' : 'De alta' }}">
                                {{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::lower($nombreRol)) }}
                            </span>
                        @endforeach
                    </div>
                @else
                    <span class="text-slate-400">—</span>
                @endif
            </td>

            <td class="px-4 py-3 font-mono text-slate-700">{{ $persona->DNI ?: $persona->NIE ?: '—' }}</td>
            <td class="px-4 py-3 text-slate-700">{{ $persona->email ?? '—' }}</td>
            <td class="px-4 py-3 whitespace-nowrap text-slate-700">{{ $persona->telefono ?? '—' }}</td>
            <td class="px-4 py-3 text-slate-700">
                {{ $genero ? \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::lower($genero)) : '—' }}
            </td>
            <td class="px-4 py-3 whitespace-nowrap">
                @if ($relacion)
                    <a href="{{ route('persona.visualizar', $relacion) }}" class="text-teal-800 hover:underline">
                        {{ $relacion->nombre_completo }}
                    </a>
                    <div class="mt-0.5 text-xs text-slate-400">
                        {{ $relacionDeBaja ? 'De baja' : 'De alta' }}
                    </div>
                @else
                    <span class="text-slate-400">—</span>
                @endif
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
            // No navegar si se pulsa un botón, enlace o formulario de la fila
            if (e.target.closest('a, button, form')) return;
            window.location.href = fila.dataset.href;
        });
    });
</script>
