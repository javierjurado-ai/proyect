@php
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    $emisor = \App\Models\Empresa::propia();
    $borrador = $factura->estado->value === 'BORRADOR';
    $esRect = $factura->tipo->value === 'RECTIFICATIVA';
    $cliente = $factura->empresa;
    $clienteDireccion = $factura->cliente_direccion
        ?? collect([$cliente?->direccion, trim(($cliente?->codigo_postal ?? '') . ' ' . ($cliente?->municipio ?? '')), $cliente?->provincia])->filter()->implode(', ');
    // Desglose de IVA por tipo
    $ivas = $factura->lineas->groupBy(fn ($l) => $l->exento?->value === 'SI' ? 'Exenta' : $num($l->tipo_iva) . ' %')
        ->map(fn ($g) => ['base' => $g->sum('base'), 'cuota' => $g->sum('cuota_iva')]);
    $motivos = $factura->lineas->where('exento.value', 'SI')->pluck('motivo_exencion')->filter()->unique();
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $factura->numero_completo ?? 'Borrador' }} · Factura</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e7e5e4; color: #1e293b; font: 9.5pt/1.4 'Helvetica Neue', Arial, sans-serif; }
        .hoja { position: relative; width: 210mm; min-height: 297mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); }
        .barra { position: sticky; top: 0; z-indice: 2; display: flex; justify-content: center; gap: 8px; padding: 10px; background: #082A2F; }
        .barra button, .barra a { padding: 8px 16px; border: 0; border-radius: 6px; font: 600 13px Arial, sans-serif; cursor: pointer; text-decoration: none; }
        .barra button { background: #fbbf24; color: #082A2F; }
        .barra a { color: #fff; border: 1px solid rgba(255, 255, 255, .4); }
        h1 { margin: 0; font-size: 18pt; text-transform: uppercase; color: #082A2F; }
        h2 { margin: 0 0 4px; font-size: 8pt; letter-spacing: .08em; text-transform: uppercase; color: #64748b; }
        .cabecera { display: flex; justify-content: space-between; gap: 16px; padding-bottom: 10px; border-bottom: 2px solid #082A2F; }
        .rejilla { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin: 12px 0; }
        .caja { padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 4px; }
        .caja p { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        th { padding: 6px; border-bottom: 1.5px solid #082A2F; font-size: 7.5pt; text-align: left; text-transform: uppercase; color: #475569; }
        td { padding: 6px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .der { text-align: right; white-space: nowrap; }
        .totales { margin-left: auto; margin-top: 10px; width: 75mm; }
        .totales td { border: 0; padding: 3px 6px; }
        .total td { border-top: 1.5px solid #082A2F; font-size: 11pt; font-weight: 700; }
        .nota { margin-top: 12px; font-size: 8pt; color: #475569; }
        .marca { position: absolute; top: 120mm; left: 0; right: 0; text-align: center; font-size: 60pt; font-weight: 700; color: rgba(220, 38, 38, .12); transform: rotate(-20deg); pointer-events: none; }
        @media print {
            body { background: #fff; }
            .barra { display: none; }
            .hoja { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
        }
    </style>
</head>

<body>
    <div class="barra">
        <button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button>
        <a href="{{ route('facturacion.ver', $factura->id) }}">Volver</a>
    </div>

    <main class="hoja">
        @if ($borrador)<div class="marca">BORRADOR</div>@endif

        <header class="cabecera">
            <div>
                <p style="margin:0;font-weight:700;font-size:12pt">{{ $emisor?->nombre ?? config('app.name') }}</p>
                @if ($emisor)
                    <p style="margin:0">CIF {{ $emisor->cif }}</p>
                    <p style="margin:0">{{ collect([$emisor->direccion, trim(($emisor->codigo_postal ?? '') . ' ' . ($emisor->municipio ?? '')), $emisor->provincia])->filter()->implode(', ') }}</p>
                @endif
            </div>
            <div style="text-align:right">
                <h1>{{ $esRect ? 'Factura rectificativa' : 'Factura' }}</h1>
                <p style="margin:0;font:700 12pt 'Courier New',monospace">{{ $factura->numero_completo ?? 'Sin número' }}</p>
                <p style="margin:0">Fecha: {{ $factura->fecha_emision?->format('d/m/Y') ?? '—' }}</p>
                @if ($factura->fecha_vencimiento)<p style="margin:0">Vencimiento: {{ $factura->fecha_vencimiento->format('d/m/Y') }}</p>@endif
            </div>
        </header>

        <section class="rejilla">
            <div class="caja">
                <h2>Cliente</h2>
                <p><strong>{{ $factura->cliente_nombre ?? $cliente?->nombre }}</strong></p>
                <p>CIF {{ $factura->cliente_cif ?? $cliente?->cif }}</p>
                @if ($clienteDireccion)<p>{{ $clienteDireccion }}</p>@endif
            </div>
            <div class="caja">
                @if ($factura->curso)
                    <h2>Acción formativa</h2>
                    <p><strong>{{ $factura->curso->formacion?->nombre }}</strong></p>
                    <p>Acción {{ $factura->curso->codigo_accion }} / Grupo {{ $factura->curso->codigo_grupo }}</p>
                    <p>Del {{ $factura->curso->fecha_inicio?->format('d/m/Y') }} al {{ $factura->curso->fecha_fin?->format('d/m/Y') }}</p>
                @endif
                @if ($esRect && $factura->facturaRectificada)
                    <p style="margin-top:4px">Rectifica la factura <strong>{{ $factura->facturaRectificada->numero_completo }}</strong>. Motivo: {{ $factura->motivo_rectificacion }}</p>
                @endif
            </div>
        </section>

        <table>
            <thead><tr><th>Concepto</th><th class="der">Cantidad</th><th class="der">Precio</th><th class="der">IVA</th><th class="der">Importe</th></tr></thead>
            <tbody>
                @foreach ($factura->lineas as $l)
                    <tr>
                        <td>{{ $l->concepto }}</td>
                        <td class="der">{{ $num($l->cantidad) }}</td>
                        <td class="der">{{ $euros($l->precio_unitario) }}</td>
                        <td class="der">{{ $l->exento?->value === 'SI' ? 'Exenta' : $num($l->tipo_iva) . ' %' }}</td>
                        <td class="der">{{ $euros($l->base) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totales">
            @foreach ($ivas as $tipo => $v)
                <tr><td>Base {{ $tipo === 'Exenta' ? 'exenta' : 'al ' . $tipo }}</td><td class="der">{{ $euros($v['base']) }}</td></tr>
                @if ($tipo !== 'Exenta')<tr><td>IVA {{ $tipo }}</td><td class="der">{{ $euros($v['cuota']) }}</td></tr>@endif
            @endforeach
            <tr class="total"><td>Total</td><td class="der">{{ $euros($factura->total) }}</td></tr>
        </table>

        @foreach ($motivos as $m)<p class="nota">{{ $m }}</p>@endforeach
        <p class="nota">Forma de pago: {{ ucfirst(strtolower($factura->forma_pago?->value ?? 'transferencia')) }}.</p>
        @if ($factura->observaciones)<p class="nota">{{ $factura->observaciones }}</p>@endif
    </main>
</body>

</html>
