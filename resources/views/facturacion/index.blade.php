@php
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $colorEstado = ['BORRADOR' => 'gris', 'EMITIDA' => 'ambar', 'COBRADA_PARCIAL' => 'azul', 'COBRADA' => 'verde', 'RECTIFICADA' => 'rojo'];
    $textoEstado = ['BORRADOR' => 'Borrador', 'EMITIDA' => 'Pendiente de cobro', 'COBRADA_PARCIAL' => 'Cobrada en parte', 'COBRADA' => 'Cobrada', 'RECTIFICADA' => 'Rectificada'];
    $cursoTxt = fn ($f) => ($f['formacion'] ?? 'Curso') . ' · ' . $f['codigo_accion'] . '/' . $f['codigo_grupo'];
@endphp

<x-interfaz.layout.app titulo="Facturas" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Facturas" subtitulo="Lo que queda por facturar, borradores, cobros y el histórico" />

    <x-interfaz.panel.avisos />

    <nav aria-label="Pestañas" class="mb-4 flex flex-wrap gap-1">
        @foreach ($pestanas as $clave => [$texto, $cuenta])
            <a href="{{ route('facturacion.index', ['pestana' => $clave]) }}" @if ($pestana === $clave) aria-current="page" @endif
                class="rounded-lg px-3 py-2 text-sm font-semibold {{ $pestana === $clave ? 'bg-marca-950 text-white' : 'text-slate-700 hover:bg-stone-200' }}">
                {{ $texto }} @if ($cuenta !== null)<span class="opacity-70">{{ $cuenta }}</span>@endif
            </a>
        @endforeach
    </nav>

    @if ($series->isEmpty())
        <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">No hay series de factura. Crea la serie del año antes de facturar.</div>
    @endif

    @if ($pestana === 'pendientes')
        <div class="flex flex-col gap-6">
            <x-interfaz.panel.tarjeta titulo="Cursos sin facturar">
                <p class="mb-3 text-sm text-slate-600">Costes del curso por empresa (directos, indirectos y organización). Los salariales no se facturan.</p>
                <x-tabla.tabla :columnas="['Curso', 'Empresa', 'Terminó', ['Importe', 'right'], ['', 'right']]" vacio="Todos los cursos están facturados.">
                    @foreach ($cursos as $f)
                        <tr>
                            <td class="px-4 py-3"><a href="{{ route('curso.visualizar', $f['curso_id']) }}" class="font-semibold text-marca-950 hover:underline">{{ $cursoTxt($f) }}</a></td>
                            <td class="px-4 py-3">{{ $f['empresa'] }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">{{ $f['fecha_fin'] ? \Illuminate\Support\Carbon::parse($f['fecha_fin'])->format('d/m/Y') : '—' }}</td>
                            <td class="px-4 py-3 text-right font-semibold">{{ $euros($f['importe_facturable']) }}</td>
                            <td class="px-4 py-3 text-right">
                                @if ($b = $borradoresCurso[$f['curso_id'] . '-' . $f['empresa_id']] ?? null)
                                    <a href="{{ route('facturacion.ver', $b) }}" class="text-xs font-semibold text-marca-900 hover:underline">Ver borrador #{{ $b }}</a>
                                @else
                                    @include('facturacion._crear', ['accion' => route('facturacion.crearCurso', [$f['curso_id'], $f['empresa_id']])])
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
            @if ($pestana === 'todas')
                <form method="GET" action="{{ route('facturacion.index') }}" class="mb-4 flex items-center gap-2 text-sm">
                    <input type="hidden" name="pestana" value="todas">
                    <label for="anio" class="text-slate-600">Año</label>
                    <select id="anio" name="anio" onchange="this.form.submit()" class="rounded-lg border border-slate-300 bg-white px-3 py-2">
                        @foreach ($anios as $a)<option value="{{ $a }}" @selected($a === $anio)>{{ $a }}</option>@endforeach
                    </select>
                </form>
            @endif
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
</x-interfaz.layout.app>
