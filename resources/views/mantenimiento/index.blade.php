@php
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
@endphp

<x-interfaz.layout.app titulo="Mantenimiento" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Mantenimiento"
        subtitulo="Equipos en revisión o reparación (no se pueden servir) y revisiones periódicas pendientes" />

    <x-interfaz.panel.avisos />

    <x-interfaz.panel.tarjeta titulo="Equipos">
        <nav aria-label="Filtrar" class="mb-4 flex flex-wrap gap-1">
            @foreach ($pestanas as $clave => [$texto, $cuenta])
                <a href="{{ route('mantenimiento.index', ['filtro' => $clave]) }}" @if ($filtro === $clave) aria-current="page" @endif
                    class="rounded-lg px-3 py-2 text-sm font-semibold {{ $filtro === $clave ? 'bg-marca-950 text-white' : 'text-slate-700 hover:bg-stone-100' }}">
                    {{ $texto }} <span class="opacity-70">{{ $cuenta }}</span>
                </a>
            @endforeach
        </nav>

        @if ($filtro === 'curso')
            <x-tabla.tabla :columnas="['Equipo', 'Qué se hace', 'Desde', 'Vuelve', ['', 'right']]" vacio="No hay ningún equipo en mantenimiento.">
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
            <x-tabla.tabla :columnas="['Equipo', 'Última revisión', 'Toca', ['', 'right']]" vacio="No hay revisiones pendientes.">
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
            <x-tabla.tabla :columnas="['Terminado', 'Equipo', 'Qué se hizo', 'Resultado', ['Coste', 'right']]" vacio="Todavía no se ha terminado ningún mantenimiento.">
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
</x-interfaz.layout.app>
