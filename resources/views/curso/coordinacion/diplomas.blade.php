@php
    $horas = rtrim(rtrim(number_format((float) $curso->horas_presenciales + (float) $curso->horas_teleformacion, 2, ',', '.'), '0'), ',');
    $modalidad = match ($curso->modalidad?->value) { 'TELEFORMACION' => 'teleformación', 'MIXTA' => 'mixta', default => 'presencial' };
    $contenido = \Illuminate\Support\Str::limit(trim((string) $curso->contenido), 700);
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diplomas · {{ $curso->formacion?->nombre }}</title>
    <style>
        @page { size: A4 landscape; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e7e5e4; color: #1e293b; font: 11pt/1.5 Georgia, 'Times New Roman', serif; }
        .barra { position: sticky; top: 0; z-indice: 2; display: flex; justify-content: center; gap: 8px; padding: 10px; background: #082A2F; font-family: Arial, sans-serif; }
        .barra button, .barra a { padding: 8px 16px; border: 0; border-radius: 6px; font: 600 13px Arial, sans-serif; cursor: pointer; text-decoration: none; }
        .barra button { background: #fbbf24; color: #082A2F; }
        .barra a { color: #fff; border: 1px solid rgba(255, 255, 255, .4); }
        .hoja { position: relative; width: 297mm; height: 210mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); page-break-after: always; overflow: hidden; }
        .hoja:last-child { page-break-after: auto; }
        .marco { height: 100%; padding: 14mm 18mm; border: 3px double #082A2F; display: flex; flex-direction: column; }
        .emisor { font: 600 10pt Arial, sans-serif; letter-spacing: .04em; text-transform: uppercase; color: #475569; text-align: center; }
        h1 { margin: 8mm 0 2mm; font-size: 34pt; font-weight: normal; letter-spacing: .12em; text-transform: uppercase; color: #082A2F; text-align: center; }
        .linea { width: 60mm; height: 2px; margin: 0 auto 8mm; background: #b45309; }
        .texto { text-align: center; font-size: 13pt; }
        .nombre { margin: 3mm 0; font-size: 22pt; font-style: italic; color: #082A2F; }
        .curso { margin: 3mm 0; font-size: 16pt; font-weight: bold; }
        .contenido { margin: 6mm auto 0; max-width: 220mm; font-size: 8.5pt; line-height: 1.4; color: #475569; text-align: justify; }
        .pie { margin-top: auto; display: flex; justify-content: space-between; align-items: flex-end; font-family: Arial, sans-serif; font-size: 9pt; }
        .firma { width: 70mm; padding-top: 16mm; border-bottom: 1px solid #334155; text-align: center; }
        @media print {
            body { background: #fff; }
            .barra { display: none; }
            .hoja { margin: 0; box-shadow: none; }
        }
    </style>
</head>

<body>
    <div class="barra">
        <button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button>
        <a href="{{ route('curso.visualizar', [$curso, 'pestana' => 'cierre']) }}">Volver</a>
    </div>

    @foreach ($alumnos as $a)
        @php $diploma = $a->apto !== 'NO'; @endphp
        <main class="hoja">
            <div class="marco">
                <p class="emisor">{{ $emisor?->nombre ?? config('app.name') }}{{ $emisor?->cif ? ' · CIF ' . $emisor->cif : '' }}</p>
                <h1>{{ $diploma ? 'Diploma' : 'Certificado de asistencia' }}</h1>
                <div class="linea"></div>

                <div class="texto">
                    <p style="margin:0">Se certifica que</p>
                    <p class="nombre">{{ trim($a->persona->nombre . ' ' . $a->persona->primer_apellido . ' ' . $a->persona->segundo_apellido) }}</p>
                    <p style="margin:0">con {{ $a->persona->DNI ? 'DNI ' . $a->persona->DNI : ($a->persona->NIE ? 'NIE ' . $a->persona->NIE : 'documento —') }}{{ $a->empresa ? ', de ' . $a->empresa->nombre . ',' : '' }}
                        {{ $diploma ? 'ha realizado y superado' : 'ha asistido a' }} la acción formativa</p>
                    <p class="curso">{{ $curso->formacion?->nombre }}</p>
                    <p style="margin:0">de {{ $horas }} horas en modalidad {{ $modalidad }}, impartida del {{ $curso->fecha_inicio?->format('d/m/Y') }} al {{ $curso->fecha_fin?->format('d/m/Y') }}
                        (acción {{ $curso->codigo_accion }}, grupo {{ $curso->codigo_grupo }}).</p>
                </div>

                @if ($contenido)
                    <p class="contenido"><strong>Contenidos:</strong> {{ $contenido }}</p>
                @endif

                <div class="pie">
                    <div>
                        <p style="margin:0">{{ $emisor?->municipio ? $emisor->municipio . ', ' : '' }}{{ now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}</p>
                    </div>
                    <div class="firma">{{ $docente ? 'Docente: ' . trim($docente->nombre . ' ' . $docente->primer_apellido) : 'Docente' }}</div>
                    <div class="firma">Por {{ $emisor?->nombre ?? 'la entidad' }}</div>
                </div>
            </div>
        </main>
    @endforeach
</body>

</html>
