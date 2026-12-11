@php
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
@endphp

<x-interfaz.layout.app titulo="Compras" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Compras"
        :subtitulo="$rol === 'LOGISTA' ? 'Facturas de proveedor que has registrado tú' : 'Facturas recibidas de proveedores'">
        <x-slot:acciones>
            <a href="{{ route('compra.formularioCompra') }}" class="inline-flex items-center rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">+ Registrar compra</a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-interfaz.panel.metrica titulo="Sin pagar" :valor="$resumen['sinPagar']" :tono="$resumen['sinPagar'] ? 'aviso' : 'ok'" />
        <x-interfaz.panel.metrica titulo="Vencen esta semana" :valor="$resumen['vencenSemana']" :tono="$resumen['vencenSemana'] ? 'alerta' : 'normal'" />
        <x-interfaz.panel.metrica titulo="Importe pendiente" :valor="$euros($resumen['pendiente'])" />
        <x-interfaz.panel.metrica titulo="Registradas este mes" :valor="$resumen['esteMes']" />
    </div>

    <form id="filtros-compras" method="GET" action="{{ route('compra.indice') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <input type="hidden" name="estado" value="{{ $filtro }}" data-fijo>



        <div class="w-32 shrink-0">
            <label for="numero_factura" class="mb-1 block text-xs font-medium text-slate-700">Nº factura</label>
            <input id="numero_factura" name="numero_factura" type="search" value="{{ $numeroFactura ?? '' }}" placeholder="Número..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="min-w-32 flex-1">
            <x-formulario.buscador-desplegable
                name="proveedor"
                label="Proveedor"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todos los proveedores --"
                :options="$proveedoresFiltro ?? []"
                :value="$proveedorTexto ?? ''"
            />
        </div>
        <div class="w-40 shrink-0">
            <label for="vencimiento" class="mb-1 block text-xs font-medium text-slate-700">Vencimiento</label>
            <select id="vencimiento" name="vencimiento"
                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Todos</option>
                <option value="vencidas" @selected(($vencimiento ?? '') === 'vencidas')>Vencidas</option>
                <option value="semana" @selected(($vencimiento ?? '') === 'semana')>Vencen esta semana</option>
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

    <div id="listado-compras">
    <x-interfaz.panel.tarjeta titulo="Facturas de compra">
        <nav aria-label="Filtrar por estado" class="mb-4 flex flex-wrap gap-1">
            @foreach ($pestanas as $clave => [$texto, $cuenta])
                <a href="{{ route('compra.indice', array_merge(array_filter(request()->except('estado'), fn ($v) => $v !== null && $v !== ''), ['estado' => $clave])) }}" @if ($filtro === $clave) aria-current="page" @endif
                    class="rounded-lg px-3 py-2 text-sm font-semibold {{ $filtro === $clave ? 'bg-marca-950 text-white' : 'text-slate-700 hover:bg-stone-100' }}">
                    {{ $texto }} <span class="opacity-70">{{ $cuenta }}</span>
                </a>
            @endforeach
        </nav>

        <x-tabla.tabla :columnas="['Factura', 'Proveedor', 'Fecha', 'Vence', ['Total', 'right'], 'Estado', ['Acciones', 'right']]" vacio="No hay compras en este estado.">
            @foreach ($compras as $f)
                @php
                    $pendiente = $f->estado->value === 'PENDIENTE';
                    $vencida = $pendiente && $f->fecha_vencimiento && $f->fecha_vencimiento->lt(today());
                @endphp
                <tr class="hover:bg-stone-50">
                    <td class="px-4 py-3">
                        <a href="{{ route('compra.visualizar', $f->id) }}" class="font-semibold text-marca-900 hover:underline">{{ $f->numero_factura }}</a>
                        <p class="text-xs text-slate-500">{{ $f->lineas->pluck('concepto')->take(2)->implode(', ') }}{{ $f->lineas->count() > 2 ? '…' : '' }}</p>
                    </td>
                    <td class="px-4 py-3 text-slate-700">{{ $f->empresa?->nombre ?? ($f->docente ? trim($f->docente->nombre . ' ' . $f->docente->primer_apellido) : $f->proveedor_nombre) }}</td>
                    <td class="px-4 py-3">{{ $f->fecha->format('d/m/Y') }}</td>
                    <td class="px-4 py-3 {{ $vencida ? 'font-bold text-red-700' : '' }}">{{ $f->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</td>
                    <td class="px-4 py-3 text-right font-semibold">{{ $euros($f->total) }}</td>
                    <td class="px-4 py-3">
                        <x-interfaz.panel.etiqueta :color="match ($f->estado->value) { 'PAGADA' => 'verde', 'ANULADA' => 'gris', default => $vencida ? 'rojo' : 'ambar' }">
                            {{ match ($f->estado->value) { 'PAGADA' => 'Pagada' . ($f->fecha_pago ? ' ' . $f->fecha_pago->format('d/m') : ''), 'ANULADA' => 'Anulada', default => $vencida ? 'Vencida' : 'Sin pagar' } }}
                        </x-interfaz.panel.etiqueta>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <div class="inline-flex items-center gap-2">
                            <a href="{{ route('compra.visualizar', $f->id) }}" class="rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm font-semibold text-marca-900 hover:bg-stone-50">Ver</a>
                            @if ($pendiente)
                                <form method="POST" action="{{ route('compra.pagar', $f->id) }}" onsubmit="return confirm('¿Marcar la factura {{ $f->numero_factura }} como pagada hoy?')">
                                    @csrf
                                    <input type="hidden" name="fecha_pago" value="{{ today()->toDateString() }}">
                                    <button type="submit" class="rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm font-semibold text-marca-900 hover:bg-stone-50">Marcar pagada</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-tabla.tabla>
    </x-interfaz.panel.tarjeta>
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-compras');
            const listado = document.getElementById('listado-compras');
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
                    const nuevo = doc.getElementById('listado-compras');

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