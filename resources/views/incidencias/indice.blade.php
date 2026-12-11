@php
    $nombreCurso = fn ($c) => $c?->formacion?->nombre ?? ($c ? 'Curso ' . $c->codigo_accion . '/' . $c->codigo_grupo : 'Sin curso');
    $colorTipo = ['DANADO' => 'rojo', 'INCOMPLETO' => 'ambar', 'PERDIDO' => 'gris'];
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
@endphp

<x-interfaz.layout.app titulo="Incidencias" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Incidencias"
        subtitulo="Material dañado, incompleto o perdido en las devoluciones. Se registran al confirmar una devolución." />

    <x-interfaz.panel.avisos />

    <form id="filtros-incidencias" method="GET" action="{{ route('incidencia.indice') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <input type="hidden" name="filtro" value="{{ $filtro }}" data-fijo>



        <div class="min-w-32 flex-1">
            <label for="material" class="mb-1 block text-xs font-medium text-slate-700">Material</label>
            <input id="material" name="material" type="search" value="{{ $materialTexto ?? '' }}" placeholder="Artículo o nº de serie..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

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
                name="empresa"
                label="Empresa (cargo)"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las empresas --"
                :options="$empresasFiltro ?? []"
                :value="$empresaNombre ?? ''"
            />
        </div>

        <div class="w-40 shrink-0">
            <label for="tipo" class="mb-1 block text-xs font-medium text-slate-700">Tipo</label>
            <select id="tipo" name="tipo"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                @foreach ($tiposFiltro ?? \App\Models\Enums\TipoIncidencia::opciones() as $val => $text)
                    <option value="{{ $val }}" @selected(($tipo ?? '') === $val)>{{ $text }}</option>
                @endforeach
            </select>
        </div>

                <div class="w-32 shrink-0">
            <label for="fecha_desde" class="mb-1 block text-xs font-medium text-slate-700">Fecha desde</label>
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

    <div id="listado-incidencias">
    <x-interfaz.panel.tarjeta titulo="Listado">
        <nav aria-label="Filtrar incidencias" class="mb-4 flex flex-wrap gap-1">
            @foreach ($pestanas as $clave => [$texto, $cuenta])
                <a href="{{ route('incidencia.indice', array_merge(array_filter(request()->except(['filtro', 'page']), fn ($v) => $v !== null && $v !== ''), ['filtro' => $clave])) }}" @if ($filtro === $clave) aria-current="page" @endif
                    class="rounded-lg px-3 py-2 text-sm font-semibold {{ $filtro === $clave ? 'bg-marca-950 text-white' : 'text-slate-700 hover:bg-stone-100' }}">
                    {{ $texto }} <span class="opacity-70">{{ $cuenta }}</span>
                </a>
            @endforeach
        </nav>

        <x-tabla.tabla :columnas="['Fecha', 'Material', 'Incidencia', 'Pedido', ['Cargo', 'right'], '']" :paginacion="$incidencias"
            :vacio="match ($filtro) { 'reparacion' => 'No hay nada en reparación.', 'cargos' => 'No hay cargos pendientes de facturar.', default => 'Todavía no hay incidencias.' }">
            @foreach ($incidencias as $i)
                @php $facturas = $i->lineasFactura->pluck('factura')->filter()->unique('id'); @endphp
                <tr>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $i->fecha->format('d/m/Y') }}</td>
                    <td class="px-4 py-3">
                        <span class="font-semibold">{{ $i->cantidad }} × {{ $i->articulo?->nombre }}</span>
                        @if ($i->unidad)
                            <p class="font-mono text-xs text-slate-500">{{ $i->unidad->numero_serie }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <x-interfaz.panel.etiqueta :color="$colorTipo[$i->tipo->value] ?? 'gris'">{{ $i->tipo->texto() }}</x-interfaz.panel.etiqueta>
                        @if ($i->estaAbierta())
                            <x-interfaz.panel.etiqueta color="azul">En reparación</x-interfaz.panel.etiqueta>
                        @elseif ($i->baja)
                            <span class="text-xs text-slate-500">· dado de baja</span>
                        @endif
                        @if ($i->descripcion)
                            <p class="mt-1 text-xs text-slate-600">{{ $i->descripcion }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <a href="{{ route('pedidosLogistica.visualizar', $i->peticiones_logistica_id) }}" class="font-semibold text-marca-900 hover:underline">
                            #{{ $i->peticiones_logistica_id }}
                        </a>
                        <p class="text-xs text-slate-500">{{ $nombreCurso($i->peticionLogistica?->curso) }}</p>
                    </td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        @if ($i->tieneCargo())
                            <span class="font-semibold">{{ $euros($i->importe_cargo) }}</span>
                            <p class="text-xs text-slate-500">{{ $i->empresa?->nombre }}</p>
                            <p class="text-xs {{ $facturas->isNotEmpty() ? 'text-emerald-700' : 'text-amber-700' }}">
                                {{ $facturas->isNotEmpty() ? 'Facturado' : 'Sin facturar' }}
                            </p>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right">
                        @if ($i->estaAbierta())
                            <form method="POST" action="{{ route('incidencia.resolver', $i->id) }}">
                                @csrf
                                <button type="submit" class="rounded-lg bg-marca-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-marca-800">
                                    Marcar reparada
                                </button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-tabla.tabla>
    </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-incidencias');
            const listado = document.getElementById('listado-incidencias');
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
                    const nuevo = doc.getElementById('listado-incidencias');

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