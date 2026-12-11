<x-interfaz.layout.app titulo="Artículos" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Artículos" subtitulo="Catálogo de material y stock total sumando todos los almacenes">
        <x-slot:acciones>
            <a href="{{ route('compra.formularioCompra') }}" class="inline-flex items-center rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-900 hover:bg-stone-50">Registrar compra</a>
            <a href="{{ route('articulo.formularioArticulo') }}" class="inline-flex items-center rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">+ Nuevo artículo</a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-interfaz.panel.metrica titulo="Artículos activos" :valor="$resumen['activos']" />
        <x-interfaz.panel.metrica titulo="Con nº de serie" :valor="$resumen['conSerie']" detalle="se controlan unidad a unidad" />
        <x-interfaz.panel.metrica titulo="Equipos prestados" :valor="$resumen['prestados']" detalle="en cursos ahora mismo" tono="aviso" />
        <x-interfaz.panel.metrica titulo="Bajo mínimo" :valor="$resumen['bajoMinimo']" detalle="sumando todos los almacenes" :tono="$resumen['bajoMinimo'] ? 'alerta' : 'ok'" />
    </div>

    {{-- Filtros en una sol fila (filtrado en vivo, sin botón Buscar) --}}
    <form id="filtros-articulos" method="GET" action="{{ route('articulo.indice') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <div class="min-w-32 flex-1">
            <label for="buscar" class="mb-1 block text-xs font-medium text-slate-700">Artículo</label>
            <input id="buscar" name="buscar" type="search" value="{{ $buscar }}" placeholder="Nombre o código..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="w-36 shrink-0">
            <label for="tipo" class="mb-1 block text-xs font-medium text-slate-700">Tipo</label>
            <select id="tipo" name="tipo"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                @foreach ($tipos as $valor => $texto)
                    <option value="{{ $valor }}" @selected($tipo === $valor)>{{ $texto }}</option>
                @endforeach
            </select>
        </div>

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="proveedor"
                label="Proveedor habitual"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todos los proveedores --"
                :options="$proveedoresFiltro ?? []"
                :value="$proveedorNombre ?? ''"
            />
        </div>

        <div class="w-40 shrink-0">
            <label for="almacen_id" class="mb-1 block text-xs font-medium text-slate-700">Con stock en</label>
            <select id="almacen_id" name="almacen_id"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Cualquier almacén</option>
                @foreach ($almacenesFiltro ?? [] as $id => $texto)
                    <option value="{{ $id }}" @selected((string) ($almacenId ?? '') === (string) $id)>{{ $texto }}</option>
                @endforeach
            </select>
        </div>

        <div class="w-36 shrink-0">
            <label for="stock" class="mb-1 block text-xs font-medium text-slate-700">Stock</label>
            <select id="stock" name="stock"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                <option value="bajo_minimo" @selected(($situacionStock ?? '') === 'bajo_minimo')>Bajo mínimo</option>
                <option value="sin_stock" @selected(($situacionStock ?? '') === 'sin_stock')>Sin stock</option>
                <option value="prestados" @selected(($situacionStock ?? '') === 'prestados')>Con prestados</option>
            </select>
        </div>

        <div class="w-32 shrink-0">
            <label for="serie" class="mb-1 block text-xs font-medium text-slate-700">Nº de serie</label>
            <select id="serie" name="serie"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                <option value="SI" @selected(($serie ?? '') === 'SI')>Con nº de serie</option>
                <option value="NO" @selected(($serie ?? '') === 'NO')>Sin nº de serie</option>
            </select>
        </div>

        <div class="w-32 shrink-0">
            <label for="estado" class="mb-1 block text-xs font-medium text-slate-700">Estado</label>
            <select id="estado" name="estado" data-defecto="activos"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="activos" @selected($estado === 'activos')>Activos</option>
                <option value="inactivos" @selected($estado === 'inactivos')>Inactivos</option>
                <option value="todos" @selected($estado === 'todos')>Todos</option>
            </select>
        </div>

        <div class="flex shrink-0 items-center">
            <button type="button" id="limpiar-filtros" title="Quitar filtros"
                    class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                Limpiar
            </button>
        </div>
    </form>

    <div id="listado-articulos">
    <x-interfaz.panel.tarjeta titulo="Catálogo">
        <x-tabla.tabla :columnas="[['Acciones', 'center'], 'Artículo', 'Tipo', ['Stock total', 'right'], ['Prestados', 'right'], ['Mínimo', 'right'], ['Estado', 'center']]" :paginacion="$articulos"
            vacio="No hay artículos con esos filtros.">
            @foreach ($articulos as $fila)
                @php $a = $fila['articulo']; @endphp
                <tr class="hover:bg-stone-50 {{ $a->activo ? '' : 'text-slate-400' }}">
                    <td class="whitespace-nowrap px-4 py-3 text-center">
                        <div class="inline-flex items-center gap-2">
                            <x-tabla.boton-editar :href="route('articulo.editarArticulo', $a->id)" />
                            <x-tabla.boton-eliminar :action="route('articulo.eliminarArticulo', $a->id)" mensaje="¿Eliminar este artículo? Solo se puede si nunca se ha movido." />
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <a href="{{ route('articulo.visualizar', $a->id) }}" class="font-semibold text-marca-900 hover:underline">{{ $a->nombre }}</a>
                        <p class="text-xs text-slate-500">{{ $a->codigo }}{{ $a->controla_serie?->value === 'SI' ? ' · con nº de serie' : '' }}</p>
                    </td>
                    <td class="px-4 py-3">{{ ucfirst(strtolower(str_replace('_', ' ', $a->tipo?->value ?? ''))) }}</td>
                    <td class="px-4 py-3 text-right font-semibold">{{ $fila['total'] }}</td>
                    <td class="px-4 py-3 text-right">{{ $fila['prestados'] ?: '—' }}</td>
                    <td class="px-4 py-3 text-right">
                        @if ($fila['bajoMinimo'])
                            <x-interfaz.panel.etiqueta color="rojo">{{ $a->stock_minimo }} · reponer</x-interfaz.panel.etiqueta>
                        @else
                            <span class="text-slate-500">{{ $a->stock_minimo ?: '—' }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <x-interfaz.panel.etiqueta :color="$a->activo ? 'verde' : 'gris'">{{ $a->activo ? 'Activo' : 'Inactivo' }}</x-interfaz.panel.etiqueta>
                    </td>
                </tr>
            @endforeach
        </x-tabla.tabla>
    </x-interfaz.panel.tarjeta>
    </div>

    <x-interfaz.panel.tarjeta titulo="Equipos prestados por curso" class="mt-6">
        @if ($prestadosPorCurso->isEmpty())
            <p class="text-sm text-slate-500">Ahora mismo no hay ningún equipo prestado.</p>
        @else
            <ul class="flex flex-col gap-3">
                @foreach ($prestadosPorCurso as $cursoId => $unidades)
                    @php $c = $unidades->first()->curso; @endphp
                    <x-interfaz.panel.elemento
                        :nombre="$c?->formacion?->nombre ?? ($c ? 'Curso ' . $c->codigo_accion : 'Sin curso')"
                        :detalle="$unidades->groupBy('articulo_id')->map(fn ($g) => $g->count() . ' ' . mb_strtolower($g->first()->articulo?->nombre) . ' (' . $g->pluck('numero_serie')->implode(', ') . ')')->implode(' · ')"
                        :etiqueta="$c?->fecha_fin ? 'Hasta ' . $c->fecha_fin->format('d/m') : null"
                        color="ambar" />
                @endforeach
            </ul>
        @endif
    </x-interfaz.panel.tarjeta>

    <script>
        (() => {
            const form = document.getElementById('filtros-articulos');
            const listado = document.getElementById('listado-articulos');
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
                    const nuevo = doc.getElementById('listado-articulos');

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
                form.querySelectorAll('input, select').forEach(campo => { campo.value = campo.dataset.defecto ?? ''; });
                clearTimeout(temporizador);
                recargarListado();
            });
        })();
    </script>

</x-interfaz.layout.app>