<x-interfaz.layout.app titulo="Permisos del rol" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Permisos del rol {{ $rolEditar->rol->value }}"
        subtitulo="Marca los permisos que tendrá este rol" />

    <x-interfaz.panel.tarjeta titulo="Permisos disponibles">
        <form method="POST" action="{{ route('rol.sincronizarPermisos', $rolEditar) }}">
            @csrf
            @method('PUT')

            @if ($permisos->isEmpty())
                <p class="text-sm text-slate-500">Todavía no hay permisos. Créalos primero en la sección Permisos.</p>
            @else
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($permisos as $permiso)
                        <label class="flex items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm text-slate-900">
                            <input type="checkbox" name="permisos[]" value="{{ $permiso->id }}"
                                @checked(in_array($permiso->id, old('permisos', $asignados)))>
                            {{ $permiso->permiso }}
                        </label>
                    @endforeach
                </div>
            @endif

            <div class="mt-4 flex gap-2">
                <button type="submit"
                    class="rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                    Guardar
                </button>
                <a href="{{ route('rol.indice') }}"
                    class="rounded-lg px-5 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                    Cancelar
                </a>
            </div>
        </form>
    </x-interfaz.panel.tarjeta>

</x-interfaz.layout.app>