@php
    $colorTipo = ['FORMADORA' => 'violeta', 'CLIENTE' => 'azul', 'PROVEEDOR' => 'ambar'];

    $esAdmin = $rol === \App\Models\Enums\TipoRol::Administrador->value;

    $columnas = array_merge(
        $esAdmin ? [['Acciones', 'center']] : [],
        ['CIF', 'Nombre', 'Tipo', ['Total trabajadores', 'center'], 'Activo']
    );
@endphp

<x-tabla.tabla vacio="Todavía no hay empresas guardadas." :columnas="$columnas">
    @foreach ($empresas as $e)
        <x-tabla.fila>
            {{-- ACCIONES (solo administrador) --}}
            @if ($esAdmin)
                <td class="px-4 py-3 text-center whitespace-nowrap">
                    <div class="inline-flex items-center gap-2">
                        <x-tabla.boton-editar :href="route('empresa.editar', $e->id)" />
                        <x-tabla.boton-eliminar :action="route('empresa.eliminar', $e->id)" />
                    </div>
                </td>
            @endif

            <td class="px-4 py-3 font-mono text-slate-700">{{ $e->cif }}</td>

            <td class="px-4 py-3 font-medium text-slate-800">
                <a href="{{ route('empresa.visualizar', $e) }}"
                   class="font-semibold text-marca-900 hover:underline">{{ $e->nombre }}</a>
            </td>

            <td class="px-4 py-3">
                <div class="flex flex-wrap gap-1">
                    @forelse ($e->roles->pluck('rol_empresa')->filter() as $t)
                        <x-interfaz.panel.etiqueta :color="$colorTipo[$t->value] ?? 'gris'">
                            {{ ucfirst(strtolower($t->value)) }}
                        </x-interfaz.panel.etiqueta>
                    @empty
                        <span class="text-slate-400">Sin tipo</span>
                    @endforelse
                </div>
            </td>

            {{-- TOTAL TRABAJADORES --}}
            <td class="px-4 py-3 text-center text-slate-700">
                {{ $e->total_trabajadores ?? '—' }}
            </td>

            {{-- ACTIVO --}}
            <td class="px-4 py-3">
                @if ($e->activo)
                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Activo</span>
                @else
                    <span class="rounded-full bg-stone-200 px-2 py-0.5 text-xs font-semibold text-stone-600">Inactivo</span>
                @endif
            </td>
        </x-tabla.fila>
    @endforeach
</x-tabla.tabla>