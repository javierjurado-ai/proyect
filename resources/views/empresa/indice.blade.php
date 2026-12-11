@php
    $total   = method_exists($empresas, 'total') ? $empresas->total() : $empresas->count();
    $esAdmin = $rol === \App\Models\Enums\TipoRol::Administrador->value;

    $hayFiltro = $tipo !== '' || !empty($empresaNombre) || !empty($cif) || !empty($provincia)
        || !empty($municipio) || ($activo ?? '') !== '';
@endphp

<x-interfaz.layout.app titulo="Empresas" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Empresas" subtitulo="{{ $total }} registradas{{ $hayFiltro ? ' con este filtro' : '' }}">
        <x-slot:acciones>
            @if ($esAdmin)
                <a href="{{ route('empresa.formularioEmpresa') }}"
                   class="inline-flex items-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                    Nueva empresa
                </a>
            @endif
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if (session('ok'))
        <div class="mb-4 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('ok') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

    <form id="filtros-empresas" method="GET" action="{{ route('empresa.indice') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="empresa"
                label="Nombre Empresa"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las empresas --"
                :options="$empresasFiltro ?? []"
                :value="$empresaNombre ?? ''"
            />
        </div>

        <div class="w-32 shrink-0">
            <label for="cif" class="mb-1 block text-xs font-medium text-slate-700">CIF</label>
            <input id="cif" name="cif" type="search" value="{{ $cif ?? '' }}" placeholder="CIF..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        @if (count($tipos) > 1)
            <div class="w-36 shrink-0">
                <label for="tipo" class="mb-1 block text-xs font-medium text-slate-700">Tipo</label>
                <select id="tipo" name="tipo"
                        class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                    <option value="">Todas</option>
                    @foreach ($tipos as $valor => $texto)
                        <option value="{{ $valor }}" @selected($tipo === $valor)>{{ $texto }}s</option>
                    @endforeach
                </select>
            </div>
        @endif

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

        <div class="w-32 shrink-0">
            <label for="activo" class="mb-1 block text-xs font-medium text-slate-700">Estado</label>
            <select id="activo" name="activo"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todas</option>
                <option value="1" @selected(($activo ?? '') === '1')>Activas</option>
                <option value="0" @selected(($activo ?? '') === '0')>Inactivas</option>
            </select>
        </div>

        <div class="flex shrink-0 items-center">
            <button type="button" id="limpiar-filtros" title="Quitar filtros"
                    class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                Limpiar
            </button>
        </div>
    </form>

    <div id="listado-empresas">
    <x-interfaz.panel.tarjeta titulo="Listado de empresas">
        @include('empresa.tabla')

        @if (method_exists($empresas, 'links'))
            <div class="mt-4">{{ $empresas->links() }}</div>
        @endif
    </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-empresas');
            const listado = document.getElementById('listado-empresas');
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
                    const nuevo = doc.getElementById('listado-empresas');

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