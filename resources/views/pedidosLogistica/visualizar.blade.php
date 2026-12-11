@php
    $traspaso = $peticion->esTraspaso();
    $curso = $peticion->curso;
    $nombreCurso = $curso?->formacion?->nombre ?? ($curso ? 'Curso ' . $curso->codigo_accion . '/' . $curso->codigo_grupo : null);
    $titulo = $traspaso
        ? 'Traspaso #' . $peticion->id . ' · ' . ($peticion->almacen?->nombre) . ' → ' . ($peticion->almacenDestino?->nombre)
        : 'Petición #' . $peticion->id . ($nombreCurso ? ' · ' . $nombreCurso : '');
    $colorEstado = ['PENDIENTE' => 'ambar', 'EN_PROCESO' => 'azul', 'ENTREGADA' => 'verde', 'DEVUELTA' => 'gris', 'COMPLETADA' => 'verde', 'CANCELADA' => 'rojo'];
    $textoEstado = ['PENDIENTE' => 'Pendiente', 'EN_PROCESO' => 'Servida en parte', 'ENTREGADA' => 'Entregada', 'DEVUELTA' => 'Devuelta', 'COMPLETADA' => 'Completada', 'CANCELADA' => 'Cancelada'];
    $textoMov = ['SALIDA_CURSO' => 'Salida a curso', 'DEVOLUCION_CURSO' => 'Devolución', 'TRASPASO' => 'Traspaso', 'ENTRADA_COMPRA' => 'Entrada', 'AJUSTE' => 'Ajuste', 'BAJA' => 'Baja'];
    $hayFalta = $lineas->sum('falta') > 0;
    $conAlquiler = ! $traspaso && count($alquiler) > 0;
    $totalAlquiler = array_sum(array_column($alquiler, 'importe'));
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
@endphp

<x-interfaz.layout.app :titulo="$traspaso ? 'Traspaso' : 'Petición de material'" :rol="$rol" :usuario="$nombre">

    <a href="{{ $traspaso ? route('traspaso.indice') : route('pedidosLogistica.indice') }}" class="mb-4 inline-block text-sm font-semibold text-marca-900 hover:underline">
        ← {{ $traspaso ? 'Traspasos entre almacenes' : 'Pedidos de material' }}
    </a>

    <x-interfaz.panel.cabecera :titulo="$titulo"
        :subtitulo="'Pedida por ' . ($peticion->solicitante ? trim($peticion->solicitante->nombre . ' ' . $peticion->solicitante->primer_apellido) : '—') . ' el ' . $peticion->fecha->format('d/m/Y')">
        <x-slot:acciones>
            <x-interfaz.panel.etiqueta :color="$colorEstado[$peticion->estado->value] ?? 'gris'" class="px-3 py-1 text-sm">
                {{ $textoEstado[$peticion->estado->value] ?? $peticion->estado->value }}
            </x-interfaz.panel.etiqueta>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />

    {{-- Datos principales --}}
    <dl class="mb-6 grid gap-px overflow-hidden rounded-xl border border-stone-200 bg-stone-200 sm:grid-cols-2 lg:grid-cols-4">
        <div class="bg-white px-4 py-3"><dt class="text-xs text-slate-500">Sale de</dt>
            <dd class="mt-1 text-sm font-semibold">
                @if ($almacenesCambio->isNotEmpty())
                    <form method="POST" action="{{ route('pedidosLogistica.cambiarAlmacen', $peticion->id) }}">
                        @csrf
                        <select name="almacen_id" onchange="this.form.submit()" aria-label="Almacén del que sale" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1 text-sm">
                            @if (! $peticion->almacen_id)<option value="">-- Elige almacén --</option>@endif
                            @foreach ($almacenesCambio as $idAlm => $nombreAlm)
                                <option value="{{ $idAlm }}" @selected($peticion->almacen_id === $idAlm)>{{ $nombreAlm }}</option>
                            @endforeach
                        </select>
                    </form>
                @else
                    {{ $peticion->almacen?->nombre ?? '—' }}
                @endif
            </dd></div>
        <div class="bg-white px-4 py-3"><dt class="text-xs text-slate-500">Va a</dt><dd class="mt-1 text-sm font-semibold">{{ $traspaso ? $peticion->almacenDestino?->nombre : ($peticion->centro?->nombre ?? '—') }}</dd></div>
        <div class="bg-white px-4 py-3"><dt class="text-xs text-slate-500">Se necesita</dt><dd class="mt-1 text-sm font-semibold">{{ $peticion->fecha_necesaria?->format('d/m/Y') ?? 'Sin fecha' }}</dd></div>
        <div class="bg-white px-4 py-3">
            <dt class="text-xs text-slate-500">{{ $traspaso ? 'Para el curso' : 'Devolución prevista' }}</dt>
            <dd class="mt-1 text-sm font-semibold">{{ $traspaso ? ($nombreCurso ?? '—') : ($peticion->fecha_devolucion_prevista?->format('d/m/Y') ?? '—') }}</dd>
        </div>
    </dl>

    @if ($peticion->transportista || $peticion->seguimiento || (float) $peticion->coste_envio > 0)
        <p class="mb-3 text-sm text-slate-600">
            <strong>Envío:</strong>
            {{ collect([
                $peticion->transportista,
                $peticion->seguimiento ? 'seguimiento ' . $peticion->seguimiento : null,
                (float) $peticion->coste_envio > 0 ? number_format((float) $peticion->coste_envio, 2, ',', '.') . ' €' : null,
            ])->filter()->implode(' · ') }}
        </p>
    @endif

    @if ($peticion->observaciones)
        <p class="mb-6 rounded-lg bg-stone-200/60 px-4 py-3 text-sm text-slate-700"><strong>Nota:</strong> {{ $peticion->observaciones }}</p>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">

        {{-- Material --}}
        <div class="flex flex-col gap-6 lg:col-span-2">
            <x-interfaz.panel.tarjeta titulo="Material solicitado">
                <x-tabla.tabla :columnas="array_merge(
                    ['Artículo', ['Pedido', 'right'], ['Servido', 'right'], ['Devuelto', 'right'], ['En ' . ($peticion->almacen?->nombre ?? 'almacén'), 'right']],
                    $conAlquiler ? [['Alquiler', 'right']] : []
                )">
                    @foreach ($lineas as $l)
                        @php $p = $l['producto']; @endphp
                        <tr>
                            <td class="px-4 py-3">
                                <span class="font-semibold">{{ $p->articulo?->nombre ?? $p->producto }}</span>
                                @if ($p->articulo)
                                    <p class="text-xs text-slate-500">{{ $p->articulo->codigo }}{{ $p->articulo->retornable?->value === 'SI' ? ' · se devuelve' : ' · no se devuelve' }}</p>
                                @elseif ($catalogo->isNotEmpty() && $p->cantidad_servida === 0)
                                    <p class="text-xs text-amber-700">No es del catálogo: asígnale un artículo para poder servirlo</p>
                                    <form method="POST" action="{{ route('pedidosLogistica.asignarArticulo', [$peticion->id, $p->id]) }}" class="mt-1 flex gap-2">
                                        @csrf
                                        <select name="articulo_id" required aria-label="Artículo para {{ $p->producto }}" class="min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-2 py-1 text-xs">
                                            <option value="">-- Artículo --</option>
                                            @foreach ($catalogo as $art)
                                                <option value="{{ $art->id }}">{{ $art->nombre }} ({{ $art->codigo }})</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="rounded-md bg-marca-900 px-2 py-1 text-xs font-semibold text-white hover:bg-marca-800">Asignar</button>
                                    </form>
                                @else
                                    <p class="text-xs text-amber-700">No es del catálogo</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">{{ $p->cantidad }}</td>
                            <td class="px-4 py-3 text-right font-semibold">{{ $p->cantidad_servida }}</td>
                            <td class="px-4 py-3 text-right">
                                {{ $traspaso ? '—' : $p->cantidad_devuelta }}
                                @if ($p->cantidad_perdida > 0)
                                    <p class="text-xs font-semibold text-red-700">{{ $p->cantidad_perdida }} {{ $p->cantidad_perdida === 1 ? 'perdida' : 'perdidas' }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <span class="font-semibold {{ $l['falta'] > 0 ? 'text-red-700' : 'text-emerald-700' }}">
                                    {{ $l['enAlmacen'] }}{{ $l['falta'] > 0 ? ' · faltan ' . $l['falta'] : '' }}
                                </span>
                            </td>
                            @if ($conAlquiler)
                                @php $a = $alquiler[$p->id] ?? null; @endphp
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @if ($a)
                                        <span class="font-semibold">{{ $euros($a['importe']) }}</span>
                                        <p class="text-xs text-slate-500">
                                            {{ $euros($a['precio']) }} {{ $a['por']->texto() }}{{ $a['dias'] ? ' · ' . $a['dias'] . ' días' : '' }}
                                        </p>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </x-tabla.tabla>

                @if ($conAlquiler)
                    @php
                        $pendientesFact = $facturacion['pendientes'];
                        $facturasAlq = $facturacion['facturas'];
                        $numFactura = fn ($f) => ($f->numero_completo ?? ('#' . $f->id . ' (borrador)')) . ' · ' . $f->empresa?->nombre;
                    @endphp
                    <div class="mt-4 flex flex-col gap-3 border-t border-stone-200 pt-4 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                @if ($pendientesFact->isEmpty() && $facturasAlq->isNotEmpty())
                                    <x-interfaz.panel.etiqueta color="verde">Facturado</x-interfaz.panel.etiqueta>
                                @elseif ($facturasAlq->isNotEmpty())
                                    <x-interfaz.panel.etiqueta color="azul">Facturado en parte</x-interfaz.panel.etiqueta>
                                @else
                                    <x-interfaz.panel.etiqueta color="ambar">Pendiente de facturar</x-interfaz.panel.etiqueta>
                                @endif
                                @if ($peticion->estado->value === 'PENDIENTE')
                                    <span class="ml-1 text-slate-500">· se calculará al servir</span>
                                @endif
                            </div>
                            <p>Total alquiler (sin IVA): <strong class="text-base">{{ $euros($totalAlquiler) }}</strong></p>
                        </div>

                        @if (count($facturacion['reparto']) > 1)
                            <p class="text-slate-600">
                                Se reparte entre las empresas del curso según sus alumnos:
                                {{ collect($facturacion['reparto'])->map(fn ($r) => $r['empresa']->nombre . ' ' . round($r['parte'] * 100) . ' %')->implode(' · ') }}
                            </p>
                        @elseif (empty($facturacion['reparto']))
                            <p class="text-amber-700">El curso no tiene empresas cliente: no se podrá facturar hasta añadirlas.</p>
                        @endif

                        @if ($facturasAlq->isNotEmpty())
                            <p class="text-slate-600">Facturas: {{ $facturasAlq->map($numFactura)->implode(' · ') }}</p>
                        @endif
                        @if ($pendientesFact->isNotEmpty() && $facturasAlq->isNotEmpty())
                            <p class="text-slate-600">Falta facturar a: {{ $pendientesFact->pluck('nombre')->implode(', ') }}</p>
                        @endif
                    </div>
                @endif
            </x-interfaz.panel.tarjeta>

            @if (! empty($reserva))
                @php
                    $faltaTotal = array_sum(array_column($reserva, 'falta'));
                    $nombreCursoR = fn ($c) => $c?->formacion?->nombre ?? ($c ? 'Curso ' . $c->codigo_accion . '/' . $c->codigo_grupo : 'curso');
                @endphp
                <x-interfaz.panel.tarjeta titulo="Disponibilidad en sus fechas"
                    :enlace="route('disponibilidad.indice', ['almacen_id' => $peticion->almacen_id, 'desde' => $periodo[0]->max(today())->toDateString()])" textoEnlace="Ver calendario">
                    <p class="mb-3 text-sm text-slate-600">
                        Del {{ $periodo[0]->format('d/m/Y') }} al {{ $periodo[1]->format('d/m/Y') }} en {{ $peticion->almacen?->nombre }},
                        contando lo que reservan otros pedidos y lo que vuelve antes.
                    </p>
                    @if ($faltaTotal > 0)
                        <div role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
                            No llega todo el material para estas fechas. Puedes traspasarlo desde otro almacén, comprar más o hablar con los otros cursos.
                        </div>
                    @endif
                    <ul class="flex flex-col divide-y divide-stone-200 text-sm">
                        @foreach ($reserva as $lineaId => $r)
                            @php $prod = $peticion->peticionProductos->firstWhere('id', $lineaId); @endphp
                            <li class="py-2">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span><strong>{{ $prod->articulo?->nombre }}</strong> · necesita {{ $r['necesita'] }}</span>
                                    @if ($r['falta'] > 0)
                                        <x-interfaz.panel.etiqueta color="rojo">Faltan {{ $r['falta'] }} el {{ $r['dia']->format('d/m') }}</x-interfaz.panel.etiqueta>
                                    @else
                                        <x-interfaz.panel.etiqueta color="verde">Llega · quedan {{ $r['libres'] - $r['necesita'] }} libres</x-interfaz.panel.etiqueta>
                                    @endif
                                </div>
                                @if ($r['conflictos']->isNotEmpty())
                                    <p class="mt-1 text-xs text-slate-600">
                                        Ese día también lo reservan:
                                        @foreach ($r['conflictos'] as $c)
                                            <a href="{{ route('pedidosLogistica.visualizar', $c['pedido']->id) }}" class="font-semibold text-marca-900 hover:underline">
                                                {{ $c['cantidad'] }} para {{ $nombreCursoR($c['pedido']->curso) }} (#{{ $c['pedido']->id }}, {{ $c['desde']->format('d/m') }}–{{ $c['hasta']->format('d/m') }})</a>{{ $loop->last ? '' : ',' }}
                                        @endforeach
                                    </p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </x-interfaz.panel.tarjeta>
            @endif

            @if ($peticion->incidencias->isNotEmpty())
                @php $colorTipo = ['DANADO' => 'rojo', 'INCOMPLETO' => 'ambar', 'PERDIDO' => 'gris']; @endphp
                <x-interfaz.panel.tarjeta titulo="Incidencias" :enlace="route('incidencia.indice', ['filtro' => 'todas'])" textoEnlace="Ver todas">
                    <ul class="flex flex-col divide-y divide-stone-200 text-sm">
                        @foreach ($peticion->incidencias->sortByDesc('fecha') as $inc)
                            <li class="flex flex-wrap items-start justify-between gap-3 py-3">
                                <div>
                                    <x-interfaz.panel.etiqueta :color="$colorTipo[$inc->tipo->value] ?? 'gris'">{{ $inc->tipo->texto() }}</x-interfaz.panel.etiqueta>
                                    <strong class="ml-1">{{ $inc->cantidad }} × {{ $inc->articulo?->nombre }}</strong>
                                    @if ($inc->unidad)<span class="font-mono text-xs text-slate-500">· {{ $inc->unidad->numero_serie }}</span>@endif
                                    <p class="text-xs text-slate-500">
                                        {{ $inc->fecha->format('d/m/Y') }}
                                        · {{ $inc->estaAbierta() ? 'en reparación' : ($inc->baja ? 'dado de baja' : 'vuelto al almacén') }}
                                        @if ($inc->descripcion) · {{ $inc->descripcion }} @endif
                                    </p>
                                </div>
                                <div class="flex items-center gap-3 text-right">
                                    @if ($inc->tieneCargo())
                                        <div>
                                            <span class="font-semibold">{{ $euros($inc->importe_cargo) }}</span>
                                            <p class="text-xs {{ $inc->lineasFactura->isNotEmpty() ? 'text-emerald-700' : 'text-amber-700' }}">
                                                {{ $inc->empresa?->nombre }} · {{ $inc->lineasFactura->isNotEmpty() ? 'facturado' : 'sin facturar' }}
                                            </p>
                                        </div>
                                    @endif
                                    @if ($inc->estaAbierta())
                                        <form method="POST" action="{{ route('incidencia.resolver', $inc->id) }}">
                                            @csrf
                                            <button type="submit" class="rounded-lg bg-marca-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-marca-800">Marcar reparada</button>
                                        </form>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-interfaz.panel.tarjeta>
            @endif

            @if (! $traspaso && $curso && $peticion->peticionProductos->contains(fn ($l) => $l->cantidad_servida > 0 && $l->articulo?->retornable?->value === 'NO'))
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-stone-200 bg-white px-4 py-3 text-sm">
                    <span>Parte del material se lo quedan los alumnos: hay que registrar la entrega y la hoja de recibí firmada.</span>
                    <a href="{{ route('materialAlumnos.ver', $curso) }}" class="rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-marca-900 hover:bg-stone-50">Entrega a alumnos</a>
                </div>
            @endif

            <x-interfaz.panel.tarjeta titulo="Historial">
                @if ($peticion->movimientos->isEmpty())
                    <p class="text-sm text-slate-500">Todavía no ha salido ni vuelto nada.</p>
                @else
                    <ol class="flex flex-col gap-3 text-sm">
                        @foreach ($peticion->movimientos->sortByDesc('fecha') as $m)
                            <li class="flex gap-3">
                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $m->tipo->value === 'DEVOLUCION_CURSO' ? 'bg-sky-600' : 'bg-emerald-600' }}"></span>
                                <div>
                                    <strong>{{ $textoMov[$m->tipo->value] ?? $m->tipo->value }}</strong>
                                    · {{ $m->lineas->groupBy('articulo_id')->map(fn ($g) => $g->sum('cantidad') . ' ' . mb_strtolower($g->first()->articulo?->nombre))->implode(', ') }}
                                    @if ($m->lineas->whereNotNull('articulo_serie_id')->isNotEmpty())
                                        <span class="text-slate-500">({{ $m->lineas->pluck('unidad.numero_serie')->filter()->implode(', ') }})</span>
                                    @endif
                                    <p class="text-slate-500">{{ $m->fecha->format('d/m/Y H:i') }} · {{ $m->persona ? trim($m->persona->nombre . ' ' . $m->persona->primer_apellido) : '' }}{{ $m->referencia ? ' · ' . $m->referencia : '' }}</p>

                                    @if ($m->tieneAlbaran())
                                        <div class="mt-2 flex flex-wrap items-center gap-2">
                                            <a href="{{ route('albaran.imprimir', $m->id) }}" target="_blank" rel="noopener"
                                                class="inline-flex items-center rounded-lg border border-stone-300 bg-white px-3 py-1 text-xs font-semibold text-marca-900 hover:bg-stone-50">
                                                Albarán {{ $m->numero_albaran }}
                                            </a>
                                            @if ($m->estaFirmado())
                                                <x-interfaz.panel.etiqueta color="verde">Firmado</x-interfaz.panel.etiqueta>
                                                <a href="{{ route('albaran.firmado.ver', $m->id) }}" target="_blank" rel="noopener" class="text-xs font-semibold text-marca-900 hover:underline">
                                                    Ver firmado
                                                </a>
                                                <span class="text-xs text-slate-500">· {{ $m->firmado_por }}, {{ $m->fecha_firma?->format('d/m/Y') }}</span>
                                            @else
                                                <x-interfaz.panel.etiqueta color="ambar">Sin firmar</x-interfaz.panel.etiqueta>
                                            @endif
                                        </div>

                                        <details class="mt-2" @if ($errors->any() && (int) old('movimiento_id') === $m->id) open @endif>
                                            <summary class="cursor-pointer text-xs font-semibold text-marca-900 hover:underline">
                                                {{ $m->estaFirmado() ? 'Sustituir el albarán firmado' : 'Subir el albarán firmado' }}
                                            </summary>
                                            <form method="POST" action="{{ route('albaran.firmado.subir', $m->id) }}" enctype="multipart/form-data"
                                                class="mt-2 grid gap-2 rounded-lg border border-stone-200 bg-stone-50 p-3 sm:grid-cols-2">
                                                @csrf
                                                <input type="hidden" name="movimiento_id" value="{{ $m->id }}">
                                                <label class="text-xs text-slate-600 sm:col-span-2">Archivo (PDF, JPG o PNG, máx. 10 MB)
                                                    <input type="file" name="documento" accept=".pdf,.jpg,.jpeg,.png" required
                                                        class="mt-1 block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-marca-900 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white">
                                                </label>
                                                <label class="text-xs text-slate-600">Firmado por
                                                    <input type="text" name="firmado_por" maxlength="100" required value="{{ (int) old('movimiento_id') === $m->id ? old('firmado_por') : '' }}"
                                                        class="mt-1 block w-full rounded-lg border border-stone-300 px-3 py-1.5 text-sm">
                                                </label>
                                                <label class="text-xs text-slate-600">Fecha de la firma
                                                    <input type="date" name="fecha_firma" required max="{{ now()->toDateString() }}"
                                                        value="{{ (int) old('movimiento_id') === $m->id ? old('fecha_firma') : now()->toDateString() }}"
                                                        class="mt-1 block w-full rounded-lg border border-stone-300 px-3 py-1.5 text-sm">
                                                </label>
                                                <div class="sm:col-span-2">
                                                    <button type="submit" class="rounded-lg bg-marca-900 px-4 py-2 text-xs font-semibold text-white hover:bg-marca-800">Guardar</button>
                                                </div>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-interfaz.panel.tarjeta>
        </div>

        {{-- Acciones --}}
        <div class="flex flex-col gap-6">
            @if ($puedeServir)
                <x-interfaz.panel.tarjeta :titulo="$traspaso ? 'Enviar traspaso' : 'Servir material'">
                    <p class="mb-4 text-sm text-slate-600">
                        {{ $traspaso
                            ? 'El material sale de ' . $peticion->almacen?->nombre . ' y entra en ' . $peticion->almacenDestino?->nombre . ' al confirmar.'
                            : 'Se descuenta del almacén y los equipos quedan prestados al curso hasta que se devuelvan.' }}
                    </p>

                    @if ($hayFalta)
                        <div role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-3 text-sm text-red-800">
                            Falta stock en {{ $peticion->almacen?->nombre }}. Puedes servir lo que hay y el resto más tarde.
                            @foreach ($lineas->where('falta', '>', 0) as $l)
                                @foreach ($l['otrosAlmacenes'] as $s)
                                    @if (! $traspaso)
                                        <div class="mt-2 flex flex-wrap items-center gap-2">
                                            <span><strong>{{ $s->almacen?->nombre }}</strong> tiene {{ $s->cantidad }} de {{ mb_strtolower($l['producto']->articulo?->nombre) }}.</span>
                                            <a href="{{ route('traspaso.formularioTraspaso', ['origen' => $s->almacen_id, 'destino' => $peticion->almacen_id, 'articulo_id' => $l['producto']->articulo_id, 'cantidad' => min($l['falta'], $s->cantidad), 'curso_id' => $peticion->curso_id]) }}"
                                                class="inline-flex items-center rounded-lg bg-red-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-900">
                                                Pedir {{ min($l['falta'], $s->cantidad) }} a {{ $s->almacen?->nombre }}
                                            </a>
                                        </div>
                                    @endif
                                @endforeach
                            @endforeach
                        </div>
                    @endif

                    <form method="POST" action="{{ route('pedidosLogistica.servir', $peticion->id) }}" class="flex flex-col gap-4">
                        @csrf
                        @foreach ($lineas->where('porServir', '>', 0)->values() as $i => $l)
                            @php $p = $l['producto']; @endphp
                            <input type="hidden" name="lineas[{{ $i }}][peticion_producto_id]" value="{{ $p->id }}">
                            <div>
                                <label for="servir-{{ $p->id }}" class="mb-1 block text-sm font-medium text-slate-700">
                                    {{ $p->articulo?->nombre ?? $p->producto }} <span class="font-normal text-slate-500">· quedan {{ $l['porServir'] }}</span>
                                </label>
                                <input id="servir-{{ $p->id }}" type="number" min="0" max="{{ $l['porServir'] }}" name="lineas[{{ $i }}][cantidad]"
                                    value="{{ old("lineas.$i.cantidad", min($l['porServir'], $l['enAlmacen'])) }}"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                @if ($p->articulo?->controla_serie?->value === 'SI')
                                    <p class="mt-1 text-xs text-slate-500">Se cogen automáticamente las unidades disponibles por nº de serie.</p>
                                @endif
                            </div>
                        @endforeach
                        <x-formulario.entrada name="transportista" label="Transportista" placeholder="Opcional" />
                        <x-formulario.entrada name="seguimiento" label="Nº de seguimiento" placeholder="Opcional" />
                        <x-formulario.entrada name="coste_envio" label="Coste del envío (€)" type="number" min="0" step="0.01" placeholder="Opcional: transporte o mensajería" />
                        <button type="submit" class="rounded-lg bg-marca-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-marca-900">
                            {{ $traspaso ? 'Enviar' : 'Confirmar salida' }}
                        </button>
                    </form>
                </x-interfaz.panel.tarjeta>
            @endif

            @if ($puedeDevolver)
                <x-interfaz.panel.tarjeta titulo="Registrar devolución">
                    <p class="mb-4 text-sm text-slate-600">Lo que vuelve entra otra vez en el stock de {{ $peticion->almacen?->nombre }}. Los fungibles no se devuelven.</p>
                    @php
                        $lineasFuera = $lineas->where('porDevolver', '>', 0)->values();
                        $opcionesLinea = $lineasFuera->map(fn ($l) => [
                            'id'       => $l['producto']->id,
                            'nombre'   => $l['producto']->articulo?->nombre,
                            'fuera'    => $l['porDevolver'],
                            'unidades' => ($unidadesFuera->get($l['producto']->articulo_id) ?? collect())->map(fn ($ns, $id) => ['id' => $id, 'ns' => $ns])->values(),
                        ]);
                    @endphp
                    <form method="POST" action="{{ route('pedidosLogistica.devolver', $peticion->id) }}" class="flex flex-col gap-4" id="form-devolucion">
                        @csrf
                        @foreach ($lineasFuera as $i => $l)
                            @php $p = $l['producto']; @endphp
                            <input type="hidden" name="lineas[{{ $i }}][peticion_producto_id]" value="{{ $p->id }}">
                            <div>
                                <label for="devolver-{{ $p->id }}" class="mb-1 block text-sm font-medium text-slate-700">
                                    {{ $p->articulo?->nombre }} <span class="font-normal text-slate-500">· fuera {{ $l['porDevolver'] }} · ¿cuántos vuelven?</span>
                                </label>
                                <input id="devolver-{{ $p->id }}" type="number" min="0" max="{{ $l['porDevolver'] }}" name="lineas[{{ $i }}][cantidad]"
                                    value="{{ $l['porDevolver'] }}" data-fuera="{{ $l['porDevolver'] }}" data-linea="{{ $p->id }}"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            </div>
                        @endforeach

                        {{-- Incidencias: material dañado, incompleto o perdido --}}
                        <div class="rounded-lg border border-stone-200 bg-stone-50 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-sm font-semibold text-slate-700">Incidencias</p>
                                <button type="button" id="anadir-incidencia" class="rounded-lg border border-stone-300 bg-white px-3 py-1 text-xs font-semibold text-marca-900 hover:bg-stone-100">
                                    + Añadir
                                </button>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">¿Vuelve algo roto, incompleto o falta algo? Lo perdido se descuenta solo de lo que vuelve.</p>
                            <div id="incidencias" class="mt-3 flex flex-col gap-3"></div>
                        </div>

                        <button type="submit" class="rounded-lg border border-stone-300 bg-white px-4 py-2.5 text-sm font-semibold text-marca-900 hover:bg-stone-50">
                            Confirmar devolución
                        </button>
                    </form>

                    <template id="plantilla-incidencia">
                        <div class="incidencia relative flex flex-col gap-2 rounded-lg border border-stone-300 bg-white p-3 text-sm">
                            <button type="button" class="quitar absolute right-2 top-1 text-lg leading-none text-slate-400 hover:text-red-700" aria-label="Quitar incidencia">×</button>
                            <label class="text-xs text-slate-600">Material
                                <select data-campo="peticion_producto_id" class="mt-1 block w-full rounded-lg border border-slate-300 px-2 py-1.5"></select>
                            </label>
                            <label class="text-xs text-slate-600 campo-unidad">Unidad (nº de serie)
                                <select data-campo="articulo_serie_id" class="mt-1 block w-full rounded-lg border border-slate-300 px-2 py-1.5"></select>
                            </label>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="text-xs text-slate-600">Qué pasa
                                    <select data-campo="tipo" class="mt-1 block w-full rounded-lg border border-slate-300 px-2 py-1.5">
                                        @foreach (\App\Models\Enums\TipoIncidencia::opciones() as $valor => $texto)
                                            <option value="{{ $valor }}">{{ $texto }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="text-xs text-slate-600 campo-cantidad">Cantidad
                                    <input type="number" min="1" value="1" data-campo="cantidad" class="mt-1 block w-full rounded-lg border border-slate-300 px-2 py-1.5">
                                </label>
                            </div>
                            <label class="campo-baja flex items-center gap-2 text-xs text-slate-700">
                                <input type="checkbox" value="1" data-campo="baja"> No tiene arreglo: dar de baja
                            </label>
                            <label class="text-xs text-slate-600">Descripción
                                <input type="text" maxlength="300" data-campo="descripcion" placeholder="Pantalla rota, falta el cargador..." class="mt-1 block w-full rounded-lg border border-slate-300 px-2 py-1.5">
                            </label>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="text-xs text-slate-600">Cargo a la empresa (€)
                                    <input type="number" min="0" step="0.01" data-campo="importe_cargo" placeholder="0,00" class="mt-1 block w-full rounded-lg border border-slate-300 px-2 py-1.5">
                                </label>
                                @if ($empresasCurso->count() > 1)
                                    <label class="text-xs text-slate-600">Se cobra a
                                        <select data-campo="empresa_id" class="mt-1 block w-full rounded-lg border border-slate-300 px-2 py-1.5">
                                            <option value="">--</option>
                                            @foreach ($empresasCurso as $id => $nombreEmpresa)
                                                <option value="{{ $id }}">{{ $nombreEmpresa }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                @elseif ($empresasCurso->count() === 1)
                                    <p class="self-end pb-2 text-xs text-slate-500">Se cobra a {{ $empresasCurso->first() }}</p>
                                @endif
                            </div>
                        </div>
                    </template>

                    <script>
                        (() => {
                            const lineas = @json($opcionesLinea);
                            const caja = document.getElementById('incidencias');
                            const plantilla = document.getElementById('plantilla-incidencia');
                            let n = 0;
                            document.querySelectorAll('#form-devolucion input[data-fuera]').forEach((input) =>
                                input.addEventListener('input', () => input.dataset.editado = '1'));

                            // Lo perdido no vuelve: se descuenta de "¿cuántos vuelven?"
                            const recalcular = () => {
                                document.querySelectorAll('#form-devolucion input[data-fuera]').forEach((input) => {
                                    let perdidas = 0;
                                    caja.querySelectorAll('.incidencia').forEach((fila) => {
                                        if (fila.querySelector('[data-campo=tipo]').value === 'PERDIDO'
                                            && fila.querySelector('[data-campo=peticion_producto_id]').value === input.dataset.linea) {
                                            const conSerie = fila.querySelector('.campo-unidad').style.display !== 'none';
                                            perdidas += conSerie ? 1 : (parseInt(fila.querySelector('[data-campo=cantidad]').value, 10) || 0);
                                        }
                                    });
                                    const max = Math.max(0, parseInt(input.dataset.fuera, 10) - perdidas);
                                    input.max = max;
                                    if (! input.dataset.editado || (parseInt(input.value, 10) || 0) > max) {
                                        input.value = max;
                                    }
                                });
                            };

                            const ajustar = (fila) => {
                                const linea = lineas.find((l) => String(l.id) === fila.querySelector('[data-campo=peticion_producto_id]').value);
                                const conSerie = linea && linea.unidades.length > 0;
                                const selUnidad = fila.querySelector('[data-campo=articulo_serie_id]');
                                selUnidad.innerHTML = conSerie ? linea.unidades.map((u) => `<option value="${u.id}">${u.ns}</option>`).join('') : '';
                                selUnidad.disabled = ! conSerie;
                                fila.querySelector('.campo-unidad').style.display = conSerie ? '' : 'none';
                                fila.querySelector('.campo-cantidad').style.display = conSerie ? 'none' : '';
                                fila.querySelector('[data-campo=cantidad]').disabled = conSerie;
                                const perdido = fila.querySelector('[data-campo=tipo]').value === 'PERDIDO';
                                fila.querySelector('.campo-baja').style.display = perdido ? 'none' : '';
                                recalcular();
                            };

                            document.getElementById('anadir-incidencia').addEventListener('click', () => {
                                const fila = plantilla.content.firstElementChild.cloneNode(true);
                                fila.querySelectorAll('[data-campo]').forEach((el) => el.name = `incidencias[${n}][${el.dataset.campo}]`);
                                fila.querySelector('[data-campo=peticion_producto_id]').innerHTML =
                                    lineas.map((l) => `<option value="${l.id}">${l.nombre} (fuera ${l.fuera})</option>`).join('');
                                fila.addEventListener('change', () => ajustar(fila));
                                fila.addEventListener('input', recalcular);
                                fila.querySelector('.quitar').addEventListener('click', () => { fila.remove(); recalcular(); });
                                caja.appendChild(fila);
                                ajustar(fila);
                                n++;
                            });
                        })();
                    </script>
                </x-interfaz.panel.tarjeta>
            @endif

            @if (! $puedeServir && ! $puedeDevolver)
                <x-interfaz.panel.tarjeta titulo="Sin acciones pendientes">
                    <p class="text-sm text-slate-600">{{ $traspaso ? 'El traspaso está completado.' : 'No queda nada por servir ni por devolver.' }}</p>
                </x-interfaz.panel.tarjeta>
            @endif
        </div>
    </div>

</x-interfaz.layout.app>
