@php
    $euros = fn($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $fecha = fn($d) => $d?->format('d/m/Y') ?? '—';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Presupuesto {{ $presupuesto->numero }}</title>
    <style>
        @page { size: A4; margin: 18mm 16mm; }
        * { box-sizing: border-box; }
        body { font-family: "Helvetica Neue", Arial, sans-serif; font-size: 12px; color: #1e293b; margin: 0; line-height: 1.45; }

        .cabecera { display: flex; justify-content: space-between; align-items: flex-start; padding-bottom: 14px; border-bottom: 3px solid #1e293b; }
        .cabecera h1 { margin: 0; font-size: 24px; letter-spacing: .5px; text-transform: uppercase; }
        .cabecera .emisor { font-size: 13px; font-weight: 700; }
        .meta { text-align: right; }
        .meta .numero { font-size: 16px; font-weight: 700; }
        .meta div { margin-top: 2px; color: #475569; }

        h2 { font-size: 11px; text-transform: uppercase; letter-spacing: .8px; color: #475569; margin: 22px 0 6px; padding-bottom: 4px; border-bottom: 1px solid #cbd5e1; }

        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 7px 8px; text-align: left; vertical-align: top; }
        th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; letter-spacing: .4px; color: #475569; }
        td { border-bottom: 1px solid #e2e8f0; }
        .der { text-align: right; white-space: nowrap; }

        .datos { display: grid; grid-template-columns: 150px 1fr; gap: 4px 12px; }
        .datos dt { color: #64748b; }
        .datos dd { margin: 0; font-weight: 600; }

        .total td { border-bottom: none; font-size: 14px; font-weight: 700; background: #f1f5f9; }

        .observaciones { margin-top: 6px; padding: 8px 10px; background: #f8fafc; border-left: 3px solid #cbd5e1; }
        .condiciones { margin-top: 18px; font-size: 11px; color: #475569; }

        .firmas { display: flex; gap: 40px; margin-top: 70px; page-break-inside: avoid; }
        .firma { flex: 1; border-top: 1px solid #1e293b; padding-top: 6px; font-size: 11px; color: #475569; }

        .no-imprimir { margin-bottom: 16px; }
        .no-imprimir button { padding: 8px 16px; font-size: 13px; cursor: pointer; }
        @media print { .no-imprimir { display: none; } }
    </style>
</head>
<body onload="window.print()">

    <div class="no-imprimir">
        <button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button>
    </div>

    <div class="cabecera">
        <div>
            {{-- Sustituye por tu logo: <img src="{{ asset('img/logo.png') }}" height="40"> --}}
            <div class="emisor">{{ config('app.name') }}</div>
            <h1>Presupuesto</h1>
        </div>
        <div class="meta">
            <div class="numero">{{ $presupuesto->numero }}</div>
            <div>Fecha: {{ $fecha($presupuesto->fecha_envio ?? $presupuesto->fecha_bonificado ?? today()) }}</div>
            <div>Válido hasta: {{ $fecha($presupuesto->validez_hasta) }}</div>
        </div>
    </div>

    <h2>Cliente</h2>
    <dl class="datos">
        <dt>Empresa</dt>
        <dd>{{ $presupuesto->empresa?->nombre ?? '—' }}</dd>
    </dl>

    <h2>Acción formativa</h2>
    <dl class="datos">
        <dt>Formación</dt>
        <dd>{{ $presupuesto->formacion?->nombre ?? '—' }}</dd>
        <dt>Modalidad</dt>
        <dd>{{ $presupuesto->modalidad ? ucfirst(strtolower($presupuesto->modalidad->value)) : '—' }}</dd>
        <dt>Horas totales</dt>
        <dd>{{ $presupuesto->horas_totales ? (float) $presupuesto->horas_totales . ' h' : '—' }}</dd>
        @if ($presupuesto->horas_teleformacion)
            <dt>Horas teleformación</dt>
            <dd>{{ (float) $presupuesto->horas_teleformacion }} h</dd>
        @endif
        <dt>Nº de alumnos</dt>
        <dd>{{ $presupuesto->numero_alumnos ?? '—' }}</dd>
        <dt>Fechas previstas</dt>
        <dd>{{ $fecha($presupuesto->fecha_inicio_prevista) }} – {{ $fecha($presupuesto->fecha_fin_prevista) }}</dd>
    </dl>

    <h2>Desglose económico</h2>
    <table>
        <thead>
            <tr>
                <th>Concepto</th>
                <th class="der">Importe</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Costes directos</td>
                <td class="der">{{ $euros($presupuesto->coste_directos) }}</td>
            </tr>
            <tr>
                <td>Costes indirectos</td>
                <td class="der">{{ $euros($presupuesto->coste_indirectos) }}</td>
            </tr>
            <tr>
                <td>Costes de organización</td>
                <td class="der">{{ $euros($presupuesto->coste_organizacion) }}</td>
            </tr>
            <tr class="total">
                <td>Importe bonificado</td>
                <td class="der">{{ $euros($presupuesto->importe_bonificado) }}</td>
            </tr>
        </tbody>
    </table>

    @if ($presupuesto->observaciones)
        <h2>Observaciones</h2>
        <div class="observaciones">{{ $presupuesto->observaciones }}</div>
    @endif

    <p class="condiciones">
        Este presupuesto tiene validez hasta el {{ $fecha($presupuesto->validez_hasta) }}.
        La aceptación se formaliza con la firma y sello del cliente.
    </p>

    <div class="firmas">
        <div class="firma">Firma y sello de {{ config('app.name') }}</div>
        <div class="firma">Firma y sello del cliente<br>Fecha:</div>
    </div>

</body>
</html>