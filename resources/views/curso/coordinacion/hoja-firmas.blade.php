@php
    $docentes = $curso->docentes->pluck('persona')->filter()->unique('id');
    $modalidad = match ($curso->modalidad?->value) { 'TELEFORMACION' => 'Teleformación', 'MIXTA' => 'Mixta', default => 'Presencial' };
    $lugar = collect([$curso->centro?->nombre, $curso->aula])->filter()->implode(' · ');
    $doc = fn ($p) => $p?->DNI ?: $p?->NIE;
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hoja de firmas · {{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e7e5e4; color: #1e293b; font: 9pt/1.35 'Helvetica Neue', Arial, sans-serif; }
        .hoja { width: 297mm; min-height: 210mm; margin: 16px auto; padding: 10mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); page-break-after: always; }
        .hoja:last-child { page-break-after: auto; }
        .barra { position: sticky; top: 0; z-indice: 2; display: flex; justify-content: center; gap: 8px; padding: 10px; background: #082A2F; }
        .barra button, .barra a { padding: 8px 16px; border: 0; border-radius: 6px; font: 600 13px Arial, sans-serif; cursor: pointer; text-decoration: none; }
        .barra button { background: #fbbf24; color: #082A2F; }
        .barra a { color: #fff; border: 1px solid rgba(255, 255, 255, .4); }
        h1 { margin: 0; font-size: 14pt; text-transform: uppercase; color: #082A2F; }
        .cabecera { display: flex; justify-content: space-between; align-items: flex-end; padding-bottom: 6px; border-bottom: 2px solid #082A2F; }
        .datos { display: grid; grid-template-columns: repeat(4, 1fr); gap: 4px 12px; margin: 8px 0; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px; }
        .datos p { margin: 0; }
        .datos span { display: block; font-size: 7pt; text-transform: uppercase; color: #64748b; }
        table { width: 100%; border-collapse: collapse; }
        th { padding: 5px; border: 1px solid #94a3b8; background: #f1f5f9; font-size: 7.5pt; text-align: left; text-transform: uppercase; }
        td { height: 9.5mm; padding: 3px 5px; border: 1px solid #94a3b8; vertical-align: middle; }
        .n { width: 8mm; text-align: center; }
        .firma { width: 42mm; }
        .pie { display: grid; grid-template-columns: 2fr 1fr; gap: 12px; margin-top: 10px; }
        .caja { height: 22mm; padding: 4px 6px; border: 1px solid #94a3b8; border-radius: 4px; font-size: 7.5pt; color: #64748b; }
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
        <a href="{{ route('curso.visualizar', [$curso, 'pestana' => 'asistencia']) }}">Volver</a>
    </div>

    @foreach ($sesiones as $sesion)
        @php $dosTramos = $sesion->hora_inicio2 && $sesion->hora_fin2; @endphp
        <main class="hoja">
            <header class="cabecera">
                <div>
                    <h1>Control de asistencia</h1>
                    <p style="margin:0">{{ $curso->empresa?->nombre ?? config('app.name') }}{{ $curso->empresa?->cif ? ' · CIF ' . $curso->empresa->cif : '' }}</p>
                </div>
                <div style="text-align:right">
                    <p style="margin:0;font-size:12pt;font-weight:700">{{ $sesion->fecha->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY') }}</p>
                    <p style="margin:0">Horario: {{ $sesion->horario() }} ({{ rtrim(rtrim(number_format($sesion->horas(), 2, ',', ''), '0'), ',') }} h)</p>
                </div>
            </header>

            <section class="datos">
                <p><span>Acción formativa</span>{{ $curso->formacion?->nombre }}</p>
                <p><span>Nº acción / grupo</span>{{ $curso->codigo_accion }} / {{ $curso->codigo_grupo }}</p>
                <p><span>Modalidad</span>{{ $modalidad }}</p>
                <p><span>Lugar</span>{{ $lugar ?: '—' }}</p>
                <p><span>Fechas del curso</span>{{ $curso->fecha_inicio?->format('d/m/Y') }} – {{ $curso->fecha_fin?->format('d/m/Y') }}</p>
                <p style="grid-column: span 3"><span>Docente</span>{{ $docentes->map(fn ($p) => trim($p->nombre . ' ' . $p->primer_apellido . ' ' . $p->segundo_apellido))->implode(', ') ?: '—' }}</p>
            </section>

            <table>
                <thead>
                    <tr>
                        <th class="n">Nº</th>
                        <th>Apellidos y nombre</th>
                        <th style="width:28mm">NIF / NIE</th>
                        <th style="width:55mm">Empresa</th>
                        <th class="firma">Firma {{ $dosTramos ? substr($sesion->hora_inicio1, 0, 5) . '–' . substr($sesion->hora_fin1, 0, 5) : '' }}</th>
                        @if ($dosTramos)<th class="firma">Firma {{ substr($sesion->hora_inicio2, 0, 5) }}–{{ substr($sesion->hora_fin2, 0, 5) }}</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($alumnos as $i => $a)
                        <tr>
                            <td class="n">{{ $i + 1 }}</td>
                            <td>{{ $a->persona->primer_apellido }} {{ $a->persona->segundo_apellido }}, {{ $a->persona->nombre }}</td>
                            <td>{{ $doc($a->persona) ?: '—' }}</td>
                            <td>{{ $a->empresa?->nombre }}</td>
                            <td></td>
                            @if ($dosTramos)<td></td>@endif
                        </tr>
                    @endforeach
                    @for ($i = 0; $i < 2; $i++)
                        <tr><td class="n"></td><td></td><td></td><td></td><td></td>@if ($dosTramos)<td></td>@endif</tr>
                    @endfor
                </tbody>
            </table>

            <section class="pie">
                <div class="caja">Observaciones (retrasos, ausencias justificadas, incidencias)</div>
                <div class="caja">Firma del docente</div>
            </section>
        </main>
    @endforeach
</body>

</html>
