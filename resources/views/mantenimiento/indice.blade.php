@php
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
@endphp

<x-interfaz.layout.app titulo="Mantenimiento" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Mantenimiento"
        subtitulo="Equipos en revisión o reparación (no se pueden servir) y revisiones periódicas pendientes" />

    <x-interfaz.panel.avisos />

    <form id="filtros-mantenimiento" method="GET" action="{{ route('mantenimiento.indice') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <input type="hidden" name="filtro" value="{{ $filtro }}" data-fijo>



        <div class="w-36 shrink-0">
            <label for="equipo" class="mb-1 block text-xs font-medium text-slate-700">Equipo</label>
            <input id="equipo" name="equipo" type="search" value="{{ $equipo ?? '' }}" placeholder="Nº de serie..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="articulo"
                label="Artículo"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todos los artículos --"
                :options="$articulosFiltro ?? []"
                :value="$articuloNombre ?? ''"
            />
        </div>

        <div class="w-40 shrink-0">
            <label for="almacen_id" class="mb-1 block text-xs font-medium text-slate-700">Almacén</label>
            <select id="almacen_id" name="almacen_id"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                @foreach ($almacenesFiltro ?? [] as $id => $texto)
                    <option value="{{ $id }}" @selected((string) ($almacenId ?? '') === (string) $id)>{{ $texto }}</option>
                @endforeach
            </select>
        </div>

        @if ($filtro !== 'revision')
            <div class="w-40 shrink-0">
                <label for="tipo" class="mb-1 block text-xs font-medium text-slate-700">Tipo</label>
                <select id="tipo" name="tipo"
                        class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                    <option value="">Todos</option>
                    @foreach ($tipos as $val => $text)
                        <option value="{{ $val }}" @selected(($tipo ?? '') === $val)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>

            <div class="w-40 shrink-0">
                <label for="proveedor_id" class="mb-1 block text-xs font-medium text-slate-700">Proveedor</label>
                <select id="proveedor_id" name="proveedor_id"
                        class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                    <option value="">Todos</option>
                    @foreach ($proveedores as $id => $texto)
                        <option value="{{ $id }}" @selected((string) ($proveedorId ?? '') === (string) $id)>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
        @endif

                <div class="w-32 shrink-0">
            <label for="fecha_desde" class="mb-1 block text-xs font-medium text-slate-700">{{ match ($filtro) { 'revision' => 'Toca', 'historial' => 'Terminado', default => 'Inicio' } }} desde</label>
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

    <div id="listado-mantenimiento">
    <x-interfaz.panel.tarjeta titulo="Equipos">
        <nav aria-label="Filtrar" class="mb-4 flex flex-wrap gap-1">
            @foreach ($pestanas as $clave => [$texto, $cuenta])
                <a href="{{ route('mantenimiento.indice', array_merge(array_filter(request()->except(['filtro', 'page']), fn ($v) => $v !== null && $v !== ''), ['filtro' => $clave])) }}" @if ($filtro === $clave) aria-current="page" @endif
                    class="rounded-lg px-3 py-2 text-sm font-semibold {{ $filtro === $clave ? 'bg-marca-950 text-white' : 'text-slate-700 hover:bg-stone-100' }}">
                    {{ $texto }} <span class="opacity-70">{{ $cuenta }}</span>
                </a>
            @endforeach
        </nav>

        @if ($filtro === 'curso')
            <x-tabla.tabla :columnas="['Equipo', 'Qué se hace', 'Desde', 'Vuelve', ['', 'right']]" :paginacion="$enCurso" vacio="No hay ningún equipo en mantenimiento.">
                @foreach ($enCurso as $u)
                    @php $p = $u->parte; @endphp
                    <tr class="align-top">
                        <td class="px-4 py-3">
                            <a href="{{ route('mantenimiento.unidad', $u->id) }}" class="font-mono font-semibold text-marca-900 hover:underline">{{ $u->numero_serie }}</a>
                            <p class="text-xs text-slate-500">{{ $u->articulo?->nombre }} · {{ $u->almacen?->nombre }}</p>
                        </td>
                        <td class="px-4 py-3">
                            @if ($p)
                                <span class="font-semibold">{{ $p->tipo->texto() }}</span>{{ $p->proveedor ? ' · ' . $p->proveedor->nombre : '' }}
                                @if ($p->descripcion)<p class="text-xs text-slate-600">{{ $p->descripcion }}</p>@endif
                            @else
                                <span class="text-slate-500">En reparación sin parte</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">{{ $p?->fecha_inicio?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if ($p?->fecha_prevista)
                                <span class="{{ $p->vaRetrasado() ? 'font-semibold text-red-700' : '' }}">{{ $p->fecha_prevista->format('d/m/Y') }}</span>
                                @if ($p->vaRetrasado())<p class="text-xs text-red-700">se está retrasando</p>@endif
                            @else
                                <span class="text-slate-400">Sin fecha</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            @include('mantenimiento._formularios', ['u' => $u, 'accion' => 'terminar'])
                        </td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
        @elseif ($filtro === 'revision')
            <p class="mb-3 text-sm text-slate-600">Equipos disponibles cuya revisión periódica ha vencido o vence en los próximos 7 días. Se configura en cada artículo ("Revisar cada").</p>
            <x-tabla.tabla :columnas="['Equipo', 'Última revisión', 'Toca', ['', 'right']]" :paginacion="$revisiones" vacio="No hay revisiones pendientes.">
                @foreach ($revisiones as $u)
                    @php $vencida = $u->proxima_revision->lt(today()); @endphp
                    <tr class="align-top">
                        <td class="px-4 py-3">
                            <a href="{{ route('mantenimiento.unidad', $u->id) }}" class="font-mono font-semibold text-marca-900 hover:underline">{{ $u->numero_serie }}</a>
                            <p class="text-xs text-slate-500">{{ $u->articulo?->nombre }} · {{ $u->almacen?->nombre }}</p>
                        </td>
                        <td class="px-4 py-3">{{ $u->ultima_revision?->format('d/m/Y') ?? 'Nunca' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="{{ $vencida ? 'font-semibold text-red-700' : 'text-amber-700' }}">{{ $u->proxima_revision->format('d/m/Y') }}</span>
                            <p class="text-xs {{ $vencida ? 'text-red-700' : 'text-slate-500' }}">{{ $vencida ? 'vencida' : 'esta semana' }}</p>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-start justify-end gap-2">
                                <form method="POST" action="{{ route('mantenimiento.revisar', $u->id) }}">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-marca-900 hover:bg-stone-50">Revisada, todo bien</button>
                                </form>
                                @include('mantenimiento._formularios', ['u' => $u, 'accion' => 'abrir'])
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
        @else
            <x-tabla.tabla :columnas="['Terminado', 'Equipo', 'Qué se hizo', 'Resultado', ['Coste', 'right']]" :paginacion="$historial" vacio="Todavía no se ha terminado ningún mantenimiento.">
                @foreach ($historial as $m)
                    <tr class="align-top">
                        <td class="px-4 py-3 whitespace-nowrap">{{ $m->fecha_fin->format('d/m/Y') }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('mantenimiento.unidad', $m->articulo_serie_id) }}" class="font-mono font-semibold text-marca-900 hover:underline">{{ $m->unidad?->numero_serie }}</a>
                            <p class="text-xs text-slate-500">{{ $m->unidad?->articulo?->nombre }}</p>
                        </td>
                        <td class="px-4 py-3">{{ $m->tipo->texto() }}{{ $m->proveedor ? ' · ' . $m->proveedor->nombre : '' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $m->resultado ?? '—' }}</td>
                        <td class="px-4 py-3 text-right">{{ (float) $m->coste > 0 ? $euros($m->coste) : '—' }}</td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
            @if ($historial->isNotEmpty())
                <p class="mt-3 text-right text-sm text-slate-600">Coste de lo mostrado: <strong>{{ $euros($historial->sum('coste')) }}</strong></p>
            @endif
        @endif
    </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-mantenimiento');
            const listado = document.getElementById('listado-mantenimiento');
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
                    const nuevo = doc.getElementById('listado-mantenimiento');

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