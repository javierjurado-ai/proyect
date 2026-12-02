@php
    $textoEstado = ['DISPONIBLE' => 'Disponible', 'PRESTADO' => 'Prestado a un curso', 'EN_REPARACION' => 'En mantenimiento', 'BAJA' => 'Dado de baja'];
    $colorEstado = ['DISPONIBLE' => 'verde', 'PRESTADO' => 'ambar', 'EN_REPARACION' => 'azul', 'BAJA' => 'gris'];
    $textoMov = ['SALIDA_CURSO' => 'Sale a un curso', 'DEVOLUCION_CURSO' => 'Vuelve del curso', 'TRASPASO' => 'Traspaso', 'ENTRADA_COMPRA' => 'Entra por compra', 'AJUSTE' => 'Ajuste', 'BAJA' => 'Baja'];
    $nombreCurso = fn ($c) => $c?->formacion?->nombre ?? ($c ? 'Curso ' . $c->codigo_accion . '/' . $c->codigo_grupo : null);
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $estado = $unidad->estado->value;
@endphp

<x-interfaz.layout.app :titulo="$unidad->numero_serie" :rol="$rol" :usuario="$nombre">

    <a href="{{ route('articulo.visualizar', $unidad->articulo_id) }}" class="mb-4 inline-block text-sm font-semibold text-marca-900 hover:underline">← {{ $unidad->articulo?->nombre }}</a>

    <x-interfaz.panel.cabecera :titulo="$unidad->numero_serie" :subtitulo="$unidad->articulo?->nombre . ' · historial del equipo'">
        <x-slot:acciones>
            <x-interfaz.panel.etiqueta :color="$colorEstado[$estado] ?? 'gris'" class="px-3 py-1 text-sm">{{ $textoEstado[$estado] ?? $estado }}</x-interfaz.panel.etiqueta>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />

    <dl class="mb-6 grid gap-px overflow-hidden rounded-xl border border-stone-200 bg-stone-200 sm:grid-cols-2 lg:grid-cols-5">
        <div class="bg-white px-4 py-3"><dt class="text-xs text-slate-500">Dónde está</dt>
            <dd class="mt-1 text-sm font-semibold">{{ $estado === 'PRESTADO' ? $nombreCurso($unidad->curso) : ($unidad->almacen?->nombre ?? '—') }}</dd></div>
        <div class="bg-white px-4 py-3"><dt class="text-xs text-slate-500">Alta</dt>
            <dd class="mt-1 text-sm font-semibold">{{ $unidad->fecha_alta ? \Illuminate\Support\Carbon::parse($unidad->fecha_alta)->format('d/m/Y') : '—' }}</dd></div>
        <div class="bg-white px-4 py-3"><dt class="text-xs text-slate-500">Veces alquilado</dt><dd class="mt-1 text-sm font-semibold">{{ $vecesFuera }}</dd></div>
        <div class="bg-white px-4 py-3"><dt class="text-xs text-slate-500">Coste de mantenimiento</dt><dd class="mt-1 text-sm font-semibold">{{ $euros($costeTotal) }}</dd></div>
        <div class="bg-white px-4 py-3"><dt class="text-xs text-slate-500">Próxima revisión</dt>
            <dd class="mt-1 text-sm font-semibold {{ $proximaRevision && $proximaRevision->lt(today()) ? 'text-red-700' : '' }}">
                {{ $proximaRevision ? $proximaRevision->format('d/m/Y') . ($proximaRevision->lt(today()) ? ' (vencida)' : '') : 'Sin revisión periódica' }}
            </dd></div>
    </dl>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-interfaz.panel.tarjeta titulo="Historial" class="lg:col-span-2">
            @if ($historia->isEmpty())
                <p class="text-sm text-slate-500">Todavía no tiene movimientos.</p>
            @else
                <ol class="flex flex-col gap-4 text-sm">
                    @foreach ($historia as $h)
                        @php $d = $h['dato']; @endphp
                        <li class="flex gap-3">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ ['movimiento' => 'bg-slate-400', 'incidencia' => 'bg-red-600', 'mantenimiento' => 'bg-sky-600'][$h['clase']] }}"></span>
                            <div>
                                @if ($h['clase'] === 'movimiento')
                                    <strong>{{ $textoMov[$d->tipo->value] ?? $d->tipo->value }}</strong>
                                    @if ($d->curso) · {{ $nombreCurso($d->curso) }} @endif
                                    @if ($d->tipo->value === 'TRASPASO') · {{ $d->almacenOrigen?->nombre }} → {{ $d->almacenDestino?->nombre }} @endif
                                    @if ($d->peticiones_logistica_id)
                                        · <a href="{{ route('pedidosLogistica.visualizar', $d->peticiones_logistica_id) }}" class="text-marca-900 hover:underline">pedido #{{ $d->peticiones_logistica_id }}</a>
                                    @endif
                                    <p class="text-slate-500">{{ $d->fecha->format('d/m/Y') }}{{ in_array($d->tipo->value, ['AJUSTE', 'BAJA']) && $d->observaciones ? ' · ' . $d->observaciones : '' }}</p>
                                @elseif ($h['clase'] === 'incidencia')
                                    <strong class="text-red-800">Incidencia: {{ $d->tipo->texto() }}</strong>
                                    @if ($d->descripcion) · {{ $d->descripcion }} @endif
                                    <p class="text-slate-500">
                                        {{ $d->fecha->format('d/m/Y') }} · {{ $nombreCurso($d->peticionLogistica?->curso) }}
                                        @if ($d->tieneCargo()) · cargo {{ $euros($d->importe_cargo) }} @endif
                                    </p>
                                @else
                                    <strong class="text-sky-800">Mantenimiento: {{ $d->tipo->texto() }}</strong>
                                    @if ($d->proveedor) · {{ $d->proveedor->nombre }} @endif
                                    @if ($d->descripcion) · {{ $d->descripcion }} @endif
                                    <p class="text-slate-500">
                                        {{ $d->fecha_inicio->format('d/m/Y') }}
                                        @if ($d->fecha_fin)
                                            → {{ $d->fecha_fin->format('d/m/Y') }}{{ $d->resultado ? ' · ' . $d->resultado : '' }}{{ (float) $d->coste > 0 ? ' · ' . $euros($d->coste) : '' }}
                                        @else
                                            · <span class="font-semibold text-sky-800">en curso</span>{{ $d->fecha_prevista ? ', vuelve el ' . $d->fecha_prevista->format('d/m/Y') : '' }}
                                        @endif
                                    </p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-interfaz.panel.tarjeta>

        <x-interfaz.panel.tarjeta titulo="Mantenimiento">
            @if ($estado === 'EN_REPARACION')
                <p class="mb-3 text-sm text-slate-600">
                    {{ $parte ? $parte->tipo->texto() . ' desde el ' . $parte->fecha_inicio->format('d/m/Y') : 'En reparación sin parte abierto' }}.
                    No se puede servir hasta terminarlo.
                </p>
                @include('mantenimiento._formularios', ['u' => $unidad, 'accion' => 'terminar'])
            @elseif ($estado === 'DISPONIBLE')
                <p class="mb-3 text-sm text-slate-600">Está disponible en {{ $unidad->almacen?->nombre }}.</p>
                <div class="flex flex-wrap items-start gap-2">
                    <form method="POST" action="{{ route('mantenimiento.revisar', $unidad->id) }}">
                        @csrf
                        <button type="submit" class="rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-marca-900 hover:bg-stone-50">Revisada, todo bien</button>
                    </form>
                    @include('mantenimiento._formularios', ['u' => $unidad, 'accion' => 'abrir'])
                </div>
            @elseif ($estado === 'PRESTADO')
                <p class="text-sm text-slate-600">Está en un curso. Si vuelve con daños, regístralo como incidencia al devolverlo.</p>
            @else
                <p class="text-sm text-slate-600">Dado de baja. Si aparece, se recupera desde "Ajuste o baja" del almacén.</p>
            @endif
        </x-interfaz.panel.tarjeta>
    </div>
</x-interfaz.layout.app>
