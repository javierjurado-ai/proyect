@php
    $nombreCurso = fn ($c) => $c?->formacion?->nombre ?? ($c ? 'Curso ' . $c->codigo_accion . '/' . $c->codigo_grupo : 'Sin curso');
    $colorEstado = ['PENDIENTE' => 'ambar', 'EN_PROCESO' => 'azul', 'ENTREGADA' => 'verde', 'DEVUELTA' => 'gris', 'COMPLETADA' => 'gris', 'CANCELADA' => 'rojo'];
    $textoEstado = ['PENDIENTE' => 'Pendiente', 'EN_PROCESO' => 'Servida en parte', 'ENTREGADA' => 'Entregada', 'DEVUELTA' => 'Devuelta', 'COMPLETADA' => 'Completada', 'CANCELADA' => 'Cancelada'];
    $hoy = today();
@endphp

<x-interfaz.layout.app titulo="Pedidos de material" :rol="$rol" :usuario="$nombre" :contadores="$contadores">

    <x-interfaz.panel.cabecera titulo="Pedidos de material"
        subtitulo="Las crean los coordinadores para sus cursos; desde aquí se sirven y se registra la devolución">
        <x-slot:acciones>
            <a href="{{ route('almacen.indice') }}" class="inline-flex items-center rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-900 hover:bg-stone-50">Ver stock</a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />

    <form id="filtros-pedidos" method="GET" action="{{ route('pedidosLogistica.indice') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <input type="hidden" name="estado" value="{{ $filtro }}" data-fijo>



        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="formacion_nombre"
                label="Nombre Formación"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las formaciones --"
                :options="$formacionesFiltro ?? []"
                :value="$formacionNombre ?? ''"
            />
        </div>

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="centro"
                label="Destino"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todos los centros --"
                :options="$centrosFiltro ?? []"
                :value="$centroNombre ?? ''"
            />
        </div>

        <div class="min-w-32 flex-1">
            <label for="material" class="mb-1 block text-xs font-medium text-slate-700">Material</label>
            <input id="material" name="material" type="search" value="{{ $materialTexto ?? '' }}" placeholder="Artículo..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="w-40 shrink-0">
            <label for="almacen_id" class="mb-1 block text-xs font-medium text-slate-700">Almacén</label>
            <select id="almacen_id" name="almacen_id"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                @foreach ($almacenes as $a)
                    <option value="{{ $a->id }}" @selected((string) request('almacen_id') === (string) $a->id)>{{ $a->nombre }}</option>
                @endforeach
            </select>
        </div>
                <div class="w-32 shrink-0">
            <label for="fecha_desde" class="mb-1 block text-xs font-medium text-slate-700">Se necesita desde</label>
            <input id="fecha_desde" name="fecha_desde" type="date" value="{{ $fDesde ?? '' }}"
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="w-32 shrink-0">
            <label for="fecha_hasta" class="mb-1 block text-xs font-medium text-slate-700">Hasta</label>
            <input id="fecha_hasta" name="fecha_hasta" type="date" value="{{ $fHasta ?? '' }}"
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="flex shrink-0 items-center">
            <button type="button" id="limpiar-filtros" title="Quitar filtros"
                    class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                Limpiar
            </button>
        </div>
    </form>

    <div id="listado-pedidos">
    <x-interfaz.panel.tarjeta titulo="Peticiones de cursos">
        <nav aria-label="Filtrar por estado" class="mb-4 flex flex-wrap gap-1">
            @foreach ($pestanas as $clave => [$texto, $cuenta])
                <a href="{{ route('pedidosLogistica.indice', array_merge(array_filter(request()->except(['estado', 'page']), fn ($v) => $v !== null && $v !== ''), ['estado' => $clave])) }}"
                    @if ($filtro === $clave) aria-current="page" @endif
                    class="rounded-lg px-3 py-2 text-sm font-semibold {{ $filtro === $clave ? 'bg-marca-950 text-white' : 'text-slate-700 hover:bg-stone-100' }}">
                    {{ $texto }} <span class="opacity-70">{{ $cuenta }}</span>
                </a>
            @endforeach
        </nav>

        <x-tabla.tabla :columnas="['Curso', 'Destino', 'Se necesita', 'Material', 'Estado', ['Acción', 'right']]" :paginacion="$peticiones" vacio="No hay peticiones en este estado.">
            @foreach ($peticiones as $p)
                @php
                    $dias = $p->fecha_necesaria ? $hoy->diffInDays($p->fecha_necesaria, false) : null;
                    $urgente = $dias !== null && $dias <= 2 && in_array($p->estado->value, ['PENDIENTE', 'EN_PROCESO']);
                    $material = $p->peticionProductos->map(fn ($l) => $l->cantidad . ' ' . mb_strtolower($l->articulo?->nombre ?? $l->producto))->implode(', ');
                    $porServir = in_array($p->estado->value, ['PENDIENTE', 'EN_PROCESO']);
                @endphp
                <tr class="hover:bg-stone-50">
                    <td class="px-4 py-3">
                        <a href="{{ route('pedidosLogistica.visualizar', $p->id) }}" class="font-semibold text-marca-950 hover:underline">{{ $nombreCurso($p->curso) }}</a>
                        <p class="text-xs text-slate-500">Petición #{{ $p->id }}{{ $p->almacen ? ' · sale de ' . $p->almacen->nombre : '' }}</p>
                    </td>
                    <td class="px-4 py-3 text-slate-700">{{ $p->centro?->nombre ?? '—' }}</td>
                    <td class="px-4 py-3">
                        @if ($p->fecha_necesaria)
                            <span class="{{ $urgente ? 'font-bold text-amber-700' : '' }}">{{ $p->fecha_necesaria->format('d/m/Y') }}</span>
                            @if ($porServir)
                                <p class="text-xs text-slate-500">{{ $dias < 0 ? '¡atrasada!' : ($dias == 0 ? 'hoy' : 'en ' . (int) $dias . ' días') }}</p>
                            @endif
                        @else
                            <span class="text-slate-400">Sin fecha</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-slate-700">{{ $material ?: '—' }}</td>
                    <td class="px-4 py-3">
                        <x-interfaz.panel.etiqueta :color="$colorEstado[$p->estado->value] ?? 'gris'">{{ $textoEstado[$p->estado->value] ?? $p->estado->value }}</x-interfaz.panel.etiqueta>
                        @if (($faltas[$p->id] ?? 0) > 0)
                            <p class="mt-1 text-xs font-semibold text-red-700" title="Contando lo que reservan otros pedidos en esas fechas">
                                Faltan {{ $faltas[$p->id] }} para sus fechas
                            </p>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right">
                        <a href="{{ route('pedidosLogistica.visualizar', $p->id) }}"
                            class="inline-flex items-center rounded-lg px-3 py-2 text-sm font-semibold {{ $porServir ? 'bg-marca-800 text-white hover:bg-marca-900' : 'border border-stone-300 bg-white text-marca-900 hover:bg-stone-50' }}">
                            {{ $porServir ? 'Servir' : ($p->estado->value === 'ENTREGADA' ? 'Registrar devolución' : 'Ver') }}
                        </a>
                    </td>
                </tr>
            @endforeach
        </x-tabla.tabla>
    </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-pedidos');
            const listado = document.getElementById('listado-pedidos');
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
                    const nuevo = doc.getElementById('listado-pedidos');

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
                form.querySelectorAll('input:not([data-fijo]), select').forEach(campo => { campo.value = ''; });
                clearTimeout(temporizador);
                recargarListado();
            });
        })();
    </script>

</x-interfaz.layout.app>