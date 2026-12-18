<x-tabla.tabla vacio="Todavía no hay permisos guardados." :columnas="[['Permiso', 'left'], ['Método', 'left'], 'Acciones']">
    @foreach ($permisos as $permiso)
        @php $editando = old('editando') == $permiso->id; @endphp
        <tr class="hover:bg-stone-50" data-fila>
            <td class="px-4 py-3 text-left text-slate-900">
                <span data-texto @class(['font-semibold', 'hidden' => $editando])>{{ $permiso->permiso }}</span>
                <form data-form id="editar-{{ $permiso->id }}" method="POST"
                    action="{{ route('permiso.actualizar', $permiso) }}" @class(['max-w-md', 'hidden' => !$editando])>
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="editando" value="{{ $permiso->id }}">
                    <input name="permiso" type="text" value="{{ $editando ? old('permiso') : $permiso->permiso }}"
                        class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-marca-700">
                    @if ($editando)
                        @error('permiso')
                            <p class="mt-1 text-xs text-red-700">{{ $message }}</p>
                        @enderror
                    @endif
                </form>
            </td>
            <td class="px-4 py-3 text-left whitespace-nowrap">
                @php
                    $colorMetodo = match ($permiso->tipo_peticion) {
                        'GET' => 'bg-blue-100 text-blue-800',
                        'POST' => 'bg-green-100 text-green-800',
                        'PUT' => 'bg-amber-100 text-amber-800',
                        'PATCH' => 'bg-violet-100 text-violet-800',
                        'DELETE' => 'bg-red-100 text-red-800',
                        default => 'bg-stone-100 text-slate-700',
                    };
                @endphp
                <span class="rounded-full px-2.5 py-0.5 font-mono text-xs font-semibold {{ $colorMetodo }}">
                    {{ $permiso->tipo_peticion ?: '—' }}
                </span>
            </td>
            <td class="w-48 px-4 py-3 text-left whitespace-nowrap">
                <button type="button" data-editar @class([
                    'inline-flex items-center rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-stone-50',
                    'hidden' => $editando,
                ])>
                    Editar
                </button>
                <div data-acciones @class(['inline-flex items-center gap-2', 'hidden' => !$editando])>
                    <button type="submit" form="editar-{{ $permiso->id }}"
                        class="rounded-lg bg-marca-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-marca-900">
                        Guardar
                    </button>
                    <button type="button" data-cancelar
                        class="rounded-lg px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-100">
                        Cancelar
                    </button>
                </div>
            </td>

        </tr>
    @endforeach
</x-tabla.tabla>

<script>
    document.querySelectorAll('[data-fila]').forEach(fila => {
        const alternar = (editando) => {
            fila.querySelector('[data-editar]').classList.toggle('hidden', editando);
            fila.querySelector('[data-acciones]').classList.toggle('hidden', !editando);
            fila.querySelector('[data-texto]').classList.toggle('hidden', editando);
            fila.querySelector('[data-form]').classList.toggle('hidden', !editando);
        };
        fila.querySelector('[data-editar]').addEventListener('click', () => alternar(true));
        fila.querySelector('[data-cancelar]').addEventListener('click', () => alternar(false));
    });
</script>
