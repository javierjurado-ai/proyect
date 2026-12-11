@php
    $textoEstado = ['DISPONIBLE' => '', 'EN_REPARACION' => 'en reparación'];
@endphp

<x-interfaz.layout.app titulo="Recuento" :rol="$rol" :usuario="$nombre">

    <a href="{{ route('almacen.indice', ['almacen_id' => $almacen->id]) }}" class="mb-4 inline-block text-sm font-semibold text-marca-900 hover:underline">← {{ $almacen->nombre }}</a>

    <x-interfaz.panel.cabecera :titulo="'Recuento · ' . $almacen->nombre"
        subtitulo="Cuenta lo que hay de verdad. Al guardar se ajustan solas las diferencias con lo que dice el sistema." />

    <x-interfaz.panel.avisos />

    <form method="POST" action="{{ route('inventario.recuento.guardar', $almacen->id) }}" class="flex flex-col gap-6" id="form-recuento">
        @csrf

        <x-interfaz.panel.tarjeta titulo="Material sin nº de serie">
            <p class="mb-3 text-sm text-slate-600">Escribe lo que has contado. Deja en blanco lo que no hayas contado y no se tocará.</p>
            <x-tabla.tabla :columnas="['Artículo', ['Sistema', 'right'], ['Contado', 'right'], ['Diferencia', 'right']]" vacio="No hay artículos sin nº de serie.">
                @foreach ($sinSerie as $f)
                    @php $a = $f['articulo']; @endphp
                    <tr>
                        <td class="px-4 py-2">
                            <span class="font-semibold">{{ $a->nombre }}</span>
                            <span class="block font-mono text-xs text-slate-500">{{ $a->codigo }}</span>
                        </td>
                        <td class="px-4 py-2 text-right">{{ $f['cantidad'] }}</td>
                        <td class="px-4 py-2 text-right">
                            <input type="hidden" name="sistema[{{ $a->id }}]" value="{{ $f['cantidad'] }}">
                            <input type="number" min="0" name="contado[{{ $a->id }}]" value="{{ old('contado.' . $a->id) }}" data-sistema="{{ $f['cantidad'] }}"
                                class="w-24 rounded-lg border border-slate-300 px-2 py-1 text-right" aria-label="Contado de {{ $a->nombre }}">
                        </td>
                        <td class="diferencia px-4 py-2 text-right font-semibold text-slate-400">—</td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
        </x-interfaz.panel.tarjeta>

        <x-interfaz.panel.tarjeta titulo="Equipos con nº de serie">
            <p class="mb-3 text-sm text-slate-600">Desmarca los que no encuentres: se restarán y pasarán a baja. Los que aparezcan sin constar se suman desde "Ajuste o baja".</p>
            @forelse ($conSerie as $g)
                <div class="border-t border-stone-200 py-3 first:border-t-0">
                    <p class="mb-1 text-sm font-semibold">{{ $g['articulo']->nombre }} <span class="font-normal text-slate-500">· constan {{ $g['unidades']->count() }}</span></p>
                    @foreach ($g['unidades'] as $u)
                        <input type="hidden" name="unidades[]" value="{{ $u->id }}">
                        <label class="mr-4 inline-flex items-center gap-2 py-1 text-sm">
                            <input type="checkbox" name="estan[]" value="{{ $u->id }}" @checked(! old('_token') || in_array($u->id, old('estan', [])))>
                            <span class="font-mono">{{ $u->numero_serie }}</span>
                            @if ($textoEstado[$u->estado->value] ?? '')<span class="text-xs text-slate-500">{{ $textoEstado[$u->estado->value] }}</span>@endif
                        </label>
                    @endforeach
                </div>
            @empty
                <p class="text-sm text-slate-500">No hay equipos con nº de serie en este almacén.</p>
            @endforelse
        </x-interfaz.panel.tarjeta>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <x-formulario.entrada name="observaciones" label="Observaciones" maxlength="120" placeholder="Opcional: quién ha contado, incidencias..." contenedor="min-w-80 flex-1" />
            <p id="resumen" class="text-sm text-slate-600"></p>
            <button type="submit" class="rounded-lg bg-marca-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-marca-900">Guardar recuento</button>
        </div>
    </form>

    <script>
        (() => {
            const form = document.getElementById('form-recuento');
            const calcular = () => {
                let cambios = 0;
                form.querySelectorAll('input[data-sistema]').forEach((input) => {
                    const celda = input.closest('tr').querySelector('.diferencia');
                    if (input.value === '') { celda.textContent = '—'; celda.className = 'diferencia px-4 py-2 text-right font-semibold text-slate-400'; return; }
                    const dif = parseInt(input.value, 10) - parseInt(input.dataset.sistema, 10);
                    if (dif !== 0) cambios++;
                    celda.textContent = dif > 0 ? '+' + dif : dif;
                    celda.className = 'diferencia px-4 py-2 text-right font-semibold ' + (dif === 0 ? 'text-emerald-700' : 'text-red-700');
                });
                const faltan = form.querySelectorAll('input[name="estan[]"]:not(:checked)').length;
                document.getElementById('resumen').textContent =
                    (cambios ? cambios + (cambios === 1 ? ' artículo con diferencias' : ' artículos con diferencias') : 'Sin diferencias en lo contado')
                    + (faltan ? ' · ' + faltan + (faltan === 1 ? ' equipo no encontrado' : ' equipos no encontrados') : '');
            };
            form.addEventListener('input', calcular);
            form.addEventListener('change', calcular);
            form.addEventListener('submit', (e) => {
                const faltan = form.querySelectorAll('input[name="estan[]"]:not(:checked)').length;
                if (faltan && ! confirm(faltan + (faltan === 1 ? ' equipo se dará de baja' : ' equipos se darán de baja') + ' por no encontrarse. ¿Seguro?')) e.preventDefault();
            });
            calcular();
        })();
    </script>
</x-interfaz.layout.app>
