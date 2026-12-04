@php
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    $colorEstado = ['BORRADOR' => 'gris', 'EMITIDA' => 'ambar', 'COBRADA_PARCIAL' => 'azul', 'COBRADA' => 'verde', 'RECTIFICADA' => 'rojo'];
    $textoEstado = ['BORRADOR' => 'Borrador', 'EMITIDA' => 'Pendiente de cobro', 'COBRADA_PARCIAL' => 'Cobrada en parte', 'COBRADA' => 'Cobrada', 'RECTIFICADA' => 'Rectificada'];
    $estado = $factura->estado->value;
    $borrador = $estado === 'BORRADOR';
    // Emitir y eliminar: sus rutas no admiten al coordinador
    $puedeGestionar = $rol !== \App\Models\Enums\TipoRol::Coordinador->value;
    $titulo = $factura->numero_completo ?? 'Borrador #' . $factura->id;
@endphp

<x-interfaz.layout.app titulo="Factura" :rol="$rol" :usuario="$nombre">

    <x-interfaz.panel.cabecera :titulo="$titulo" :subtitulo="$factura->cliente_nombre ?? $factura->empresa?->nombre ?? ''" />

    <x-interfaz.panel.avisos />

    <div class="mb-4 flex flex-wrap items-center gap-3 text-sm">
        <a href="{{ route('facturacion.index') }}" class="font-semibold text-marca-900 hover:underline">← Volver a facturas</a>
        <x-interfaz.panel.etiqueta :color="$colorEstado[$estado] ?? 'gris'">{{ $textoEstado[$estado] ?? $estado }}</x-interfaz.panel.etiqueta>
        <a href="{{ route('facturacion.imprimir', $factura->id) }}" class="ml-auto rounded-lg border border-slate-300 px-3 py-1.5 font-semibold text-slate-700 hover:bg-stone-100">Imprimir</a>
    </div>

    <div class="flex flex-col gap-6">
        <x-interfaz.panel.tarjeta titulo="Datos">
            <div class="grid gap-2 text-sm text-slate-700 sm:grid-cols-2">
                <p><strong>Cliente:</strong> {{ $factura->cliente_nombre ?? $factura->empresa?->nombre }}</p>
                <p><strong>CIF:</strong> {{ $factura->cliente_cif ?? $factura->empresa?->cif }}</p>
                @if ($factura->curso)
                    <p><strong>Curso:</strong> {{ $factura->curso->formacion?->nombre }} · {{ $factura->curso->codigo_accion }}/{{ $factura->curso->codigo_grupo }}</p>
                @endif
                <p><strong>Fecha de emisión:</strong> {{ $factura->fecha_emision?->format('d/m/Y') ?? '—' }}</p>
                <p><strong>Vencimiento:</strong> {{ $factura->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</p>
            </div>
        </x-interfaz.panel.tarjeta>

        <x-interfaz.panel.tarjeta titulo="Líneas">
            <x-tabla.tabla :columnas="['Concepto', ['Cantidad', 'right'], ['Precio', 'right'], ['IVA', 'right'], ['Importe', 'right']]" vacio="La factura no tiene líneas.">
                @foreach ($factura->lineas as $l)
                    <tr>
                        <td class="px-4 py-3">{{ $l->concepto }}</td>
                        <td class="px-4 py-3 text-right">{{ $num($l->cantidad) }}</td>
                        <td class="px-4 py-3 text-right">{{ $euros($l->precio_unitario) }}</td>
                        <td class="px-4 py-3 text-right">{{ $l->exento?->value === 'SI' ? 'Exenta' : $num($l->tipo_iva) . ' %' }}</td>
                        <td class="px-4 py-3 text-right font-semibold">{{ $euros($l->base) }}</td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
            <p class="mt-3 text-right text-sm text-slate-700">Total: <strong>{{ $euros($factura->total) }}</strong></p>
        </x-interfaz.panel.tarjeta>

        @if ($borrador && $puedeGestionar)
            <x-interfaz.panel.tarjeta titulo="Emitir">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <form method="POST" action="{{ route('facturacion.emitir', $factura->id) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <div>
                            <label for="fecha_emision" class="mb-1 block text-xs font-medium text-slate-700">Fecha de emisión</label>
                            <input id="fecha_emision" name="fecha_emision" type="date" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}"
                                   class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                        </div>
                        <button type="submit" class="rounded-lg bg-marca-800 px-3 py-1.5 text-sm font-semibold text-white hover:bg-marca-900">Emitir factura</button>
                    </form>

                    <form method="POST" action="{{ route('facturacion.eliminar', $factura->id) }}" onsubmit="return confirm('¿Eliminar este borrador?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-lg px-3 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-50">Eliminar borrador</button>
                    </form>
                </div>
            </x-interfaz.panel.tarjeta>
        @elseif ($borrador)
            <p class="text-sm text-slate-600">Borrador pendiente de que administración o comercial lo emita.</p>
        @endif
        @if ($presupuesto = $factura->curso?->presupuesto)
            <x-interfaz.panel.tarjeta titulo="Documento firmado">
                <p class="mb-3 text-sm text-slate-600">Se guarda en el presupuesto {{ $presupuesto->numero }}. PDF, JPG o PNG de hasta 10 MB.</p>

                @if ($presupuesto->documento_firmado)
                    <p class="mb-3 text-sm text-slate-700">
                        Documento actual:
                        <a href="{{ route('facturacion.firmado.descargar', $factura->id) }}" class="font-semibold text-marca-900 hover:underline">{{ $presupuesto->documento_firmado_nombre }}</a>
                    </p>
                @endif

                <form method="POST" action="{{ route('facturacion.firmado.subir', $factura->id) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                    @csrf
                    <input id="documento" name="documento" type="file" required accept=".pdf,.jpg,.jpeg,.png" aria-label="Documento firmado" class="text-sm text-slate-700">
                    <button id="guardar-documento" type="submit" disabled
                            class="rounded-lg bg-marca-800 px-3 py-1.5 text-sm font-semibold text-white hover:bg-marca-900 disabled:cursor-not-allowed disabled:opacity-50">Guardar</button>
                </form>
                @error('documento')<p role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            </x-interfaz.panel.tarjeta>

            <script>
                (() => {
                    const campo = document.getElementById('documento');
                    const boton = document.getElementById('guardar-documento');
                    const revisar = () => boton.disabled = campo.files.length === 0;

                    campo.addEventListener('change', revisar);
                    revisar();
                })();
            </script>
        @endif
    </div>
</x-interfaz.layout.app>