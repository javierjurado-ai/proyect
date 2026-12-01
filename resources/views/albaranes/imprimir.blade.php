@php
    use App\Models\Enums\TipoMovimiento;

    $tipo = $movimiento->tipo;
    $esEntrega = $tipo === TipoMovimiento::SalidaCurso;
    $esDevolucion = $tipo === TipoMovimiento::DevolucionCurso;
    $esTraspaso = $tipo === TipoMovimiento::Traspaso;

    $nombreCurso = $curso?->formacion?->nombre;
    $responsable = $movimiento->persona ? trim($movimiento->persona->nombre . ' ' . $movimiento->persona->primer_apellido . ' ' . $movimiento->persona->segundo_apellido) : '';
    $direccion = fn ($e) => collect([$e?->direccion, trim(($e?->codigo_postal ?? '') . ' ' . ($e?->municipio ?? '')), $e?->provincia])->filter()->implode(', ');
    $nombreEmisor = $emisor?->nombre ?? config('app.name');
    $nombreClientes = $clientes->pluck('nombre')->implode(', ');
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $movimiento->numero_albaran }} · {{ $movimiento->titulo_albaran }}</title>
    <style>
        @page { size: A4; margin: 14mm 14mm 16mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e7e5e4; color: #1e293b; font: 10pt/1.4 'Helvetica Neue', Arial, sans-serif; }
        .hoja { width: 210mm; min-height: 297mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); }
        .barra { position: sticky; top: 0; display: flex; justify-content: center; gap: 8px; padding: 10px; background: #082A2F; }
        .barra button, .barra a { padding: 8px 16px; border: 0; border-radius: 6px; font: 600 13px Arial, sans-serif; cursor: pointer; text-decoration: none; }
        .barra button { background: #fbbf24; color: #082A2F; }
        .barra a { background: transparent; color: #fff; border: 1px solid rgba(255, 255, 255, .4); }
        h1 { margin: 0; font-size: 17pt; letter-spacing: .02em; text-transform: uppercase; color: #082A2F; }
        h2 { margin: 0 0 4px; font-size: 8pt; letter-spacing: .08em; text-transform: uppercase; color: #64748b; }
        .cabecera { display: flex; justify-content: space-between; gap: 16px; padding-bottom: 10px; border-bottom: 2px solid #082A2F; }
        .numero { text-align: right; }
        .numero strong { display: block; font: 700 13pt 'Courier New', monospace; }
        .rejilla { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin: 12px 0; }
        .caja { padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 4px; }
        .caja p { margin: 0; }
        .ancho { grid-column: 1 / -1; }
        table { width: 100%; border-collapse: collapse; margin: 6px 0 12px; }
        th { padding: 6px; border-bottom: 1.5px solid #082A2F; font-size: 8pt; text-align: left; text-transform: uppercase; color: #475569; }
        td { padding: 7px 6px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .der { text-align: right; }
        .series { margin-top: 2px; font: 8pt 'Courier New', monospace; color: #475569; }
        .estado { white-space: nowrap; font-size: 8.5pt; }
        .nota { margin: 0 0 12px; padding: 8px 10px; border-left: 3px solid #fbbf24; background: #fffbeb; font-size: 8.5pt; }
        .firmas { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 18px; page-break-inside: avoid; }
        .firma { min-height: 46mm; padding: 8px 10px; border: 1px solid #94a3b8; border-radius: 4px; }
        .linea { margin-top: 9px; border-bottom: 1px dotted #94a3b8; padding-bottom: 2px; font-size: 9pt; color: #64748b; }
        .hueco { height: 18mm; }
        .compacto .firma { min-height: 0; }
        .compacto .hueco { height: 10mm; }
        .compacto .linea { margin-top: 6px; }
        .compacto td { padding: 5px 6px; }
        .compacto .rejilla { margin: 8px 0; }
        .compacto .firmas { margin-top: 10px; }
        .compacto .pie { margin-top: 6px; }
        .pie { margin-top: 14px; font-size: 7.5pt; color: #94a3b8; text-align: center; }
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
        @if ($peticion)
            <a href="{{ route('pedidosLogistica.visualizar', $peticion->id) }}">Volver al pedido</a>
        @endif
    </div>

    <main class="hoja {{ $esDevolucion && $movimiento->incidencias->isNotEmpty() ? 'compacto' : '' }}">
        <header class="cabecera">
            <div>
                <p style="margin:0;font-weight:700;font-size:12pt">{{ $nombreEmisor }}</p>
                @if ($emisor)
                    <p style="margin:0">CIF {{ $emisor->cif }}</p>
                    @if ($direccion($emisor))<p style="margin:0">{{ $direccion($emisor) }}</p>@endif
                    @if ($emisor->telefono)<p style="margin:0">Tel. {{ $emisor->telefono }}</p>@endif
                @endif
            </div>
            <div class="numero">
                <h1>{{ $movimiento->titulo_albaran }}</h1>
                <strong>{{ $movimiento->numero_albaran }}</strong>
                <span>Fecha: {{ $movimiento->fecha->format('d/m/Y H:i') }}</span>
                @if ($peticion)<br><span>Pedido nº {{ $peticion->id }}</span>@endif
            </div>
        </header>

        <section class="rejilla">
            @if ($esTraspaso)
                <div class="caja">
                    <h2>Sale de</h2>
                    <p><strong>{{ $movimiento->almacenOrigen?->nombre }}</strong></p>
                    <p>{{ $direccion($movimiento->almacenOrigen) }}</p>
                </div>
                <div class="caja">
                    <h2>Llega a</h2>
                    <p><strong>{{ $movimiento->almacenDestino?->nombre }}</strong></p>
                    <p>{{ $direccion($movimiento->almacenDestino) }}</p>
                </div>
            @else
                <div class="caja">
                    <h2>{{ $esEntrega ? 'Cliente' : 'Devuelve' }}</h2>
                    @forelse ($clientes as $c)
                        <p><strong>{{ $c->nombre }}</strong> · CIF {{ $c->cif }}</p>
                    @empty
                        <p>—</p>
                    @endforelse
                </div>
                <div class="caja">
                    @if ($esEntrega)
                        <h2>Lugar de entrega</h2>
                        <p>{{ $lugarEntrega ?? '—' }}</p>
                        <p style="color:#64748b">Sale de: {{ $movimiento->almacenOrigen?->nombre }}</p>
                    @else
                        <h2>Vuelve al almacén</h2>
                        <p><strong>{{ $movimiento->almacenDestino?->nombre }}</strong></p>
                        <p>{{ $direccion($movimiento->almacenDestino) }}</p>
                    @endif
                </div>
            @endif

            @if ($curso)
                <div class="caja ancho">
                    <h2>Acción formativa</h2>
                    <p>
                        <strong>{{ $nombreCurso ?? 'Curso' }}</strong>
                        · Acción {{ $curso->codigo_accion }} / Grupo {{ $curso->codigo_grupo }}
                        · Del {{ $curso->fecha_inicio?->format('d/m/Y') }} al {{ $curso->fecha_fin?->format('d/m/Y') }}
                        @if ($curso->modalidad) · {{ ucfirst(strtolower($curso->modalidad->value)) }} @endif
                    </p>
                </div>
            @endif
        </section>

        <table>
            <thead>
                <tr>
                    <th style="width:16%">Código</th>
                    <th>Artículo</th>
                    <th class="der" style="width:10%">Cantidad</th>
                    @if ($esEntrega)
                        <th style="width:20%">Se devuelve</th>
                    @elseif ($esDevolucion)
                        <th style="width:30%">Estado al recibir</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($lineas as $l)
                    <tr>
                        <td style="font-family:'Courier New',monospace">{{ $l['articulo']?->codigo }}</td>
                        <td>
                            {{ $l['articulo']?->nombre }}
                            @if ($l['series']->isNotEmpty())
                                <div class="series">Nº serie: {{ $l['series']->implode(', ') }}</div>
                            @endif
                        </td>
                        <td class="der"><strong>{{ $l['cantidad'] }}</strong></td>
                        @if ($esEntrega)
                            <td>
                                @if ($l['articulo']?->retornable?->value === 'SI')
                                    Sí{{ $peticion?->fecha_devolucion_prevista ? ', antes del ' . $peticion->fecha_devolucion_prevista->format('d/m/Y') : '' }}
                                @else
                                    No, se lo queda el alumno
                                @endif
                            </td>
                        @elseif ($esDevolucion)
                            <td class="estado">☐ Correcto &nbsp; ☐ Dañado &nbsp; ☐ Incompleto</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($esDevolucion && $movimiento->incidencias->isNotEmpty())
            <h2 style="margin-top:4px">Incidencias registradas</h2>
            <table>
                <thead>
                    <tr>
                        <th>Artículo</th>
                        <th class="der" style="width:10%">Cantidad</th>
                        <th style="width:22%">Incidencia</th>
                        <th class="der" style="width:18%">Cargo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($movimiento->incidencias as $inc)
                        <tr>
                            <td>
                                {{ $inc->articulo?->nombre }}
                                @if ($inc->unidad)<div class="series">Nº serie: {{ $inc->unidad->numero_serie }}</div>@endif
                                @if ($inc->descripcion)<div style="font-size:8.5pt;color:#475569">{{ $inc->descripcion }}</div>@endif
                            </td>
                            <td class="der">{{ $inc->cantidad }}</td>
                            <td>{{ $inc->tipo->texto() }}{{ $inc->baja && $inc->tipo->value !== 'PERDIDO' ? ' · baja' : '' }}</td>
                            <td class="der">
                                {{ $inc->tieneCargo() ? number_format((float) $inc->importe_cargo, 2, ',', '.') . ' € + IVA' : '—' }}
                                @if ($inc->tieneCargo() && $inc->empresa)<div style="font-size:8pt;color:#64748b">{{ $inc->empresa->nombre }}</div>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if (! $esDevolucion && ($peticion?->transportista || $movimiento->referencia))
            <p style="margin:0 0 10px">
                <strong>Transporte:</strong> {{ $peticion?->transportista ?? '—' }}
                @if ($movimiento->referencia) · Nº de seguimiento: {{ $movimiento->referencia }} @endif
            </p>
        @endif

        @if ($movimiento->observaciones)
            <p style="margin:0 0 10px"><strong>Observaciones:</strong> {{ $movimiento->observaciones }}</p>
        @endif

        @if ($esEntrega && $hayRetornable)
            <p class="nota">
                El material marcado como retornable es propiedad de {{ $nombreEmisor }} y se cede en alquiler para la acción formativa indicada.
                Debe devolverse completo y en el mismo estado{{ $peticion?->fecha_devolucion_prevista ? ' antes del ' . $peticion->fecha_devolucion_prevista->format('d/m/Y') : ' al finalizar el curso' }}.
                Las pérdidas o daños podrán facturarse aparte.
            </p>
        @elseif ($esDevolucion)
            <p class="nota">Marque el estado de cada artículo al recibirlo. Si algo llega dañado o incompleto, anótelo en observaciones antes de firmar.</p>
        @endif

        <section class="firmas">
            <div class="firma">
                <h2>{{ $esDevolucion ? 'Devuelve' : 'Entrega' }}</h2>
                @if ($esDevolucion)
                    <div class="linea">Empresa: {{ $nombreClientes }}</div>
                    <div class="linea">Nombre:</div>
                    <div class="linea">DNI:</div>
                @else
                    <div class="linea">Nombre: {{ $responsable }}</div>
                    <div class="linea">{{ $nombreEmisor }}</div>
                @endif
                <div class="hueco"></div>
                <div class="linea">Firma</div>
            </div>
            <div class="firma">
                <h2>{{ $esDevolucion ? 'Recibe en almacén' : 'Recibe' }}</h2>
                @if ($esDevolucion)
                    <div class="linea">Nombre: {{ $responsable }}</div>
                    <div class="linea">{{ $movimiento->almacenDestino?->nombre }}</div>
                @else
                    @if (! $esTraspaso)<div class="linea">Empresa: {{ $nombreClientes }}</div>@endif
                    <div class="linea">Nombre:</div>
                    <div class="linea">DNI:</div>
                @endif
                <div class="linea">Fecha:</div>
                <div class="hueco"></div>
                <div class="linea">Firma</div>
            </div>
        </section>

        <p class="pie">{{ $movimiento->numero_albaran }} · Conserve este albarán junto a la documentación de la acción formativa.</p>
    </main>
</body>

</html>
