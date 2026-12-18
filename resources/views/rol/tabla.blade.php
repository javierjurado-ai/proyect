<x-tabla.tabla vacio="Todavía no hay roles guardados." :columnas="[['Rol', 'left'], ['Permisos', 'left'], ['Acciones', 'left']]">
    @foreach ($roles as $fila)
        <tr class="hover:bg-stone-50">
            <td class="px-4 py-3 text-left font-semibold text-slate-900">{{ $fila->rol->value }}</td>
            <td class="px-4 py-3 text-left">
                <div class="flex flex-wrap gap-1">
                    @forelse ($fila->permisos as $permiso)
                        <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                            {{ $permiso->permiso }}
                        </span>
                    @empty
                        <span class="text-sm text-slate-500">Sin permisos</span>
                    @endforelse
                </div>
            </td>
            <td class="w-48 px-4 py-3 text-left whitespace-nowrap">
                <a href="{{ route('rol.permisos', $fila) }}"
                    class="inline-flex items-center rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-stone-50">
                    Permisos
                </a>
            </td>
        </tr>
    @endforeach
</x-tabla.tabla>