@php
    $horas = fn ($h) => rtrim(rtrim(number_format((float) $h, 2, ',', '.'), '0'), ',');
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $fecha = fn ($f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('d/m/Y') : '—';
    $valor = fn ($v) => $v instanceof \BackedEnum ? $v->value : $v;

    $nombre = trim($persona->nombre . ' ' . $persona->primer_apellido . ' ' . $persona->segundo_apellido);
    $documento = $persona->DNI ? 'DNI ' . $persona->DNI : ($persona->NIE ? 'NIE ' . $persona->NIE : '—');
    $domicilioEmpresa = collect([$empresa?->direccion, trim(($empresa?->codigo_postal ?? '') . ' ' . ($empresa?->municipio ?? '')), $empresa?->provincia])->filter()->implode(', ');

    // Autónomo: no es un contrato de trabajo sino de prestación de servicios
    $autonomo = $datos->catagoria === 'AUTONOMO';
    $titulo = $autonomo ? 'Contrato de prestación de servicios docentes' : 'Contrato de trabajo · Docente';

    $cursos = $contrato->cursos;
    $totalHoras = $cursos->sum('numero_horas');
    $inicio = $cursos->min('fecha_inicio');
    $fin = $cursos->max('fecha_fin');
    $hoyLargo = now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
    $ibanCompleto = trim(chunk_split(preg_replace('/\s+/', '', (string) $datos->IBAN), 4, ' '));
    $tipoTrabajador = ['CUENTA AJENA' => 'Cuenta ajena', 'AUTONOMO' => 'Autónomo'][$datos->catagoria] ?? $datos->catagoria;
    // Para frases que terminan en punto: "Formación S.L." no lleva otro punto detrás
    $empresaFrase = rtrim((string) $empresa?->nombre, '.');
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $contrato->codigo }} · {{ $nombre }}</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e7e5e4; color: #1e293b; font: 9.5pt/1.45 'Helvetica Neue', Arial, sans-serif; }
        .hoja { width: 210mm; min-height: 297mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); }
        .barra { position: sticky; top: 0; z-indice: 2; display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 8px; padding: 10px; background: #082A2F; color: #fff; font: 12px Arial, sans-serif; }
        .barra button, .barra a { padding: 8px 16px; border: 0; border-radius: 6px; font: 600 13px Arial, sans-serif; cursor: pointer; text-decoration: none; }
        .barra button { background: #fbbf24; color: #082A2F; }
        .barra a { color: #fff; border: 1px solid rgba(255, 255, 255, .4); }
        .barra span { opacity: .8; }
        h1 { margin: 0; font-size: 15pt; text-transform: uppercase; letter-spacing: .02em; color: #082A2F; }
        h2 { margin: 14px 0 5px; font-size: 8pt; letter-spacing: .08em; text-transform: uppercase; color: #64748b; }
        .cabecera { display: flex; justify-content: space-between; gap: 16px; padding-bottom: 10px; border-bottom: 2px solid #082A2F; }
        .rejilla { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .caja { padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 4px; }
        .caja p { margin: 0; }
        .etiqueta { font-size: 7.5pt; text-transform: uppercase; letter-spacing: .06em; color: #64748b; }
        table { width: 100%; border-collapse: collapse; }
        th { padding: 5px; border-bottom: 1.5px solid #082A2F; font-size: 7.5pt; text-align: left; text-transform: uppercase; color: #475569; }
        td { padding: 5px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .der { text-align: right; white-space: nowrap; }
        .total td { border-top: 1.5px solid #082A2F; border-bottom: 0; font-weight: 700; }
        ol.clausulas { margin: 0; padding-left: 18px; }
        ol.clausulas li { margin-bottom: 5px; text-align: justify; }
        .firmas { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 18px; page-break-inside: avoid; }
        .firma { height: 30mm; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px; }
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
        <a href="{{ route('docente.visualizar', $persona) }}">Volver</a>
        <span>Revisa las cláusulas con vuestra asesoría antes de firmar.</span>
    </div>

    <main class="hoja">
        <header class="cabecera">
            <div>
                <p style="margin:0;font-weight:700;font-size:11pt">{{ $empresa?->nombre }}</p>
                <p style="margin:0">CIF {{ $empresa?->cif }}</p>
                @if ($domicilioEmpresa)<p style="margin:0">{{ $domicilioEmpresa }}</p>@endif
            </div>
            <div style="text-align:right">
                <h1>{{ $titulo }}</h1>
                <span>Nº {{ $contrato->codigo }} · {{ $fecha($contrato->fecha_alta) }}</span>
            </div>
        </header>

        <h2>Reunidos</h2>
        <div class="rejilla">
            <div class="caja">
                <p class="etiqueta">{{ $autonomo ? 'Cliente' : 'Empresa' }}</p>
                <p><strong>{{ $empresa?->nombre }}</strong></p>
                <p>CIF {{ $empresa?->cif }}</p>
                <p>{{ $domicilioEmpresa ?: '—' }}</p>
            </div>
            <div class="caja">
                <p class="etiqueta">{{ $autonomo ? 'Profesional' : 'Trabajador/a' }}</p>
                <p><strong>{{ $nombre }}</strong></p>
                <p>{{ $documento }}@if ($persona->numero_seguridad_social) · NSS {{ $persona->numero_seguridad_social }}@endif</p>
                <p>{{ $persona->direccion ?: '—' }}</p>
                <p>{{ $persona->email }}@if ($persona->telefono) · {{ $persona->telefono }}@endif</p>
            </div>
        </div>

        <h2>Condiciones</h2>
        <div class="caja">
            <table>
                <tr>
                    <td style="border:0;width:25%"><span class="etiqueta">Tipo de contrato</span><br>{{ ucfirst(strtolower($datos->tipo_contrato)) }}</td>
                    <td style="border:0;width:25%"><span class="etiqueta">Tipo de trabajador</span><br>{{ $tipoTrabajador }}</td>
                    <td style="border:0;width:25%"><span class="etiqueta">Convenio</span><br>{{ $datos->convenio }}</td>
                    <td style="border:0;width:25%"><span class="etiqueta">Categoría</span><br>{{ $datos->categoria }}</td>
                </tr>
                <tr>
                    <td style="border:0"><span class="etiqueta">Desde</span><br>{{ $fecha($inicio) }}</td>
                    <td style="border:0"><span class="etiqueta">Hasta</span><br>{{ $fecha($fin) }}</td>
                    <td style="border:0"><span class="etiqueta">Horas en total</span><br>{{ $horas($totalHoras) }} h</td>
                    <td style="border:0"><span class="etiqueta">Cuenta para el pago</span><br>{{ $ibanCompleto ?: '—' }}</td>
                </tr>
            </table>
        </div>

        <h2>Acciones formativas que imparte</h2>
        <table>
            <thead>
                <tr>
                    <th>Curso</th>
                    <th>Lugar</th>
                    <th>Fechas</th>
                    <th>Horario</th>
                    <th class="der">Pres.</th>
                    <th class="der">Virt.</th>
                    <th class="der">Total</th>
                    <th class="der">Retribución</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($cursos as $a)
                    @php $r = $retribuciones[$a->id] ?? null; @endphp
                    <tr>
                        <td><strong>{{ $a->curso?->formacion?->nombre ?? 'Curso' }}</strong><br>
                            <span style="color:#64748b">Acción {{ $a->curso?->codigo_accion }} · Grupo {{ $a->curso?->codigo_grupo }}</span></td>
                        <td>{{ $a->curso?->centro?->nombre ?? (($valor($a->curso?->modalidad) === 'TELEFORMACION') ? 'Teleformación' : '—') }}</td>
                        <td style="white-space:nowrap">{{ $fecha($a->fecha_inicio) }}<br>{{ $fecha($a->fecha_fin) }}</td>
                        <td>{{ $horarios[$a->id] ?? '—' }}</td>
                        <td class="der">{{ $horas($a->horas_presenciales ?? $a->numero_horas) }}</td>
                        <td class="der">{{ $horas($a->horas_virtuales ?? 0) }}</td>
                        <td class="der"><strong>{{ $horas($a->numero_horas) }} h</strong></td>
                        <td class="der">
                            @if ($r)
                                {{ $euros($r->importe) }}{{ $r->tipo === 'PRECIO HORA' ? '/h' : '' }}
                                <br><span style="color:#64748b">{{ ucfirst(strtolower($r->tipo)) }}</span>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td colspan="6">Total</td>
                    <td class="der">{{ $horas($totalHoras) }} h</td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <h2>Cláusulas</h2>
        <ol class="clausulas">
            @if ($autonomo)
                <li><strong>Objeto.</strong> {{ $nombre }} prestará, como profesional autónomo y con sus propios medios, los servicios de docencia de las acciones formativas indicadas, organizadas por {{ $empresaFrase }}.</li>
                <li><strong>Duración.</strong> Del {{ $fecha($inicio) }} al {{ $fecha($fin) }}, ligada a las fechas de cada acción formativa.</li>
                <li><strong>Horas y horario.</strong> {{ $horas($totalHoras) }} horas en total, con el horario de cada acción indicado arriba. Cualquier cambio de horas o de fechas se recogerá en un anexo firmado por ambas partes.</li>
                <li><strong>Honorarios.</strong> Los indicados para cada acción, que se facturarán al terminar cada una y se pagarán por transferencia a la cuenta indicada.</li>
                <li><strong>Obligaciones fiscales.</strong> El profesional está dado de alta como trabajador autónomo y se hace cargo de sus cotizaciones e impuestos.</li>
            @else
                <li><strong>Objeto.</strong> {{ $nombre }} prestará sus servicios como {{ strtolower($datos->categoria) }} impartiendo las acciones formativas indicadas, organizadas por {{ $empresaFrase }}.</li>
                <li><strong>Duración.</strong> Contrato {{ strtolower($datos->tipo_contrato) }}, del {{ $fecha($inicio) }} al {{ $fecha($fin) }}, ligado a las fechas de cada acción formativa.</li>
                <li><strong>Jornada y horario.</strong> {{ $horas($totalHoras) }} horas en total, con el horario de cada acción indicado arriba. Cualquier cambio de horas o de fechas se recogerá en un anexo firmado por ambas partes.</li>
                <li><strong>Retribución.</strong> La indicada para cada acción, que se pagará por transferencia a la cuenta indicada, con las retenciones y cotizaciones que correspondan.</li>
                <li><strong>Convenio.</strong> En lo no previsto se aplica el convenio {{ $datos->convenio }} y la normativa laboral vigente.</li>
            @endif
            <li><strong>Protección de datos.</strong> Ambas partes tratarán los datos personales de alumnos y participantes solo para las acciones formativas y conforme a la normativa de protección de datos.</li>
        </ol>

        @if ($modificaciones->isNotEmpty())
            <h2>Modificaciones (anexos)</h2>
            <table>
                <thead><tr><th>Desde</th><th>Curso</th><th class="der">Horas</th><th>Motivo</th></tr></thead>
                <tbody>
                    @foreach ($modificaciones as $m)
                        <tr>
                            <td style="white-space:nowrap">{{ $fecha($m->fecha_efecto) }}</td>
                            <td>{{ $m->cursoDocente?->curso?->formacion?->nombre ?? 'Curso' }}</td>
                            <td class="der">{{ $horas($m->numero_horas_antes) }} → {{ $horas($m->numero_horas_despues) }} h</td>
                            <td>{{ $m->motivo }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p style="margin-top:16px">Y en prueba de conformidad, firman este contrato por duplicado en ____________________, a {{ $hoyLargo }}.</p>
        <div class="firmas">
            <div class="firma"><span class="etiqueta">Por {{ $empresa?->nombre }}</span></div>
            <div class="firma"><span class="etiqueta">{{ $nombre }}</span></div>
        </div>
    </main>
</body>

</html>
