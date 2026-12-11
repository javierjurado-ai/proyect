@php
    $colorEstado = ['PENDIENTE' => 'ambar', 'EN_PROCESO' => 'azul', 'COMPLETADA' => 'verde', 'CANCELADA' => 'rojo'];
    $hoy = today();
@endphp

<x-interfaz.layout.app titulo="Traspasos entre almacenes" :rol="$rol" :usuario="$nombre" :contadores="['traspasos' => $porEnviar ?: null]">

    <x-interfaz.panel.cabecera titulo="Traspasos entre almacenes" subtitulo="Material que otros almacenes te piden y lo que tú les pides a ellos">
        <x-slot:acciones>
            <a href="{{ route('traspaso.formularioTraspaso', ['destino' => $almacen?->id]) }}" class="inline-flex items-center rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">+ Pedir a otro almacén</a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />

    @if (! $almacen)
        <p class="rounded-lg border border-dashed border-slate-300 py-10 text-center text-slate-500">No hay almacenes dados de alta.</p>
    @else
        <form id="filtros-traspasos" method="GET" action="{{ route('traspaso.indice') }}"
              class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

            <input type="hidden" name="lado" value="{{ $lado }}" data-fijo>

            @if ($misAlmacenes->count() > 1)
                <div class="w-40 shrink-0">
                    <label for="almacen_id" class="mb-1 block text-xs font-medium text-slate-700">Ver como</label>
                    <select id="almacen_id" name="almacen_id" data-fijo
                            class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                        @foreach ($misAlmacenes as $a)
                            <option value="{{ $a->id }}" @selected($a->id === $almacen->id)>{{ $a->nombre }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <input type="hidden" name="almacen_id" value="{{ $almacen->id }}" data-fijo>
            @endif



            <div class="min-w-32 flex-1">
                <x-formulario.buscador-desplegable
                    name="otro_almacen"
                    :label="$lado === 'pedido' ? 'Se lo pides a' : 'Lo pide'"
                    placeholder="Escribe o selecciona..."
                    texto-todos="-- Todos los almacenes --"
                    :options="$almacenesFiltro ?? []"
                    :value="$otroAlmacen ?? ''"
                />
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
                <label for="material" class="mb-1 block text-xs font-medium text-slate-700">Material</label>
                <input id="material" name="material" type="search" value="{{ $materialTexto ?? '' }}" placeholder="Artículo..."
                       class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
            </div>

            <div class="w-36 shrink-0">
                <label for="estado" class="mb-1 block text-xs font-medium text-slate-700">Estado</label>
                <select id="estado" name="estado"
                        class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                    <option value="">Todos</option>
                    @foreach ($estadosFiltro ?? ['PENDIENTE' => 'Pendiente', 'EN_PROCESO' => 'Enviado en parte', 'COMPLETADA' => 'Recibido', 'CANCELADA' => 'Cancelada'] as $val => $text)
                        <option value="{{ $val }}" @selected(($estado ?? '') === $val)>{{ $text }}</option>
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

        <div id="listado-traspasos">
        <nav aria-label="Dirección" class="mb-6 grid gap-3 sm:grid-cols-2">
            @foreach (['mepiden' => ['Me piden', $porEnviar ? $porEnviar . ' por enviar desde ' . $almacen->nombre : 'Nada por enviar'],
                       'pedido'  => ['He pedido', $enCamino ? $enCamino . ' pendientes de llegar a ' . $almacen->nombre : 'Nada pendiente de llegar']] as $clave => [$titulo, $sub])
                <a href="{{ route('traspaso.indice', array_merge(array_filter(request()->except(['lado', 'almacen_id', 'otro_almacen', 'page']), fn ($v) => $v !== null && $v !== ''), ['almacen_id' => $almacen->id, 'lado' => $clave])) }}" @if ($lado === $clave) aria-current="page" @endif
                    class="rounded-xl border-2 px-4 py-3 {{ $lado === $clave ? 'border-marca-950 bg-marca-950 text-white' : 'border-stone-200 bg-white text-slate-800 hover:border-stone-300' }}">
                    <span class="block font-bold">{{ $titulo }}</span>
                    <span class="mt-1 block text-sm opacity-85">{{ $sub }}</span>
                </a>
            @endforeach
        </nav>

        <x-interfaz.panel.tarjeta :titulo="$lado === 'pedido' ? 'Lo que has pedido a otros almacenes' : 'Lo que te piden otros almacenes'">
            <x-tabla.tabla :columnas="['Traspaso', $lado === 'pedido' ? 'Se lo pides a' : 'Lo pide', 'Material', 'Se necesita', 'Estado', ['Acción', 'right']]" :paginacion="$traspasos"
                :vacio="$lado === 'pedido' ? 'No has pedido nada a otros almacenes.' : 'Ningún almacén te ha pedido material.'">
                @foreach ($traspasos as $t)
                    @php
                        $abierto = in_array($t->estado->value, ['PENDIENTE', 'EN_PROCESO']);
                        $dias = $t->fecha_necesaria ? $hoy->diffInDays($t->fecha_necesaria, false) : null;
                        $material = $t->peticionProductos->map(fn ($l) => $l->cantidad . ' ' . mb_strtolower($l->articulo?->nombre ?? $l->producto))->implode(', ');
                        $curso = $t->curso?->formacion?->nombre;
                    @endphp
                    <tr class="hover:bg-stone-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('pedidosLogistica.visualizar', $t->id) }}" class="font-semibold text-marca-950 hover:underline">TR-{{ $t->id }}</a>
                            <p class="text-xs text-slate-500">{{ $curso ? 'Para el curso ' . $curso : ($t->observaciones ?: 'Reposición') }}</p>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $lado === 'pedido' ? $t->almacen?->nombre : $t->almacenDestino?->nombre }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ $material }}</td>
                        <td class="px-4 py-3">
                            <span class="{{ $abierto && $dias !== null && $dias <= 2 ? 'font-bold text-amber-700' : '' }}">{{ $t->fecha_necesaria?->format('d/m/Y') ?? 'Sin fecha' }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <x-interfaz.panel.etiqueta :color="$colorEstado[$t->estado->value] ?? 'gris'">
                                {{ match ($t->estado->value) { 'PENDIENTE' => $lado === 'pedido' ? 'Esperando envío' : 'Pendiente de enviar', 'EN_PROCESO' => 'Enviado en parte', 'COMPLETADA' => 'Recibido', default => ucfirst(strtolower($t->estado->value)) } }}
                            </x-interfaz.panel.etiqueta>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('pedidosLogistica.visualizar', $t->id) }}"
                                class="inline-flex items-center rounded-lg px-3 py-2 text-sm font-semibold {{ $abierto && $lado === 'mepiden' ? 'bg-marca-800 text-white hover:bg-marca-900' : 'border border-stone-300 bg-white text-marca-900 hover:bg-stone-50' }}">
                                {{ $abierto && $lado === 'mepiden' ? 'Enviar' : 'Ver' }}
                            </a>
                        </td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
        </x-interfaz.panel.tarjeta>
        </div>

        <script>
            (() => {
                const form = document.getElementById('filtros-traspasos');
                const listado = document.getElementById('listado-traspasos');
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
                        const nuevo = doc.getElementById('listado-traspasos');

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

                form.addEventListener('input', (e) => {
                    if (e.target.name !== 'almacen_id') programar();
                });

                form.addEventListener('change', (e) => {
                    if (e.target.name === 'almacen_id') {
                        form.submit();
                        return;
                    }
                    programar();
                });

                form.addEventListener('submit', (e) => {
                    e.preventDefault();
                    clearTimeout(temporizador);
                    recargarListado();
                });

                limpiar.addEventListener('click', () => {
                    form.querySelectorAll('input:not([data-fijo]), select:not([data-fijo])').forEach(campo => { campo.value = ''; });
                    clearTimeout(temporizador);
                    recargarListado();
                });
            })();
        </script>

    @endif

</x-interfaz.layout.app>