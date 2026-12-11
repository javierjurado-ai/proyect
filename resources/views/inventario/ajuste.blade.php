@php
    $conSerie = $articulo?->controla_serie?->value === 'SI';
    $operacion = old('operacion', request('operacion', 'restar'));
    $textoEstado = ['DISPONIBLE' => 'disponible', 'EN_REPARACION' => 'en reparación'];
@endphp

<x-interfaz.layout.app titulo="Ajuste o baja" :rol="$rol" :usuario="$nombre">

    <a href="{{ route('almacen.indice', ['almacen_id' => $almacen->id]) }}" class="mb-4 inline-block text-sm font-semibold text-marca-900 hover:underline">← {{ $almacen->nombre }}</a>

    <x-interfaz.panel.cabecera titulo="Ajuste o baja"
        :subtitulo="'Corrige el stock de ' . $almacen->nombre . ' cuando no coincide con lo que hay, o da de baja lo que ya no sirve'" />

    <x-interfaz.panel.avisos />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-interfaz.panel.tarjeta titulo="1. Artículo">
                <form method="GET" action="{{ route('inventario.ajuste', $almacen->id) }}" class="flex flex-wrap items-end gap-3">
                    <div class="min-w-64 flex-1">
                        <label for="articulo_id" class="mb-1 block text-sm font-medium text-slate-700">Artículo</label>
                        <select id="articulo_id" name="articulo_id" onchange="this.form.submit()" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                            <option value="">-- Elige un artículo --</option>
                            @foreach ($articulos as $a)
                                <option value="{{ $a->id }}" @selected($articulo?->id === $a->id)>{{ $a->nombre }} ({{ $a->codigo }})</option>
                            @endforeach
                        </select>
                    </div>
                    <noscript><button class="rounded-lg border border-stone-300 px-4 py-2 text-sm font-semibold">Elegir</button></noscript>
                </form>
                @if ($articulo)
                    <p class="mt-3 text-sm text-slate-600">
                        En {{ $almacen->nombre }} constan <strong>{{ $enAlmacen }}</strong>{{ $conSerie ? ' (' . $unidades->count() . ' unidades con nº de serie aquí)' : '' }}.
                    </p>
                @endif
            </x-interfaz.panel.tarjeta>

            @if ($articulo)
                <x-interfaz.panel.tarjeta titulo="2. Qué pasa" class="mt-6">
                    <form method="POST" action="{{ route('inventario.ajuste.guardar', $almacen->id) }}" class="flex flex-col gap-5" id="form-ajuste">
                        @csrf
                        <input type="hidden" name="articulo_id" value="{{ $articulo->id }}">

                        <fieldset class="grid gap-2 sm:grid-cols-3">
                            <legend class="mb-2 text-sm font-medium text-slate-700">Operación</legend>
                            @foreach (['sumar' => ['Sumar', 'Hay más de lo que consta'], 'restar' => ['Restar', 'Hay menos: no se encuentra'], 'baja' => ['Dar de baja', 'Existe, pero ya no sirve']] as $valor => [$titulo, $ayuda])
                                <label class="flex cursor-pointer gap-2 rounded-lg border border-stone-300 p-3 has-[:checked]:border-marca-800 has-[:checked]:bg-marca-50">
                                    <input type="radio" name="operacion" value="{{ $valor }}" @checked($operacion === $valor) class="mt-1">
                                    <span><strong class="block text-sm">{{ $titulo }}</strong><span class="text-xs text-slate-500">{{ $ayuda }}</span></span>
                                </label>
                            @endforeach
                        </fieldset>

                        @if ($conSerie)
                            {{-- Restar o dar de baja: qué unidades --}}
                            <div data-para="restar baja">
                                <p class="mb-2 text-sm font-medium text-slate-700">Unidades</p>
                                @forelse ($unidades as $u)
                                    <label class="mr-4 inline-flex items-center gap-2 py-1 text-sm">
                                        <input type="checkbox" name="serie_ids[]" value="{{ $u->id }}" @checked(in_array($u->id, old('serie_ids', [])))>
                                        <span class="font-mono">{{ $u->numero_serie }}</span>
                                        <span class="text-xs text-slate-500">{{ $textoEstado[$u->estado->value] ?? '' }}</span>
                                    </label>
                                @empty
                                    <p class="text-sm text-slate-500">No hay unidades de este artículo en el almacén.</p>
                                @endforelse
                            </div>
                            {{-- Sumar: números nuevos o unidades que reaparecen --}}
                            <div data-para="sumar" class="flex flex-col gap-4">
                                <div>
                                    <label for="numeros_serie" class="mb-1 block text-sm font-medium text-slate-700">Nº de serie nuevos</label>
                                    <textarea id="numeros_serie" name="numeros_serie" rows="3" placeholder="Uno por línea o separados por comas"
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm">{{ old('numeros_serie') }}</textarea>
                                </div>
                                @if ($deBaja->isNotEmpty())
                                    <div>
                                        <p class="mb-1 text-sm font-medium text-slate-700">Unidades dadas de baja que han aparecido</p>
                                        @foreach ($deBaja as $u)
                                            <label class="mr-4 inline-flex items-center gap-2 py-1 text-sm">
                                                <input type="checkbox" name="recuperar_ids[]" value="{{ $u->id }}" @checked(in_array($u->id, old('recuperar_ids', [])))>
                                                <span class="font-mono">{{ $u->numero_serie }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @else
                            <x-formulario.entrada name="cantidad" label="Cantidad *" type="number" min="1" :value="old('cantidad', 1)" />
                        @endif

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="motivo" class="mb-1 block text-sm font-medium text-slate-700">Motivo *</label>
                                <select id="motivo" name="motivo" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2"></select>
                            </div>
                            <x-formulario.entrada name="observaciones" label="Observaciones" maxlength="140" placeholder="Opcional" />
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="rounded-lg bg-marca-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-marca-900">Guardar</button>
                        </div>
                    </form>
                </x-interfaz.panel.tarjeta>
            @endif
        </div>

        <x-interfaz.panel.tarjeta titulo="¿Cuál uso?">
            <ul class="flex flex-col gap-3 text-sm text-slate-600">
                <li><strong class="text-slate-800">Sumar:</strong> aparece material que no constaba. Si es un equipo que se dio por perdido, márcalo en "dadas de baja que han aparecido".</li>
                <li><strong class="text-slate-800">Restar:</strong> el stock dice que hay y no está. Es una corrección del inventario.</li>
                <li><strong class="text-slate-800">Dar de baja:</strong> está, pero roto sin arreglo, obsoleto o caducado. Sale del inventario.</li>
                <li>Para revisar todo el almacén de una vez, usa el <a href="{{ route('inventario.recuento', $almacen->id) }}" class="font-semibold text-marca-900 hover:underline">recuento</a>.</li>
            </ul>
        </x-interfaz.panel.tarjeta>
    </div>

    @if ($articulo)
        <script>
            (() => {
                const motivos = @json($motivos);
                const anterior = @json(old('motivo'));
                const form = document.getElementById('form-ajuste');
                const select = document.getElementById('motivo');

                const actualizar = () => {
                    const op = form.querySelector('[name=operacion]:checked').value;
                    select.innerHTML = motivos[op].map((m) => `<option ${m === anterior ? 'selected' : ''}>${m}</option>`).join('');
                    form.querySelectorAll('[data-para]').forEach((bloque) => {
                        const visible = bloque.dataset.para.split(' ').includes(op);
                        bloque.style.display = visible ? '' : 'none';
                        bloque.querySelectorAll('input, textarea').forEach((el) => el.disabled = ! visible);
                    });
                };
                form.querySelectorAll('[name=operacion]').forEach((r) => r.addEventListener('change', actualizar));
                actualizar();
            })();
        </script>
    @endif
</x-interfaz.layout.app>
