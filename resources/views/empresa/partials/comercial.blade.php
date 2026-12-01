{{-- Pestaña comercial de la ficha de empresa (cliente) --}}
@php
    $campo = 'w-full rounded-lg border border-stone-300 px-3 py-2 text-sm';
    $boton = 'rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900';
    $cred = $comercial['credito'];
    $fac = $comercial['facturacion'];
    $pendientes = $empresa->accionesComerciales->filter->pendiente();
@endphp

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <x-interfaz.panel.metrica titulo="Estado" :valor="$empresa->estado_comercial?->texto() ?? 'Sin indicar'"
        :detalle="$empresa->comercial ? 'Lleva: ' . trim($empresa->comercial->nombre . ' ' . $empresa->comercial->primer_apellido) : 'Sin comercial asignado'" />
    <x-interfaz.panel.metrica titulo="Crédito disponible {{ today()->year }}"
        :valor="$cred['registrado'] ? $euros(max(0, $cred['disponible'])) : 'Sin registrar'"
        :detalle="$cred['registrado'] ? 'de ' . $euros($cred['total']) . ' · ' . $euros($cred['comprometido']) . ' comprometido' : 'Pídele el dato de FUNDAE'"
        :tono="$cred['registrado'] && $cred['disponible'] > 0 ? 'ok' : 'aviso'" />
    <x-interfaz.panel.metrica titulo="Facturado" :valor="$euros($fac->facturado)" />
    <x-interfaz.panel.metrica titulo="Pendiente de cobro" :valor="$euros($fac->pendiente)" :tono="$fac->pendiente > 0 ? 'aviso' : 'normal'" />
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">

    {{-- Seguimiento --}}
    <x-interfaz.panel.tarjeta titulo="Seguimiento">
        @foreach ($pendientes as $a)
            <div class="mb-3 flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm {{ $a->proxima_fecha->lt(today()) ? 'border-red-200 bg-red-50' : 'border-amber-200 bg-amber-50' }}">
                <span><strong>{{ $a->proxima_fecha->format('d/m/Y') }}</strong> · {{ $a->proxima_accion }}</span>
                @if ($puedeEditarComercial)
                    <form method="POST" action="{{ route('comercial.accion.hecha', $a) }}">@csrf @method('PATCH')
                        <button class="text-xs font-semibold text-marca-800 hover:underline">Hecha</button>
                    </form>
                @endif
            </div>
        @endforeach

        @if ($puedeEditarComercial)
            <form method="POST" action="{{ route('empresa.accion.store', $empresa) }}" class="mb-5 space-y-2 rounded-lg bg-stone-50 p-3">
                @csrf
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <select name="tipo" class="{{ $campo }}">
                        @foreach ($comercial['tipos'] as $v => $t)<option value="{{ $v }}" @selected(old('tipo') === $v)>{{ $t }}</option>@endforeach
                    </select>
                    <input type="datetime-local" name="fecha" value="{{ old('fecha', now()->format('Y-m-d\TH:i')) }}" class="{{ $campo }}">
                    <select name="contacto_id" class="{{ $campo }}">
                        <option value="">Con…</option>
                        @foreach ($empresa->contactos as $c)<option value="{{ $c->id }}">{{ $c->nombre }}</option>@endforeach
                    </select>
                </div>
                <textarea name="resumen" rows="2" maxlength="500" required placeholder="Qué se habló" class="{{ $campo }}">{{ old('resumen') }}</textarea>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <input type="date" name="proxima_fecha" value="{{ old('proxima_fecha') }}" class="{{ $campo }}" title="Próxima acción">
                    <input name="proxima_accion" maxlength="200" value="{{ old('proxima_accion') }}" placeholder="Próxima acción (opcional)" class="{{ $campo }} sm:col-span-2">
                </div>
                <button class="{{ $boton }}">Apuntar</button>
            </form>
        @endif

        <ol class="space-y-3 text-sm">
            @forelse ($empresa->accionesComerciales as $a)
                <li class="border-l-2 border-marca-200 pl-3">
                    <p class="text-xs text-slate-500">
                        {{ $a->fecha->format('d/m/Y H:i') }} · {{ $a->tipo->texto() }}
                        {{ $a->contacto ? '· con ' . $a->contacto->nombre : '' }}
                        {{ $a->persona ? '· ' . $a->persona->nombre : '' }}
                    </p>
                    <p class="text-slate-800">{{ $a->resumen }}</p>
                    @if ($a->proxima_accion)
                        <p class="text-xs {{ $a->proxima_hecha_at ? 'text-slate-400 line-through' : 'text-amber-700' }}">→ {{ $a->proxima_fecha?->format('d/m/Y') }}: {{ $a->proxima_accion }}</p>
                    @endif
                </li>
            @empty
                <li class="text-slate-500">Todavía no hay llamadas ni visitas apuntadas.</li>
            @endforelse
        </ol>
    </x-interfaz.panel.tarjeta>

    <div class="space-y-6">
        {{-- Contactos --}}
        <x-interfaz.panel.tarjeta titulo="Contactos">
            <ul class="mb-4 divide-y divide-stone-100 text-sm">
                @forelse ($empresa->contactos as $c)
                    <li class="py-2">
                        <details>
                            <summary class="flex cursor-pointer items-center justify-between gap-2">
                                <span>
                                    <strong>{{ $c->nombre }}</strong>{{ $c->cargo ? ' · ' . $c->cargo : '' }}
                                    @if ($c->principal)<x-interfaz.panel.etiqueta color="azul">Principal</x-interfaz.panel.etiqueta>@endif
                                    <span class="block text-xs text-slate-500">{{ collect([$c->telefono, $c->email])->filter()->implode(' · ') }}</span>
                                </span>
                                @if ($puedeEditarComercial)<span class="text-xs text-marca-800">Editar</span>@endif
                            </summary>
                            @if ($puedeEditarComercial)
                                <form method="POST" action="{{ route('empresa.contacto.update', [$empresa, $c]) }}" class="mt-2 grid grid-cols-2 gap-2">
                                    @csrf @method('PUT')
                                    <input name="nombre" value="{{ $c->nombre }}" required maxlength="100" class="{{ $campo }}">
                                    <input name="cargo" value="{{ $c->cargo }}" maxlength="80" placeholder="Cargo" class="{{ $campo }}">
                                    <input name="telefono" value="{{ $c->telefono }}" maxlength="20" placeholder="Teléfono" class="{{ $campo }}">
                                    <input name="email" type="email" value="{{ $c->email }}" maxlength="100" placeholder="Correo" class="{{ $campo }}">
                                    <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="principal" value="1" @checked($c->principal)> Principal</label>
                                    <button class="{{ $boton }}">Guardar</button>
                                </form>
                                <form method="POST" action="{{ route('empresa.contacto.destroy', [$empresa, $c]) }}" onsubmit="return confirm('¿Borrar este contacto?')" class="mt-1 text-right">
                                    @csrf @method('DELETE')
                                    <button class="text-xs font-semibold text-red-700 hover:underline">Borrar</button>
                                </form>
                            @endif
                        </details>
                    </li>
                @empty
                    <li class="py-2 text-slate-500">Sin contactos.</li>
                @endforelse
            </ul>
            @if ($puedeEditarComercial)
                <form method="POST" action="{{ route('empresa.contacto.store', $empresa) }}" class="grid grid-cols-2 gap-2 rounded-lg bg-stone-50 p-3">
                    @csrf
                    <input name="nombre" required maxlength="100" placeholder="Nombre *" class="{{ $campo }}">
                    <input name="cargo" maxlength="80" placeholder="Cargo" class="{{ $campo }}">
                    <input name="telefono" maxlength="20" placeholder="Teléfono" class="{{ $campo }}">
                    <input name="email" type="email" maxlength="100" placeholder="Correo" class="{{ $campo }}">
                    <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="principal" value="1" @checked($empresa->contactos->isEmpty())> Principal</label>
                    <button class="{{ $boton }}">Añadir contacto</button>
                </form>
            @endif
        </x-interfaz.panel.tarjeta>

        {{-- Encomienda --}}
        <x-interfaz.panel.tarjeta titulo="Contrato de encomienda">
            <p class="mb-3 text-sm">
                @if ($empresa->tieneEncomienda())
                    <x-interfaz.panel.etiqueta color="verde">Vigente</x-interfaz.panel.etiqueta> firmado el {{ $empresa->encomienda_fecha->format('d/m/Y') }}
                @elseif ($empresa->encomienda_fecha)
                    <x-interfaz.panel.etiqueta color="rojo">De baja</x-interfaz.panel.etiqueta> desde el {{ $empresa->encomienda_baja?->format('d/m/Y') }}
                @else
                    <x-interfaz.panel.etiqueta color="rojo">Sin firmar</x-interfaz.panel.etiqueta>
                @endif
                @if ($empresa->encomienda_documento)
                    · <a href="{{ route('empresa.encomienda.descargar', $empresa) }}" class="font-semibold text-marca-800 hover:underline">Descargar documento</a>
                @endif
            </p>
            @if ($puedeEditarComercial)
                <form method="POST" action="{{ route('empresa.encomienda', $empresa) }}" enctype="multipart/form-data" class="grid grid-cols-1 gap-2 rounded-lg bg-stone-50 p-3 sm:grid-cols-2">
                    @csrf
                    <label class="text-xs text-slate-600">Fecha de firma
                        <input type="date" name="encomienda_fecha" value="{{ $empresa->encomienda_fecha?->format('Y-m-d') }}" max="{{ today()->toDateString() }}" class="{{ $campo }}">
                    </label>
                    <label class="text-xs text-slate-600">Fecha de baja (si se rescinde)
                        <input type="date" name="encomienda_baja" value="{{ $empresa->encomienda_baja?->format('Y-m-d') }}" class="{{ $campo }}">
                    </label>
                    <label class="text-xs text-slate-600 sm:col-span-2">Documento firmado (PDF o imagen)
                        <input type="file" name="encomienda_documento" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm">
                    </label>
                    <div><button class="{{ $boton }}">Guardar</button></div>
                </form>
            @endif
        </x-interfaz.panel.tarjeta>

        {{-- Presupuestos --}}
        <x-interfaz.panel.tarjeta titulo="Presupuestos" :enlace="route('presupuesto.create', ['empresa_id' => $empresa->id])" textoEnlace="Nuevo presupuesto">
            <ul class="divide-y divide-stone-100 text-sm">
                @forelse ($comercial['presupuestos'] as $p)
                    <li class="flex items-center justify-between gap-2 py-2">
                        <a href="{{ route('presupuesto.ver', $p->id) }}" class="hover:underline">
                            <strong>{{ $p->numero }}</strong> · {{ $p->formacion?->nombre }}
                        </a>
                        <span class="flex items-center gap-2 whitespace-nowrap">
                            {{ $euros($p->importe_bonificado) }}
                            @if ($p->estaCaducado())
                                <x-interfaz.panel.etiqueta color="rojo">Caducado</x-interfaz.panel.etiqueta>
                            @elseif ($p->estado_presupuesto)
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $p->estado_presupuesto->chip() }}">{{ $p->estado_presupuesto->texto() }}</span>
                            @endif
                        </span>
                    </li>
                @empty
                    <li class="py-2 text-slate-500">Sin presupuestos.</li>
                @endforelse
            </ul>
        </x-interfaz.panel.tarjeta>
    </div>
</div>
