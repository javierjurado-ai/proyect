@php
    $euros = fn($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $num = fn($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    $estado = $factura->estado->value;
    $colorEstado = [
        'BORRADOR' => 'gris',
        'EMITIDA' => 'ambar',
        'COBRADA_PARCIAL' => 'azul',
        'COBRADA' => 'verde',
        'RECTIFICADA' => 'rojo',
    ];
    $textoEstado = [
        'BORRADOR' => 'Borrador',
        'EMITIDA' => 'Pendiente de cobro',
        'COBRADA_PARCIAL' => 'Cobrada en parte',
        'COBRADA' => 'Cobrada',
        'RECTIFICADA' => 'Rectificada',
    ];
    $textoCoste = [
        'DIRECTO' => 'Directo',
        'INDIRECTO' => 'Indirecto',
        'ORGANIZACION' => 'Organización',
        'OTRO' => 'Otro',
    ];
    $cobrado = (float) $factura->cobros->sum('importe');
    $pendiente = max(0, (float) $factura->total - $cobrado);
    $titulo = $factura->numero_completo ?? 'Borrador #' . $factura->id;
    $esRect = $factura->tipo->value === 'RECTIFICATIVA';
@endphp

<x-interfaz.layout.app :titulo="'Factura ' . $titulo" :rol="$rol" :usuario="$nombre">

    <a href="{{ route('facturacion.indice', ['pestana' => $estado === 'BORRADOR' ? 'borradores' : 'todas']) }}"
        class="mb-4 inline-block text-sm font-semibold text-marca-900 hover:underline">← Facturas</a>

    <x-interfaz.panel.cabecera :titulo="($esRect ? 'Rectificativa ' : 'Factura ') . $titulo" :subtitulo="($factura->cliente_nombre ?? $factura->empresa?->nombre) .
        ($factura->curso
            ? ' · curso ' .
                $factura->curso->codigo_accion .
                '/' .
                $factura->curso->codigo_grupo .
                ' ' .
                ($factura->curso->formacion?->nombre ?? '')
            : '')">
        <x-slot:acciones>
            <x-interfaz.panel.etiqueta :color="$colorEstado[$estado] ?? 'gris'"
                class="px-3 py-1 text-sm">{{ $textoEstado[$estado] ?? $estado }}</x-interfaz.panel.etiqueta>
            <a href="{{ route('facturacion.imprimir', $factura->id) }}" target="_blank" rel="noopener"
                class="inline-flex items-center rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-900 hover:bg-stone-50">
                {{ $estado === 'BORRADOR' ? 'Vista previa' : 'Imprimir' }}
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />

    @if ($esRect && $factura->facturaRectificada)
        <p class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">
            Rectifica la factura <a href="{{ route('facturacion.ver', $factura->factura_rectificada_id) }}"
                class="font-semibold underline">{{ $factura->facturaRectificada->numero_completo }}</a>.
            Motivo: {{ $factura->motivo_rectificacion }}
        </p>
    @endif
    @if ($factura->rectificativas->isNotEmpty())
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Rectificada por: {!! $factura->rectificativas->map(
                    fn($r) => '<a href="' .
                        route('facturacion.ver', $r->id) .
                        '" class="font-semibold underline">' .
                        e($r->numero_completo ?? 'borrador #' . $r->id) .
                        '</a>',
                )->implode(', ') !!}
        </p>
    @endif

    <dl
        class="mb-6 grid gap-px overflow-hidden rounded-xl border border-stone-200 bg-stone-200 sm:grid-cols-2 lg:grid-cols-5">
        <div class="bg-white px-4 py-3">
            <dt class="text-xs text-slate-500">Emitida</dt>
            <dd class="mt-1 text-sm font-semibold">{{ $factura->fecha_emision?->format('d/m/Y') ?? '—' }}</dd>
        </div>
        <div class="bg-white px-4 py-3">
            <dt class="text-xs text-slate-500">Vence</dt>
            <dd
                class="mt-1 text-sm font-semibold {{ $factura->fecha_vencimiento && $pendiente > 0 && $estado !== 'BORRADOR' && $factura->fecha_vencimiento->lt(today()) ? 'text-red-700' : '' }}">
                {{ $factura->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</dd>
        </div>
        <div class="bg-white px-4 py-3">
            <dt class="text-xs text-slate-500">Total</dt>
            <dd class="mt-1 text-sm font-semibold">{{ $euros($factura->total) }}</dd>
        </div>
        <div class="bg-white px-4 py-3">
            <dt class="text-xs text-slate-500">Cobrado</dt>
            <dd class="mt-1 text-sm font-semibold">{{ $euros($cobrado) }}</dd>
        </div>
        <div class="bg-white px-4 py-3">
            <dt class="text-xs text-slate-500">Pendiente</dt>
            <dd
                class="mt-1 text-sm font-semibold {{ $pendiente > 0 && in_array($estado, ['EMITIDA', 'COBRADA_PARCIAL']) ? 'text-amber-700' : '' }}">
                {{ in_array($estado, ['EMITIDA', 'COBRADA_PARCIAL']) ? $euros($pendiente) : '—' }}</dd>
        </div>
    </dl>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="flex flex-col gap-6 lg:col-span-2">
            <x-interfaz.panel.tarjeta titulo="Líneas">
                <x-tabla.tabla :columnas="[
                    'Concepto',
                    'Coste',
                    ['Cant.', 'right'],
                    ['Precio', 'right'],
                    ['IVA', 'right'],
                    ['Base', 'right'],
                ]" vacio="Sin líneas.">
                    @foreach ($factura->lineas as $l)
                        <tr class="align-top">
                            <td class="px-4 py-3">{{ $l->concepto }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                {{ $textoCoste[$l->tipo_coste?->value] ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ $num($l->cantidad) }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">{{ $euros($l->precio_unitario) }}</td>
                            <td class="px-4 py-3 text-right text-xs whitespace-nowrap">
                                {{ $l->exento?->value === 'SI' ? 'Exenta' : $num($l->tipo_iva) . ' %' }}</td>
                            <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">{{ $euros($l->base) }}
                            </td>
                        </tr>
                    @endforeach
                </x-tabla.tabla>
                <dl class="ml-auto mt-4 grid w-64 grid-cols-2 gap-1 text-sm">
                    <dt class="text-slate-600">Base imponible</dt>
                    <dd class="text-right">{{ $euros($factura->base_imponible) }}</dd>
                    <dt class="text-slate-600">IVA</dt>
                    <dd class="text-right">{{ $euros($factura->total_iva) }}</dd>
                    <dt class="font-semibold">Total</dt>
                    <dd class="text-right text-base font-bold">{{ $euros($factura->total) }}</dd>
                </dl>
                @if ($factura->lineas->contains(fn($l) => $l->exento?->value === 'SI'))
                    <p class="mt-2 text-xs text-slate-500">
                        {{ $factura->lineas->firstWhere('exento.value', 'SI')?->motivo_exencion }}</p>
                @endif
            </x-interfaz.panel.tarjeta>

            @if ($estado !== 'BORRADOR')
                <x-interfaz.panel.tarjeta titulo="Cobros">
                    @forelse ($factura->cobros->sortBy('fecha') as $c)
                        <div
                            class="flex items-center justify-between gap-3 border-b border-stone-100 py-2 text-sm last:border-0">
                            <span>{{ $c->fecha->format('d/m/Y') }} ·
                                {{ ucfirst(strtolower($c->forma_pago->value)) }}{{ $c->referencia ? ' · ' . $c->referencia : '' }}</span>
                            <span class="flex items-center gap-3">
                                <strong>{{ $euros($c->importe) }}</strong>
                                @if (in_array($estado, ['EMITIDA', 'COBRADA_PARCIAL', 'COBRADA']))
                                    <form method="POST"
                                        action="{{ route('facturacion.cobro.eliminar', [$factura->id, $c->id]) }}"
                                        onsubmit="return confirm('¿Eliminar este cobro?')">
                                        @csrf @method('DELETE')
                                        <button type="submit"
                                            class="text-xs text-red-700 hover:underline">Eliminar</button>
                                    </form>
                                @endif
                            </span>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Todavía no hay cobros.</p>
                    @endforelse
                </x-interfaz.panel.tarjeta>
            @endif
        </div>

        <div class="flex flex-col gap-6">
            @if ($estado === 'BORRADOR')
                <x-interfaz.panel.tarjeta titulo="Emitir">
                    <p class="mb-3 text-sm text-slate-600">Al emitirla se le da número de la serie
                        {{ $factura->serie?->codigo }}-{{ $factura->serie?->anio }} y ya no se puede modificar ni
                        borrar: solo rectificar.</p>
                    <form method="POST" action="{{ route('facturacion.emitir', $factura->id) }}"
                        class="flex flex-col gap-3"
                        onsubmit="return confirm('¿Emitir la factura? No se podrá deshacer.')">
                        @csrf
                        <x-formulario.entrada name="fecha_emision" label="Fecha de emisión" type="date"
                            :value="today()->toDateString()" max="{{ today()->toDateString() }}" />
                        <button type="submit"
                            class="rounded-lg bg-marca-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-marca-900">Emitir
                            factura</button>
                    </form>
                    <form method="POST" action="{{ route('facturacion.eliminar', $factura->id) }}" class="mt-3"
                        onsubmit="return confirm('¿Eliminar el borrador? ...')">
                        @csrf @method('DELETE')
                        <button type="submit"
                            class="w-full rounded-lg border border-red-200 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Eliminar
                            borrador</button>
                    </form>
                </x-interfaz.panel.tarjeta>
            @endif

            @if (in_array($estado, ['EMITIDA', 'COBRADA_PARCIAL']) && $pendiente > 0)
                <x-interfaz.panel.tarjeta titulo="Registrar cobro">
                    <form method="POST" action="{{ route('facturacion.cobrar', $factura->id) }}"
                        class="flex flex-col gap-3">
                        @csrf
                        <x-formulario.entrada name="fecha" label="Fecha" type="date" :value="today()->toDateString()" />
                        <x-formulario.entrada name="importe" label="Importe (€)" type="number" step="0.01"
                            min="0.01" :max="number_format($pendiente, 2, '.', '')" :value="number_format($pendiente, 2, '.', '')" />
                        <x-formulario.seleccion name="forma_pago" label="Forma de pago" :options="$formasPago"
                            placeholder="" :value="$factura->forma_pago?->value" />
                        <x-formulario.entrada name="referencia" label="Referencia" maxlength="60"
                            placeholder="Opcional: nº de transferencia..." />
                        <button type="submit"
                            class="rounded-lg bg-marca-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-marca-900">Registrar
                            cobro</button>
                    </form>
                </x-interfaz.panel.tarjeta>
            @endif

            @if (in_array($estado, ['EMITIDA', 'COBRADA_PARCIAL', 'COBRADA']) && !$esRect)
                <x-interfaz.panel.tarjeta titulo="Rectificar">
                    <p class="mb-3 text-sm text-slate-600">Crea una rectificativa en borrador (serie R) con las mismas
                        líneas en negativo. Al emitirla, esta factura queda rectificada.</p>
                    <form method="POST" action="{{ route('facturacion.rectificar', $factura->id) }}"
                        class="flex flex-col gap-3">
                        @csrf
                        <x-formulario.entrada name="motivo_rectificacion" label="Motivo *" maxlength="200"
                            placeholder="Ej.: error en el importe del alquiler" />
                        <button type="submit"
                            class="rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-900 hover:bg-stone-50">Crear
                            rectificativa</button>
                    </form>
                </x-interfaz.panel.tarjeta>
            @endif

            @if ($factura->hash)
                <p class="break-all text-xs text-slate-400">Huella: {{ $factura->hash }}</p>
            @endif
        </div>
    </div>
</x-interfaz.layout.app>
