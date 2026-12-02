@php
    $nombreCurso = fn ($c) => $c?->formacion?->nombre ?? ($c ? 'Curso ' . $c->codigo_accion . '/' . $c->codigo_grupo : 'Sin curso');
    $colorTipo = ['DANADO' => 'rojo', 'INCOMPLETO' => 'ambar', 'PERDIDO' => 'gris'];
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
@endphp

<x-interfaz.layout.app titulo="Incidencias" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera titulo="Incidencias"
        subtitulo="Material dañado, incompleto o perdido en las devoluciones. Se registran al confirmar una devolución." />

    <x-interfaz.panel.avisos />

    <x-interfaz.panel.tarjeta titulo="Listado">
        <nav aria-label="Filtrar incidencias" class="mb-4 flex flex-wrap gap-1">
            @foreach ($pestanas as $clave => [$texto, $cuenta])
                <a href="{{ route('incidencia.index', ['filtro' => $clave]) }}" @if ($filtro === $clave) aria-current="page" @endif
                    class="rounded-lg px-3 py-2 text-sm font-semibold {{ $filtro === $clave ? 'bg-marca-950 text-white' : 'text-slate-700 hover:bg-stone-100' }}">
                    {{ $texto }} <span class="opacity-70">{{ $cuenta }}</span>
                </a>
            @endforeach
        </nav>

        <x-tabla.tabla :columnas="['Fecha', 'Material', 'Incidencia', 'Pedido', ['Cargo', 'right'], '']"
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
</x-interfaz.layout.app>
