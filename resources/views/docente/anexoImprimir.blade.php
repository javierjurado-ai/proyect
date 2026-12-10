@php
    $horas = fn ($h) => $h === null ? '—' : rtrim(rtrim(number_format((float) $h, 2, ',', '.'), '0'), ',');
    $fecha = fn ($f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('d/m/Y') : '—';

    $m = $modificacion;
    $persona = $asignacion->persona;
    $empresa = $asignacion->empresa;
    $nombre = trim($persona->nombre . ' ' . $persona->primer_apellido . ' ' . $persona->segundo_apellido);
    $documento = $persona->DNI ? 'DNI ' . $persona->DNI : ($persona->NIE ? 'NIE ' . $persona->NIE : '—');
    $codigo = $asignacion->contrato?->codigo ?? '—';
    $curso = $asignacion->curso;
    $hoyLargo = now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY');

    // Sin rellenar = todo presencial y 0 virtuales, para que "—" frente a "0" no parezca un cambio
    $virtAntes = (float) ($m->horas_virtuales_antes ?? 0);
    $virtDespues = (float) ($m->horas_virtuales_despues ?? 0);
    $presAntes = $m->horas_presenciales_antes ?? ((float) $m->numero_horas_antes - $virtAntes);
    $presDespues = $m->horas_presenciales_despues ?? ((float) $m->numero_horas_despues - $virtDespues);

    $filas = [
        ['Horas en total', $horas($m->numero_horas_antes) . ' h', $horas($m->numero_horas_despues) . ' h'],
        ['Horas presenciales', $horas($presAntes), $horas($presDespues)],
        ['Horas virtuales', $horas($virtAntes), $horas($virtDespues)],
        ['Fecha de fin', $fecha($m->fecha_fin_antes), $fecha($m->fecha_fin_despues)],
        ['Horario', $m->horario_antes ?? '—', $m->horario_despues ?? '—'],
    ];
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Anexo {{ $codigo }} · {{ $nombre }}</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e7e5e4; color: #1e293b; font: 9.5pt/1.45 'Helvetica Neue', Arial, sans-serif; }
        .hoja { width: 210mm; min-height: 297mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); }
        .barra { position: sticky; top: 0; display: flex; justify-content: center; gap: 8px; padding: 10px; background: #082A2F; }
        .barra button, .barra a { padding: 8px 16px; border: 0; border-radius: 6px; font: 600 13px Arial, sans-serif; cursor: pointer; text-decoration: none; }
        .barra button { background: #fbbf24; color: #082A2F; }
        .barra a { color: #fff; border: 1px solid rgba(255, 255, 255, .4); }
        h1 { margin: 0; font-size: 15pt; text-transform: uppercase; letter-spacing: .02em; color: #082A2F; }
        h2 { margin: 14px 0 5px; font-size: 8pt; letter-spacing: .08em; text-transform: uppercase; color: #64748b; }
        .cabecera { display: flex; justify-content: space-between; gap: 16px; padding-bottom: 10px; border-bottom: 2px solid #082A2F; }
        .caja { padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 4px; }
        .caja p { margin: 0; }
        .etiqueta { font-size: 7.5pt; text-transform: uppercase; letter-spacing: .06em; color: #64748b; }
        table { width: 100%; border-collapse: collapse; }
        th { padding: 6px; border-bottom: 1.5px solid #082A2F; font-size: 7.5pt; text-align: left; text-transform: uppercase; color: #475569; }
        td { padding: 6px; border-bottom: 1px solid #e2e8f0; }
        .firmas { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 18px; }
        .firma { height: 30mm; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px; }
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
        <a href="{{ route('docente.contrato.modificar', [$persona, $asignacion]) }}">Volver</a>
    </div>

    <main class="hoja">
        <header class="cabecera">
            <div>
                <p style="margin:0;font-weight:700;font-size:11pt">{{ $empresa?->nombre }}</p>
                <p style="margin:0">CIF {{ $empresa?->cif }}</p>
            </div>
            <div style="text-align:right">
                <h1>Anexo de modificación</h1>
                <span>Contrato Nº {{ $codigo }}</span>
            </div>
        </header>

        <div class="caja" style="margin-top:12px">
            <p><strong>{{ $nombre }}</strong> · {{ $documento }}</p>
            <p>{{ $curso?->formacion?->nombre ?? 'Curso' }} · Acción {{ $curso?->codigo_accion }} · Grupo {{ $curso?->codigo_grupo }}</p>
        </div>

        <p style="margin-top:12px">
            Las partes acuerdan modificar las condiciones de esta acción formativa en el contrato Nº {{ $codigo }}
            con efectos desde el <strong>{{ $fecha($m->fecha_efecto) }}</strong>:
        </p>

        <table>
            <thead><tr><th style="width:34%"></th><th>Antes</th><th>A partir del {{ $fecha($m->fecha_efecto) }}</th></tr></thead>
            <tbody>
                @foreach ($filas as [$concepto, $antes, $despues])
                    <tr>
                        <td><strong>{{ $concepto }}</strong></td>
                        <td>{{ $antes }}</td>
                        <td @if ($antes !== $despues) style="font-weight:700" @endif>{{ $despues }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h2>Motivo</h2>
        <p style="margin:0">{{ $m->motivo }}</p>

        <p style="margin-top:12px">El resto de condiciones del contrato no cambian.</p>
        <p>Y en prueba de conformidad, firman este anexo por duplicado en ____________________, a {{ $hoyLargo }}.</p>

        <div class="firmas">
            <div class="firma"><span class="etiqueta">Por {{ $empresa?->nombre }}</span></div>
            <div class="firma"><span class="etiqueta">{{ $nombre }}</span></div>
        </div>
    </main>
</body>

</html>
