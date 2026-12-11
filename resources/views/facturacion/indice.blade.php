@php
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $colorEstado = ['BORRADOR' => 'gris', 'EMITIDA' => 'ambar', 'COBRADA_PARCIAL' => 'azul', 'COBRADA' => 'verde', 'RECTIFICADA' => 'rojo'];
    $textoEstado = ['BORRADOR' => 'Borrador', 'EMITIDA' => 'Pendiente de cobro', 'COBRADA_PARCIAL' => 'Cobrada en parte', 'COBRADA' => 'Cobrada', 'RECTIFICADA' => 'Rectificada'];
    $cursoTxt = fn ($f) => ($f['formacion'] ?? 'Curso') . ' · ' . $f['codigo_accion'] . '/' . $f['codigo_grupo'];
@endphp

<x-interfaz.layout.app titulo="Facturas" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Facturas" subtitulo="Lo que queda por facturar, borradores, cobros y el histórico" />

    <x-interfaz.panel.avisos />

    <form id="filtros-facturas" method="GET" action="{{ route('facturacion.indice') }}"
          class="mb-6 flex flex-wrap xl:flex-nowrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">

        <input type="hidden" name="pestana" value="{{ $pestana }}" data-fijo>

        @if ($pestana === 'todas')
            <div class="w-24 shrink-0">
                <label for="anio" class="mb-1 block text-xs font-medium text-slate-700">Año</label>
                <select id="anio" name="anio" data-fijo
                        class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                    @foreach ($anios as $a)<option value="{{ $a }}" @selected($a === $anio)>{{ $a }}</option>@endforeach
                </select>
            </div>
        @endif

        @if ($pestana !== 'pendientes')
            <div class="w-32 shrink-0">
                <label for="fecha_desde" class="mb-1 block text-xs font-medium text-slate-700">Emitida desde</label>
                <input id="fecha_desde" name="fecha_desde" type="date" value="{{ $fDesde ?? '' }}"
                       class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
            </div>
            <div class="w-32 shrink-0">
                <label for="fecha_hasta" class="mb-1 block text-xs font-medium text-slate-700">Hasta</label>
                <input id="fecha_hasta" name="fecha_hasta" type="date" value="{{ $fHasta ?? '' }}"
                       class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
            </div>
            <div class="w-32 shrink-0">
                <label for="numero" class="mb-1 block text-xs font-medium text-slate-700">Nº factura</label>
                <input id="numero" name="numero" type="search" value="{{ $numeroTexto ?? '' }}" placeholder="F-2026-00012"
                       class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
            </div>
        @endif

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
                name="formacion_nombre"
                label="Nombre Formación"
                placeholder="Escribe o selecciona..."
                texto-todos="-- Todas las formaciones --"
                :options="$formacionesFiltro ?? []"
                :value="$formacionNombre ?? ''"
            />
        </div>

        <div class="w-24 shrink-0">
            <label for="codigo_accion" class="mb-1 block text-xs font-medium text-slate-700">Cód. Acción</label>
            <input id="codigo_accion" name="codigo_accion" type="search" value="{{ $codigoAccion ?? '' }}" placeholder="Código..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        <div class="w-24 shrink-0">
            <label for="codigo_grupo" class="mb-1 block text-xs font-medium text-slate-700">Cód. Grupo</label>
            <input id="codigo_grupo" name="codigo_grupo" type="search" value="{{ $codigoGrupo ?? '' }}" placeholder="Grupo..."
                   class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-marca-700">
        </div>

        @if (in_array($pestana, ['cobro', 'todas'], true))
            <div class="flex shrink-0 items-center pb-1.5">
                <label class="flex items-center gap-1.5 text-sm text-slate-700">
                    <input type="checkbox" name="vencidas" value="1" @checked($soloVencidas ?? false)
                           class="rounded border-slate-300 text-marca-800 focus:ring-marca-700"> Solo vencidas
                </label>
            </div>
        @endif

        <div class="flex shrink-0 items-center">
            <button type="button" id="limpiar-filtros" title="Quitar filtros"
                    class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                Limpiar
            </button>
        </div>
    </form>

    <div id="listado-facturas">
    <nav aria-label="Pestañas" class="mb-4 flex flex-wrap gap-1">
        @foreach ($pestanas as $clave => [$nombrePestana, $cuenta])
            <a href="{{ route('facturacion.indice', array_merge(array_filter(request()->except(['pestana', 'page']), fn ($v) => $v !== null && $v !== ''), ['pestana' => $clave])) }}" @if ($pestana === $clave) aria-current="page" @endif
                class="rounded-lg px-3 py-2 text-sm font-semibold {{ $pestana === $clave ? 'bg-marca-950 text-white' : 'text-slate-700 hover:bg-stone-200' }}">
                {{ $nombrePestana }} @if ($cuenta !== null)<span class="opacity-70">{{ $cuenta }}</span>@endif
            </a>
        @endforeach
    </nav>

    @if ($series->isEmpty())
        <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">No hay series de factura. Crea la serie del año antes de facturar.</div>
    @endif

    @if ($pestana === 'pendientes')
        <div class="flex flex-col gap-6">
            <x-interfaz.panel.tarjeta titulo="Cursos sin facturar">
                <p class="mb-3 text-sm text-slate-600">Cursos finalizados con presupuesto. Solo se pueden facturar los aceptados.</p>
                <x-tabla.tabla :columnas="['Curso', 'Empresa', 'Terminó', 'Presupuesto', ['Importe', 'right'], ['', 'right']]" vacio="No hay cursos finalizados con presupuesto pendientes de facturar.">
                    @foreach ($cursos as $f)
                        <tr>
                            <td class="px-4 py-3"><a href="{{ route('curso.visualizar', $f['curso_id']) }}" class="font-semibold text-marca-950 hover:underline">{{ $cursoTxt($f) }}</a></td>
                            <td class="px-4 py-3">{{ $f['empresa'] }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">{{ $f['fecha_fin'] ? \Illuminate\Support\Carbon::parse($f['fecha_fin'])->format('d/m/Y') : '—' }}</td>
                            <td class="px-4 py-3">
                                <x-interfaz.panel.etiqueta :color="$f['presupuesto_estado'] === 'ACEPTADO' ? 'verde' : 'gris'">{{ ucfirst(mb_strtolower($f['presupuesto_estado'])) }}</x-interfaz.panel.etiqueta>
                                <p class="mt-1 text-xs text-slate-500">{{ $f['presupuesto_numero'] }}</p>
                                @if ($f['presupuesto_estado'] === 'ACEPTADO')
                                    <p class="mt-1 text-xs text-slate-600">
                                        Curso:
                                        <a href="{{ route('curso.visualizar', $f['curso_id']) }}" class="font-semibold text-marca-900 hover:underline">{{ $cursoTxt($f) }}</a>
                                    </p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-semibold">{{ $euros($f['importe_facturable']) }}</td>
                            <td class="px-4 py-3 text-right">
                                @if ($b = $borradoresCurso[$f['curso_id'] . '-' . $f['empresa_id']] ?? null)
                                    <a href="{{ route('facturacion.ver', $b) }}" class="text-xs font-semibold text-marca-900 hover:underline">Ver borrador #{{ $b }}</a>
                                @elseif ($f['presupuesto_estado'] === 'ACEPTADO')
                                    @include('facturacion._crear', ['accion' => route('facturacion.crearCurso', [$f['curso_id'], $f['empresa_id']]), 'texto' => 'Facturar'])
                                @else
                                    <span class="text-xs text-slate-500">Pendiente de aceptar</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-tabla.tabla>
            </x-interfaz.panel.tarjeta>

            <x-interfaz.panel.tarjeta titulo="Alquiler de material">
                <p class="mb-3 text-sm text-slate-600">Material retornable servido a los cursos. Si el curso tiene varias empresas, se reparte por alumnos. Coste directo, con el IVA del artículo.</p>
                <x-tabla.tabla :columnas="['Curso', 'Empresa', ['Parte', 'right'], ['Importe', 'right'], ['', 'right']]" vacio="No hay alquiler de material pendiente.">
                    @foreach ($alquiler as $c)
                        @foreach ($c['empresas'] as $e)
                            <tr>
                                <td class="px-4 py-3">
                                    @if ($loop->first)
                                        <a href="{{ route('curso.visualizar', $c['curso_id']) }}" class="font-semibold text-marca-950 hover:underline">{{ $cursoTxt($c) }}</a>
                                        <p class="text-xs text-slate-500">Pedidos {{ collect($c['empresas'])->flatMap(fn ($x) => $x['peticiones'])->unique()->map(fn ($p) => '#' . $p)->implode(', ') }}</p>
                                        @if (count($c['empresas']) > 1)
                                            <div class="mt-2">@include('facturacion._crear', ['accion' => route('facturacion.crearAlquiler', $c['curso_id']), 'texto' => 'Una por empresa'])</div>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $e['empresa'] }}</td>
                                <td class="px-4 py-3 text-right text-slate-600">{{ count($c['empresas']) > 1 ? rtrim(rtrim(number_format($e['parte_pct'], 2, ',', ''), '0'), ',') . ' %' : '—' }}</td>
                                <td class="px-4 py-3 text-right font-semibold">{{ $euros($e['base']) }}</td>
                                <td class="px-4 py-3">@include('facturacion._crear', ['accion' => route('facturacion.crearAlquiler', $c['curso_id']), 'empresaId' => $e['empresa_id']])</td>
                            </tr>
                        @endforeach
                    @endforeach
                </x-tabla.tabla>
            </x-interfaz.panel.tarjeta>

            <x-interfaz.panel.tarjeta titulo="Cargos por incidencias">
                <p class="mb-3 text-sm text-slate-600">Material dañado o perdido. Factura aparte y como coste «Otro»: no es bonificable.</p>
                <x-tabla.tabla :columnas="['Curso', 'Empresa', 'Incidencias', ['Importe', 'right'], ['', 'right']]" vacio="No hay cargos pendientes.">
                    @foreach ($cargos as $c)
                        <tr>
                            <td class="px-4 py-3"><a href="{{ route('curso.visualizar', $c['curso_id']) }}" class="font-semibold text-marca-950 hover:underline">{{ $cursoTxt($c) }}</a></td>
                            <td class="px-4 py-3">{{ $c['empresa'] }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                @foreach ($c['incidencias'] as $i)
                                    <p>{{ $i['cantidad'] }} × {{ $i['articulo'] }}{{ $i['numero_serie'] ? ' (' . $i['numero_serie'] . ')' : '' }} · {{ $euros($i['importe']) }}</p>
                                @endforeach
                            </td>
                            <td class="px-4 py-3 text-right font-semibold">{{ $euros($c['base']) }}</td>
                            <td class="px-4 py-3">@include('facturacion._crear', ['accion' => route('facturacion.crearCargos', $c['curso_id']), 'empresaId' => $c['empresa_id']])</td>
                        </tr>
                    @endforeach
                </x-tabla.tabla>
            </x-interfaz.panel.tarjeta>
        </div>
    @else
        <x-interfaz.panel.tarjeta :titulo="$pestanas[$pestana][0]">
            <x-tabla.tabla :columnas="['Factura', 'Cliente', 'Curso', 'Fecha', ['Total', 'right'], ['Pendiente', 'right'], 'Estado']" vacio="No hay facturas aquí.">
                @foreach ($facturas as $f)
                    @php $pendiente = max(0, (float) $f->total - (float) $f->cobrado); @endphp
                    <tr class="hover:bg-stone-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('facturacion.ver', $f->id) }}" class="font-mono font-semibold text-marca-900 hover:underline">{{ $f->numero_completo ?? 'Borrador #' . $f->id }}</a>
                            @if ($f->tipo->value === 'RECTIFICATIVA')<p class="text-xs text-red-700">Rectificativa</p>@endif
                        </td>
                        <td class="px-4 py-3">{{ $f->cliente_nombre ?? $f->empresa?->nombre }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $f->curso ? $f->curso->codigo_accion . '/' . $f->curso->codigo_grupo : '—' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">{{ $f->fecha_emision?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-4 py-3 text-right font-semibold">{{ $euros($f->total) }}</td>
                        <td class="px-4 py-3 text-right {{ $pendiente > 0 && $f->estado->value !== 'BORRADOR' ? 'font-semibold text-amber-700' : 'text-slate-400' }}">
                            {{ in_array($f->estado->value, ['EMITIDA', 'COBRADA_PARCIAL']) ? $euros($pendiente) : '—' }}
                        </td>
                        <td class="px-4 py-3">
                            <x-interfaz.panel.etiqueta :color="$colorEstado[$f->estado->value] ?? 'gris'">{{ $textoEstado[$f->estado->value] ?? $f->estado->value }}</x-interfaz.panel.etiqueta>
                            @if ($f->fecha_vencimiento && in_array($f->estado->value, ['EMITIDA', 'COBRADA_PARCIAL']) && $f->fecha_vencimiento->lt(today()))
                                <p class="text-xs font-semibold text-red-700">vencida</p>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
            @if ($facturas->isNotEmpty())
                <p class="mt-3 text-right text-sm text-slate-600">Total: <strong>{{ $euros($facturas->sum('total')) }}</strong></p>
            @endif
        </x-interfaz.panel.tarjeta>
    @endif
    </div>

    <script>
        (() => {
            const form = document.getElementById('filtros-facturas');
            const listado = document.getElementById('listado-facturas');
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
                    const nuevo = doc.getElementById('listado-facturas');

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
                if (e.target.name !== 'anio') programar();
            });

            form.addEventListener('change', (e) => {
                if (e.target.name === 'anio') {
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
                form.querySelectorAll('input:not([data-fijo]), select:not([data-fijo])').forEach(campo => {
                    if (campo.type === 'checkbox') campo.checked = false;
                    else campo.value = '';
                });
                clearTimeout(temporizador);
                recargarListado();
            });
        })();
    </script>
</x-interfaz.layout.app>