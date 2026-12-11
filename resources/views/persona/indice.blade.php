@php
    $total = method_exists($personas, 'total') ? $personas->total() : $personas->count();
@endphp

<x-interfaz.layout.app titulo="Usuarios" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Usuario y Roles" subtitulo="{{ $total }} registrados">
        <x-slot:acciones>
            <a href="{{ route('persona.formularioPersona') }}"
               class="inline-flex items-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                Nueva Persona
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if (session('ok'))
        <div class="mb-6 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('ok') }}
        </div>
    @endif

    <form id="filtros-usuarios" method="GET" action="{{ route('persona.indice') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <div class="min-w-32 flex-1">
            <label for="buscar" class="mb-1 block text-xs font-medium text-slate-700">Persona</label>
            <input id="buscar" name="buscar" type="search" value="{{ $buscar ?? '' }}" placeholder="Nombre, DNI, NIE o email..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="w-36 shrink-0">
            <label for="rol" class="mb-1 block text-xs font-medium text-slate-700">Rol</label>
            <select id="rol" name="rol"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                @foreach ($rolesFiltro ?? collect(\App\Models\Enums\TipoRol::cases())->mapWithKeys(fn ($r) => [$r->value => ucfirst(strtolower($r->value))]) as $val => $text)
                    <option value="{{ $val }}" @selected(($rolFiltro ?? '') === $val)>{{ $text }}</option>
                @endforeach
            </select>
        </div>

        <div class="w-36 shrink-0">
            <label for="acceso" class="mb-1 block text-xs font-medium text-slate-700">Acceso al ERP</label>
            <select id="acceso" name="acceso"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                <option value="si" @selected(($acceso ?? '') === 'si')>Con usuario</option>
                <option value="no" @selected(($acceso ?? '') === 'no')>Sin usuario</option>
            </select>
        </div>

        <div class="w-32 shrink-0">
            <label for="genero" class="mb-1 block text-xs font-medium text-slate-700">Género</label>
            <select id="genero" name="genero"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                @foreach ($generosFiltro ?? collect(\App\Models\Enums\Genero::cases())->mapWithKeys(fn ($g) => [$g->value => ucfirst(strtolower($g->value))]) as $val => $text)
                    <option value="{{ $val }}" @selected(($genero ?? '') === $val)>{{ $text }}</option>
                @endforeach
            </select>
        </div>

        <div class="w-28 shrink-0">
            <label for="lopd" class="mb-1 block text-xs font-medium text-slate-700">LOPD</label>
            <select id="lopd" name="lopd"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                <option value="SI" @selected(($lopd ?? '') === 'SI')>Sí</option>
                <option value="NO" @selected(($lopd ?? '') === 'NO')>No</option>
            </select>
        </div>

        <div class="flex shrink-0 items-center">
            <button type="button" id="limpiar-filtros" title="Quitar filtros"
                    class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                Limpiar
            </button>
        </div>
    </form>

    <div id="listado-usuarios">
    <x-interfaz.panel.tarjeta titulo="Listado de Personas">
        @include('persona.tabla')

        @if (method_exists($personas, 'links'))
            <div class="mt-4">{{ $personas->links() }}</div>
        @endif
    </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-usuarios');
            const listado = document.getElementById('listado-usuarios');
            const limpiar = document.getElementById('limpiar-filtros');
            let temporizador;
            let controlador;

            const recargarListado = async () => {
                const params = new URLSearchParams(new FormData(form));
                [...params.keys()].forEach(k => {
                    if (!params.get(k)) params.delete(k);
                });
                const url = form.action + (params.toString() ? '?' + params : '');

                controlador?.abort();
                controlador = new AbortController();

                try {
                    const respuesta = await fetch(url, {
                        signal: controlador.signal
                    });
                    const html = await respuesta.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const nuevo = doc.getElementById('listado-usuarios');

                    if (nuevo) {
                        listado.innerHTML = nuevo.innerHTML;
                        history.replaceState(null, '', url);
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') console.error(error);
                }
            };

            const programar = () => {
                clearTimeout(temporizador);
                temporizador = setTimeout(recargarListado, 300);
            };

            form.addEventListener('input', programar);
            form.addEventListener('change', programar);

            form.addEventListener('submit', (e) => {
                e.preventDefault();
                clearTimeout(temporizador);
                recargarListado();
            });

            limpiar.addEventListener('click', () => {
                form.querySelectorAll('input, select').forEach(campo => { campo.value = ''; });
                clearTimeout(temporizador);
                recargarListado();
            });
        })();
    </script>

</x-interfaz.layout.app>