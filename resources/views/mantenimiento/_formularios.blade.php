{{-- Formularios de mantenimiento de una unidad. Variables: $u (ArticuloSerie), $tipos, $proveedores, $accion: abrir|terminar --}}
@php $clase = 'mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm'; @endphp

@if ($accion === 'abrir')
    <details class="text-left">
        <summary class="inline-flex cursor-pointer items-center rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-marca-900 hover:bg-stone-50">
            A mantenimiento
        </summary>
        <form method="POST" action="{{ route('mantenimiento.abrir', $u->id) }}" class="mt-2 grid w-72 gap-2 rounded-lg border border-stone-200 bg-stone-50 p-3 text-xs text-slate-600">
            @csrf
            <label>Qué se hace
                <select name="tipo" class="{{ $clase }}">
                    @foreach ($tipos as $valor => $texto)
                        <option value="{{ $valor }}">{{ $texto }}</option>
                    @endforeach
                </select>
            </label>
            <label>Descripción
                <input type="text" name="descripcion" maxlength="300" placeholder="Opcional" class="{{ $clase }}">
            </label>
            <label>Vuelve previsiblemente el
                <input type="date" name="fecha_prevista" min="{{ today()->toDateString() }}" class="{{ $clase }}">
            </label>
            @if ($proveedores->isNotEmpty())
                <label>Taller externo
                    <select name="proveedor_id" class="{{ $clase }}">
                        <option value="">En casa</option>
                        @foreach ($proveedores as $id => $nombreProveedor)
                            <option value="{{ $id }}">{{ $nombreProveedor }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <button type="submit" class="rounded-lg bg-marca-900 px-3 py-1.5 font-semibold text-white hover:bg-marca-800">Enviar a mantenimiento</button>
        </form>
    </details>
@else
    <details class="text-left">
        <summary class="inline-flex cursor-pointer items-center rounded-lg bg-marca-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-marca-800">
            Terminar
        </summary>
        <form method="POST" action="{{ route('mantenimiento.terminar', $u->id) }}" class="mt-2 grid w-72 gap-2 rounded-lg border border-stone-200 bg-stone-50 p-3 text-xs text-slate-600">
            @csrf
            <label>Resultado
                <input type="text" name="resultado" maxlength="300" placeholder="Qué se ha hecho" class="{{ $clase }}">
            </label>
            <label>Coste (€)
                <input type="number" name="coste" min="0" step="0.01" placeholder="0,00" class="{{ $clase }}">
            </label>
            <button type="submit" class="rounded-lg bg-marca-900 px-3 py-1.5 font-semibold text-white hover:bg-marca-800">Vuelve a estar disponible</button>
            @if ($u->almacen_id)
                <a href="{{ route('inventario.ajuste', ['id' => $u->almacen_id, 'articulo_id' => $u->articulo_id, 'operacion' => 'baja']) }}" class="text-center text-red-700 hover:underline">
                    No tiene arreglo: dar de baja
                </a>
            @endif
        </form>
    </details>
@endif
