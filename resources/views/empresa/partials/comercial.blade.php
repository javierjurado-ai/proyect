{{-- Pestaña comercial de la ficha de empresa (cliente) --}}
@php
    $campo = 'w-full rounded-lg border border-stone-300 px-3 py-2 text-sm';
    $boton = 'rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900';
    $cred = $comercial['credito'];
    $fac = $comercial['facturacion'];
    $pendientes = $empresa->accionesComerciales->filter->pendiente();
@endphp

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <x-interfaz.panel.metrica titulo="Comercial"
        :valor="$empresa->comercial
            ? trim($empresa->comercial->nombre . ' ' . $empresa->comercial->primer_apellido)
            : 'Sin asignar'"
        :detalle="$empresa->comercial ? 'Comercial asignado a esta empresa' : 'Puedes asignarlo en Datos comerciales'" />

    <x-interfaz.panel.metrica titulo="Crédito disponible {{ today()->year }}"
        :valor="$cred['registrado'] ? $euros(max(0, $cred['disponible'])) : 'Sin registrar'"
            :detalle="! $cred['registrado'] ? 'Pídele el dato de FUNDAE'
            : ($cred['grupo']
                ? 'Compartido con ' . $cred['grupo']['nombre'] . ' (' . $euros($cred['grupo']['total']) . ')' . ($cred['grupo']['limitado_por'] === 'cotizacion' ? ' · tope por su cotización de FP' : '')
                : 'de ' . $euros($cred['total']) . ' · ' . $euros($cred['comprometido']) . ' comprometido')"
        :tono="$cred['registrado'] && $cred['disponible'] > 0 ? 'ok' : 'aviso'" />
    <x-interfaz.panel.metrica titulo="Facturado" :valor="$euros($fac->facturado)" />
    <x-interfaz.panel.metrica titulo="Pendiente de cobro" :valor="$euros($fac->pendiente)" :tono="$fac->pendiente > 0 ? 'aviso' : 'normal'" />
</div>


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
                                <form method="POST" action="{{ route('empresa.contacto.actualizarContacto', [$empresa, $c]) }}" class="mt-2 grid grid-cols-2 gap-2">
                                    @csrf @method('PUT')
                                    <input name="nombre" value="{{ $c->nombre }}" required maxlength="100" class="{{ $campo }}">
                                    <input name="cargo" value="{{ $c->cargo }}" maxlength="80" placeholder="Cargo" class="{{ $campo }}">
                                    <input name="telefono" value="{{ $c->telefono }}" maxlength="20" placeholder="Teléfono" class="{{ $campo }}">
                                    <input name="email" type="email" value="{{ $c->email }}" maxlength="100" placeholder="Correo" class="{{ $campo }}">
                                    <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="principal" value="1" @checked($c->principal)> Principal</label>
                                    <button class="{{ $boton }}">Guardar</button>
                                </form>
                                <form method="POST" action="{{ route('empresa.contacto.eliminarContacto', [$empresa, $c]) }}" onsubmit="return confirm('¿Borrar este contacto?')" class="mt-1 text-right">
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
                <form method="POST" action="{{ route('empresa.contacto.guardarContacto', $empresa) }}" class="grid grid-cols-2 gap-2 rounded-lg bg-stone-50 p-3">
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
        <x-interfaz.panel.tarjeta titulo="Presupuestos" :enlace="route('presupuesto.crearFormulario', ['empresa_id' => $empresa->id])" textoEnlace="Nuevo presupuesto">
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
