{{-- Empresas del curso: precio pactado (coste), RLT y encomienda --}}
@php
    $euros = fn($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $campo = 'w-full rounded-lg border border-stone-300 px-2 py-1.5 text-sm';
    $totalCurso = $empresasCurso->sum(fn($f) => $f['coste']?->total ?? 0);
    $bonificableCurso = $empresasCurso->sum(fn($f) => $f['calculo']['bonificable'] ?? 0);
    $cerrado = (bool) $curso->cerrado_at;
    $puedeEditar = $puedeEditarEmpresas && !$bloqueado;
    $motivoBloqueo = $bloqueado ? mb_strtolower($curso->estado()->texto()) : null;
@endphp

<x-interfaz.panel.tarjeta titulo="Empresas del curso">
    <p class="mb-4 text-sm text-slate-500">
        {{ $empresasCurso->count() }} {{ $empresasCurso->count() === 1 ? 'empresa' : 'empresas' }} · total
        {{ $euros($totalCurso) }}
        · {{ $cerrado ? 'bonificación fijada' : 'bonificable estimado' }} {{ $euros($bonificableCurso) }}.
        Las empresas de los alumnos se añaden solas al matricularlos.
    </p>

    @forelse ($empresasCurso as $f)
        @php
            $e = $f['empresa'];
            $c = $f['coste'];
            $r = $f['rlt'];
            $rltSi = old('empresa_rlt') == $e->id ? old('informe_rlt') : $r?->informe_rlt?->value ?? '';
        @endphp
        <article class="mb-4 rounded-lg border border-stone-200 p-4">
            <header class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <a href="{{ route('empresa.visualizar', $e->id) }}"
                        class="font-semibold text-slate-900 hover:underline">{{ $e->nombre }}</a>
                    <span class="text-xs text-slate-500">· {{ $f['alumnos'] }}
                        {{ $f['alumnos'] === 1 ? 'alumno' : 'alumnos' }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($e->tieneEncomienda())
                        <x-interfaz.panel.etiqueta color="verde">Encomienda</x-interfaz.panel.etiqueta>
                    @else
                        <x-interfaz.panel.etiqueta color="rojo">Sin encomienda</x-interfaz.panel.etiqueta>
                    @endif
                    @if (!$r)
                        <x-interfaz.panel.etiqueta color="ambar">RLT sin indicar</x-interfaz.panel.etiqueta>
                    @elseif ($r->informe_rlt?->value === 'NO')
                        <x-interfaz.panel.etiqueta color="gris">Sin RLT</x-interfaz.panel.etiqueta>
                    @elseif ($r->valor_informe?->value === 'F')
                        <x-interfaz.panel.etiqueta color="verde">RLT favorable</x-interfaz.panel.etiqueta>
                    @else
                        <x-interfaz.panel.etiqueta :color="$r->resuelto_15?->value === 'SI' ? 'azul' : 'rojo'">RLT
                            desfavorable{{ $r->resuelto_15?->value === 'SI' ? ' · resuelta' : '' }}</x-interfaz.panel.etiqueta>
                    @endif
                    @if ($puedeEditar && !$cerrado)
                        <form method="POST" action="{{ route('curso.empresa.quitar', [$curso, $e]) }}"
                            onsubmit="return confirm('¿Quitar {{ $e->nombre }} del curso?')">
                            @csrf @method('DELETE')
                            <button class="text-xs font-semibold text-red-700 hover:underline">Quitar</button>
                        </form>
                    @endif
                </div>
            </header>

            @if ($puedeEditarEmpresas && !$cerrado)
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <form method="POST" action="{{ route('curso.empresa.precio', [$curso, $e]) }}"
                        class="rounded-lg bg-stone-50 p-3">
                        @csrf @method('PUT')
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Precio ·
                            {{ $euros($c?->total ?? 0) }}</p>
                        <div class="grid grid-cols-2 gap-2 text-xs sm:grid-cols-4">
                            @foreach (['directos' => 'Directos', 'indirectos' => 'Indirectos', 'organizacion' => 'Organización', 'salariales' => 'Salariales'] as $k => $t)
                                <label>{{ $t }}
                                    <input type="number" step="0.01" min="0" name="{{ $k }}"
                                        value="{{ (float) ($c?->$k ?? 0) }}" class="{{ $campo }}">
                                </label>
                            @endforeach
                        </div>
                        <button
                            class="mt-2 rounded-lg bg-marca-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-marca-900">Guardar
                            precio</button>
                    </form>

                    <form method="POST" action="{{ route('curso.empresa.rlt', [$curso, $e]) }}"
                        class="rounded-lg bg-stone-50 p-3" data-rlt>
                        @csrf @method('PUT')
                        <input type="hidden" name="empresa_rlt" value="{{ $e->id }}">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Representación
                            legal de los trabajadores</p>
                        <div class="grid grid-cols-2 gap-2 text-xs sm:grid-cols-4">
                            <label>¿Tiene RLT?
                                <select name="informe_rlt" class="{{ $campo }}" data-rlt-tiene>
                                    <option value="">—</option>
                                    <option value="SI" @selected($rltSi === 'SI')>Sí, informada</option>
                                    <option value="NO" @selected($rltSi === 'NO')>No tiene</option>
                                </select>
                            </label>
                            <label data-rlt-si>Informe
                                <select name="valor_informe" class="{{ $campo }}" data-rlt-valor>
                                    <option value="">—</option>
                                    <option value="F" @selected($r?->valor_informe?->value === 'F')>Favorable</option>
                                    <option value="D" @selected($r?->valor_informe?->value === 'D')>Desfavorable</option>
                                </select>
                            </label>
                            <label data-rlt-d>Discrepancia
                                <input type="date" name="fecha_dis"
                                    value="{{ $r?->fecha_dis ? \Illuminate\Support\Carbon::parse($r->fecha_dis)->format('Y-m-d') : '' }}"
                                    class="{{ $campo }}">
                            </label>
                            <label data-rlt-d>¿Resuelta en 15 días?
                                <select name="resuelto_15" class="{{ $campo }}">
                                    <option value="">—</option>
                                    <option value="SI" @selected($r?->resuelto_15?->value === 'SI')>Sí</option>
                                    <option value="NO" @selected($r?->resuelto_15?->value === 'NO')>No</option>
                                </select>
                            </label>
                        </div>
                        <button
                            class="mt-2 rounded-lg bg-marca-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-marca-900">Guardar
                            RLT</button>
                    </form>
                </div>
            @else
                <p class="text-sm text-slate-600">
                    Precio: {{ $euros($c?->total ?? 0) }}
                    @if ($motivoBloqueo)
                        <span class="text-xs text-slate-500">· curso {{ $motivoBloqueo }}: no se puede modificar</span>
                    @elseif ($cerrado && $puedeEditarEmpresas)
                        <span class="text-xs text-slate-500">· grupo cerrado: reábrelo para cambiar el precio o la
                            RLT</span>
                    @endif
                </p>
            @endif

            @include('curso.partials.empresas-bonificacion', [
                'calculo' => $f['calculo'],
                'cerrado' => $cerrado,
            ])
        </article>
    @empty
        <p class="mb-4 text-sm text-slate-500">Todavía no hay empresas en el curso.</p>
    @endforelse

    @if ($puedeEditar)
        <div class="grid grid-cols-1 gap-4 border-t border-stone-200 pt-4 md:grid-cols-2">
            
            <form method="POST" action="{{ route('curso.empresa.agregar', $curso) }}" class="flex items-end gap-2">
                @csrf
                <label class="flex-1 text-xs text-slate-600">Desde un presupuesto aceptado
                    <select name="presupuesto_id" class="{{ $campo }}" required>
                        <option value="">
                            {{ $presupuestosLibres->isEmpty() ? 'No hay presupuestos aceptados de esta formación' : '-- Elige --' }}
                        </option>
                        @foreach ($presupuestosLibres as $id => $texto)
                            <option value="{{ $id }}">{{ $texto }}</option>
                        @endforeach
                    </select>
                </label>
                <button
                    class="rounded-lg bg-marca-800 px-3 py-2 text-xs font-semibold text-white hover:bg-marca-900">Añadir</button>
            </form>
            <form method="POST" action="{{ route('curso.empresa.agregar', $curso) }}" class="flex items-end gap-2">
                @csrf
                <label class="flex-1 text-xs text-slate-600">Otra empresa cliente
                    <select name="empresa_id" class="{{ $campo }}" required>
                        <option value="">-- Elige --</option>
                        @foreach ($opcionesEmpresas as $id => $texto)
                            <option value="{{ $id }}">{{ $texto }}</option>
                        @endforeach
                    </select>
                </label>
                <button
                    class="rounded-lg border border-stone-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-stone-50">Añadir</button>
            </form>
        </div>
    @endif
</x-interfaz.panel.tarjeta>

<script>
    // Muestra solo los campos de la RLT que tocan
    document.querySelectorAll('[data-rlt]').forEach(form => {
        const tiene = form.querySelector('[data-rlt-tiene]');
        const valor = form.querySelector('[data-rlt-valor]');
        const pintar = () => {
            form.querySelectorAll('[data-rlt-si]').forEach(e => e.style.display = tiene.value === 'SI' ?
                '' : 'none');
            form.querySelectorAll('[data-rlt-d]').forEach(e => e.style.display = tiene.value === 'SI' &&
                valor.value === 'D' ? '' : 'none');
        };
        tiene.addEventListener('change', pintar);
        valor.addEventListener('change', pintar);
        pintar();
    });
</script>
