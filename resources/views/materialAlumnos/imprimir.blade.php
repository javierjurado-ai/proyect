@php
    $nombreCurso = $curso->formacion?->nombre ?? 'Curso';
    $emisor = \App\Models\Empresa::propia();
    $nombreAlumno = fn ($p) => trim($p->primer_apellido . ' ' . $p->segundo_apellido) . ', ' . $p->nombre;
    // Filas en blanco para alumnos que se incorporen tarde
    $huecos = max(2, 3 - $alumnos->count() % 3);
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recibí de material · {{ $curso->codigo_accion }}/{{ $curso->codigo_grupo }}</title>
    <style>
        @page { size: A4; margin: 12mm 12mm 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e7e5e4; color: #1e293b; font: 9.5pt/1.35 'Helvetica Neue', Arial, sans-serif; }
        .hoja { width: 210mm; min-height: 297mm; margin: 16px auto; padding: 12mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); }
        .barra { position: sticky; top: 0; display: flex; justify-content: center; gap: 8px; padding: 10px; background: #082A2F; }
        .barra button, .barra a { padding: 8px 16px; border: 0; border-radius: 6px; font: 600 13px Arial, sans-serif; cursor: pointer; text-decoration: none; }
        .barra button { background: #fbbf24; color: #082A2F; }
        .barra a { color: #fff; border: 1px solid rgba(255, 255, 255, .4); }
        h1 { margin: 0; font-size: 15pt; text-transform: uppercase; letter-spacing: .02em; color: #082A2F; }
        h2 { margin: 12px 0 4px; font-size: 8pt; letter-spacing: .08em; text-transform: uppercase; color: #64748b; }
        .cabecera { display: flex; justify-content: space-between; gap: 16px; padding-bottom: 8px; border-bottom: 2px solid #082A2F; }
        .caja { margin-top: 10px; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 4px; }
        .caja p { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        th { padding: 5px; border-bottom: 1.5px solid #082A2F; font-size: 7.5pt; text-align: left; text-transform: uppercase; color: #475569; }
        td { padding: 4px 5px; border-bottom: 1px solid #e2e8f0; vertical-align: middle; }
        .alumnos td { height: 11mm; border: 1px solid #cbd5e1; }
        .alumnos th { border: 1px solid #cbd5e1; background: #f8fafc; }
        .der { text-align: right; }
        .texto { margin: 10px 0 6px; font-size: 9pt; }
        .pie { margin-top: 10px; font-size: 7.5pt; color: #94a3b8; text-align: center; }
        tr { page-break-inside: avoid; }
        @media print {
            body { background: #fff; }
            .barra { display: none; }
            .hoja { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
            thead { display: table-header-group; }
        }
    </style>
</head>

<body>
    <div class="barra">
        <button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button>
        <a href="{{ route('materialAlumnos.ver', $curso) }}">Volver</a>
    </div>

    <main class="hoja">
        <header class="cabecera">
            <div>
                <p style="margin:0;font-weight:700;font-size:11pt">{{ $emisor?->nombre ?? config('app.name') }}</p>
                @if ($emisor)<p style="margin:0">CIF {{ $emisor->cif }}</p>@endif
            </div>
            <div style="text-align:right">
                <h1>Recibí de material didáctico</h1>
                <span>Acción {{ $curso->codigo_accion }} · Grupo {{ $curso->codigo_grupo }}</span>
            </div>
        </header>

        <div class="caja">
            <p><strong>{{ $nombreCurso }}</strong> · Del {{ $curso->fecha_inicio?->format('d/m/Y') }} al {{ $curso->fecha_fin?->format('d/m/Y') }}
                @if ($curso->modalidad) · {{ ucfirst(strtolower($curso->modalidad->value)) }} @endif</p>
            @if ($curso->centro)<p>Lugar: {{ $curso->centro->nombre }} · {{ $curso->centro->direccion }}, {{ $curso->centro->municipio }}</p>@endif
        </div>

        <h2>Material que recibe cada alumno</h2>
        @if ($material->isEmpty())
            <p style="color:#64748b">Sin material registrado.</p>
        @else
            <table>
                <thead><tr><th style="width:18%">Código</th><th>Material</th></tr></thead>
                <tbody>
                    @foreach ($material as $m)
                        <tr><td style="font-family:'Courier New',monospace">{{ $m['codigo'] ?? '—' }}</td><td>{{ $m['nombre'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p class="texto">
            Los abajo firmantes declaran haber recibido el material didáctico indicado, de forma gratuita, para su uso en la acción formativa señalada.
        </p>

        <table class="alumnos">
            <thead>
                <tr>
                    <th style="width:5%">Nº</th>
                    <th style="width:33%">Apellidos y nombre</th>
                    <th style="width:14%">DNI / NIE</th>
                    <th style="width:20%">Empresa</th>
                    <th style="width:12%">Fecha</th>
                    <th>Firma</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($alumnos as $i => $a)
                    <tr>
                        <td class="der">{{ $i + 1 }}</td>
                        <td>{{ $nombreAlumno($a->persona) }}</td>
                        <td style="font-family:'Courier New',monospace;font-size:8.5pt">{{ $a->persona->DNI ?? $a->persona->NIE ?? '' }}</td>
                        <td style="font-size:8.5pt">{{ $a->empresa?->nombre }}</td>
                        <td></td>
                        <td></td>
                    </tr>
                @endforeach
                @for ($i = 0; $i < $huecos; $i++)
                    <tr><td class="der" style="color:#94a3b8">{{ $alumnos->count() + $i + 1 }}</td><td></td><td></td><td></td><td></td><td></td></tr>
                @endfor
            </tbody>
        </table>

        <p class="pie">Conserve esta hoja con la documentación de la acción formativa (FUNDAE: registro de la recepción del material).</p>
    </main>
</body>

</html>
