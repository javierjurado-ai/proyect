@php
    $total = method_exists($centros, 'total') ? $centros->total() : $centros->count();

    $hayFiltro = !empty($centroNombre) || !empty($empresaNombre) || !empty($provincia)
        || !empty($municipio) || !empty($codigoPostal) || !empty($tipoCentro);

    $textoSubtitulo = $total . ' registrados' . ($hayFiltro ? ' con este filtro' : '');
@endphp

<x-interfaz.layout.app titulo="Centros" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Centros" :subtitulo="$textoSubtitulo">
        <x-slot:acciones>
            <a href="{{ route('centro.crearFormulario') }}"
               class="inline-flex items-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                Nuevo centro
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <form id="filtros-centros" method="GET" action="{{ route('centro.indice') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="centro_nombre"
                label="Nombre Centro"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todos los centros --"
                :options="$centrosFiltro ?? []"
                :value="$centroNombre ?? ''"
            />
        </div>

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="empresa"
                label="Empresa"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las empresas --"
                :options="$empresasFiltro ?? []"
                :value="$empresaNombre ?? ''"
            />
        </div>

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="provincia"
                label="Provincia"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las provincias --"
                :options="$provinciasFiltro ?? []"
                :value="$provincia ?? ''"
            />
        </div>

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="municipio"
                label="Municipio"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todos los municipios --"
                :options="$municipiosFiltro ?? []"
                :value="$municipio ?? ''"
            />
        </div>

        <div class="w-24 shrink-0">
            <label for="codigo_postal" class="mb-1 block text-xs font-medium text-slate-700">Cód. Postal</label>
            <input id="codigo_postal" name="codigo_postal" type="search" value="{{ $codigoPostal ?? '' }}" placeholder="C.P..."
                   inputmode="numeric" maxlength="5"
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="w-32 shrink-0">
            <label for="tipo_centro" class="mb-1 block text-xs font-medium text-slate-700">Tipo</label>
            <select id="tipo_centro" name="tipo_centro"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                @foreach ($tiposCentroFiltro ?? [] as $val => $text)
                    <option value="{{ $val }}" @selected(($tipoCentro ?? '') === $val)>{{ $text }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex shrink-0 items-center">
            <button type="button" id="limpiar-filtros" title="Quitar filtros"
                    class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                Limpiar
            </button>
        </div>
    </form>

    <div id="listado-centros">
        <x-interfaz.panel.tarjeta titulo="Listado de centros">
            @include('centro.tabla')

            @if (method_exists($centros, 'links'))
                <div class="mt-4">{{ $centros->links() }}</div>
            @endif
        </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-centros');
            const listado = document.getElementById('listado-centros');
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
                    const nuevo = doc.getElementById('listado-centros');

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