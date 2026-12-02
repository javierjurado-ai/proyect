@php
    $p = $presupuesto;
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $cliente = $p->empresa;
    $dir = fn ($e) => collect([$e?->direccion, trim(($e?->codigo_postal ?? '') . ' ' . ($e?->municipio ?? '')), $e?->provincia])->filter()->implode(', ');
    // Firma el comercial asignado (si no, quien lo creó)
    $comercial = $p->personas->first(fn ($x) => \App\Models\Rol::principal($x->id) === 'COMERCIAL') ?? $p->personas->first();
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $p->numero }} · Presupuesto</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e7e5e4; color: #1e293b; font: 9.5pt/1.45 'Helvetica Neue', Arial, sans-serif; }
        .hoja { position: relative; width: 210mm; min-height: 297mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); }
        .barra { position: sticky; top: 0; z-index: 2; display: flex; justify-content: center; gap: 8px; padding: 10px; background: #082A2F; }
        .barra button, .barra a { padding: 8px 16px; border: 0; border-radius: 6px; font: 600 13px Arial, sans-serif; cursor: pointer; text-decoration: none; }
        .barra button { background: #fbbf24; color: #082A2F; }
        .barra a { color: #fff; border: 1px solid rgba(255, 255, 255, .4); }
        h1 { margin: 0; font-size: 18pt; text-transform: uppercase; color: #082A2F; }
        h2 { margin: 0 0 4px; font-size: 8pt; letter-spacing: .08em; text-transform: uppercase; color: #64748b; }
        p { margin: 0; }
        .cabecera { display: flex; justify-content: space-between; gap: 16px; padding-bottom: 10px; border-bottom: 2px solid #082A2F; }
        .rejilla { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin: 12px 0; }
        .caja { padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th { padding: 6px; border-bottom: 1.5px solid #082A2F; font-size: 7.5pt; text-align: left; text-transform: uppercase; color: #475569; }
        td { padding: 6px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .der { text-align: right; white-space: nowrap; }
        .total td { border-top: 1.5px solid #082A2F; border-bottom: 0; font-size: 11pt; font-weight: 700; }
        .resumen { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 14px; }
        .resumen .caja p:last-child { font-size: 12pt; font-weight: 700; color: #082A2F; }
        .nota { margin-top: 14px; font-size: 8pt; color: #475569; }
        .nota li { margin-bottom: 3px; }
        .firmas { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 30px; }
        .firma { height: 26mm; padding: 6px 8px; border: 1px dashed #94a3b8; border-radius: 4px; font-size: 8pt; color: #64748b; }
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
        <a href="{{ route('presupuesto.ver', $p->id) }}">Volver</a>
    </div>

    <main class="hoja">
        <header class="cabecera">
            <div>
                <p style="font-weight:700;font-size:12pt">{{ $emisor?->nombre ?? config('app.name') }}</p>
                @if ($emisor)
                    <p>CIF {{ $emisor->cif }}</p>
                    <p>{{ $dir($emisor) }}</p>
                    @if ($emisor->email || $emisor->telefono)<p>{{ collect([$emisor->telefono, $emisor->email])->filter()->implode(' · ') }}</p>@endif
                @endif
            </div>
            <div style="text-align:right">
                <h1>Presupuesto</h1>
                <p style="font:700 12pt 'Courier New',monospace">{{ $p->numero }}</p>
                <p>Fecha: {{ ($p->fecha_envio ?? $p->created_at ?? now())->format('d/m/Y') }}</p>
                @if ($p->validez_hasta)<p>Válido hasta: {{ $p->validez_hasta->format('d/m/Y') }}</p>@endif
            </div>
        </header>

        <section class="rejilla">
            <div class="caja">
                <h2>Cliente</h2>
                <p style="font-weight:700">{{ $cliente?->nombre ?? '—' }}</p>
                @if ($cliente?->cif)<p>CIF {{ $cliente->cif }}</p>@endif
                <p>{{ $dir($cliente) }}</p>
                @if ($p->contacto)<p>A la atención de {{ $p->contacto->nombre }}{{ $p->contacto->cargo ? ' (' . $p->contacto->cargo . ')' : '' }}</p>@endif
            </div>
            <div class="caja">
                <h2>Acción formativa</h2>
                <p style="font-weight:700">{{ $p->formacion?->nombre ?? '—' }}</p>
                <p>{{ $p->modalidad ? ucfirst(strtolower($p->modalidad->value)) : '' }}{{ $p->horas_teleformacion ? ' (' . (float) $p->horas_teleformacion . ' h en teleformación)' : '' }} · {{ (float) $p->horas_totales }} horas · {{ $p->numero_alumnos }} alumnos</p>
                @if ($p->fecha_inicio_prevista)
                    <p>Fechas previstas: {{ $p->fecha_inicio_prevista->format('d/m/Y') }}{{ $p->fecha_fin_prevista ? ' – ' . $p->fecha_fin_prevista->format('d/m/Y') : '' }}</p>
                @endif
            </div>
        </section>

        <table>
            <thead>
                <tr><th>Concepto</th><th class="der">Importe</th></tr>
            </thead>
            <tbody>
                <tr><td>Costes directos de la acción formativa (docencia, materiales, aulas)</td><td class="der">{{ $euros($p->coste_directos) }}</td></tr>
                <tr><td>Costes indirectos</td><td class="der">{{ $euros($p->coste_indirectos) }}</td></tr>
                <tr><td>Costes de organización (gestión de la bonificación ante FUNDAE)</td><td class="der">{{ $euros($p->coste_organizacion) }}</td></tr>
                <tr class="total"><td>Total</td><td class="der">{{ $euros($p->importe_bonificado) }}</td></tr>
            </tbody>
        </table>

        <section class="resumen">
            <div class="caja"><p>Bonificable en seguros sociales</p><p>{{ $euros($calculo['bonificable']) }}</p></div>
            <div class="caja"><p>Aportación de la empresa</p><p>{{ $euros($calculo['a_cargo_empresa']) }}</p></div>
            <div class="caja"><p>Cofinanciación privada mínima</p><p>{{ $calculo['cofinanciacion'] !== null ? $calculo['cofinanciacion'] . ' %' : '—' }}</p></div>
        </section>

        <ul class="nota">
            <li>Formación exenta de IVA (art. 20.Uno.9º de la Ley 37/1992).</li>
            <li>El importe bonificable se calcula con el módulo económico de FUNDAE{{ $calculo['modulo'] !== null ? ' (' . $euros($calculo['modulo']) . ' por alumno y hora)' : '' }}: {{ $euros($calculo['maximo']) }} como máximo, y queda sujeto al crédito disponible de la empresa en {{ $calculo['anio'] }}.</li>
            @if ($calculo['cofinanciacion'])
                <li>Por su plantilla, la empresa debe aportar al menos el {{ $calculo['cofinanciacion'] }} % del coste ({{ $euros($calculo['cofinanciacion_importe']) }}), que puede cubrirse con los salarios de los alumnos durante la formación en horario laboral.</li>
            @endif
            <li>Para gestionar la bonificación es necesario el contrato de encomienda firmado y, en su caso, informar a la representación legal de los trabajadores.</li>
            @if ($p->observaciones)<li>{{ $p->observaciones }}</li>@endif
        </ul>

        <section class="firmas">
            <div class="firma">Por {{ $emisor?->nombre ?? 'la entidad' }}{{ $comercial ? ': ' . trim($comercial->nombre . ' ' . $comercial->primer_apellido) : '' }}</div>
            <div class="firma">Aceptado por el cliente (firma, sello y fecha)</div>
        </section>
    </main>
</body>

</html>
