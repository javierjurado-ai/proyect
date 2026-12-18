<x-interfaz.layout.app titulo="Permisos del rol" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Permisos del rol {{ $rolEditar->rol }}"
        subtitulo="Marca los permisos que tendrá este rol" />

    <x-interfaz.panel.tarjeta titulo="Permisos disponibles">

        {{-- Buscador (fuera del form para que Enter no lo envíe) --}}
        <div class="mb-4 max-w-sm">
            <label for="buscar-permiso" class="mb-1 block text-xs font-medium text-slate-700">Buscar permiso</label>
            <input id="buscar-permiso" type="search" placeholder="Escribe para filtrar..." autocomplete="off"
                class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <form method="POST" action="{{ route('rol.sincronizarPermisos', $rolEditar) }}">
            @csrf
            @method('PUT')

            @if ($permisos->isEmpty())
                <p class="text-sm text-slate-500">Todavía no hay permisos. Créalos primero en la sección Permisos.</p>
            @else
                <div id="lista-permisos" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($permisos as $permiso)
                        <label data-permiso="{{ mb_strtolower($permiso->permiso) }}"
                            class="flex items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm text-slate-900">
                            <input type="checkbox" name="permisos[]" value="{{ $permiso->id }}"
                                @checked(in_array($permiso->id, old('permisos', $asignados)))>
                            {{ $permiso->permiso }}
                        </label>
                    @endforeach
                </div>
                <p id="sin-resultados" class="hidden text-sm text-slate-500">Ningún permiso coincide con la búsqueda.</p>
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

    <script>
        (() => {
            const buscador = document.getElementById('buscar-permiso');
            const items = document.querySelectorAll('[data-permiso]');
            const vacio = document.getElementById('sin-resultados');

            buscador.addEventListener('input', () => {
                const texto = buscador.value.trim().toLowerCase();
                let visibles = 0;

                items.forEach(item => {
                    const coincide = item.dataset.permiso.includes(texto);
                    item.classList.toggle('hidden', !coincide);
                    if (coincide) visibles++;
                });

                vacio?.classList.toggle('hidden', visibles > 0);
            });
        })();
    </script>

</x-interfaz.layout.app>