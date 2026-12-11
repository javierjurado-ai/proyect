@php
    $nombreCurso = ($curso->formacion?->nombre ?? 'Curso') . ' · ' . $curso->codigo_accion . '/' . $curso->codigo_grupo;
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $retornables = $articulos->filter(fn ($a) => $a->retornable?->value === 'SI');
    $fungibles = $articulos->reject(fn ($a) => $a->retornable?->value === 'SI');
    // Datos de cada artículo para el panel de información
    $info = $articulos->mapWithKeys(fn ($a) => [$a->id => [
        'retornable' => $a->retornable?->value === 'SI',
        'libres'     => $libres[$a->id] ?? 0,
        'alquiler'   => $a->precio_alquiler !== null && (float) $a->precio_alquiler > 0
            ? $euros($a->precio_alquiler) . ' ' . ($a->alquiler_por?->texto() ?? '') : null,
    ]]);
    $enCarrito = $carrito?->peticionProductos ?? collect();
@endphp

<x-interfaz.layout.app titulo="Añadir material" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Añadir material al carrito" :subtitulo="$nombreCurso">
        <x-slot:acciones>
            <a href="{{ route('curso.visualizar', $curso) }}"
                class="inline-flex items-center gap-1 rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">
                ← Volver al curso
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl border border-stone-200 bg-white p-6 lg:col-span-2">
            <form method="POST" action="{{ route('curso.logistica.crearPeticionLogistica', $curso) }}" class="flex flex-col gap-5" id="form-material">
                @csrf

                <div>
                    <label for="articulo_id" class="mb-1 block text-sm font-medium text-slate-700">Material *</label>
                    <select id="articulo_id" name="articulo_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                        <option value="">-- Elige del catálogo --</option>
                        <optgroup label="Se devuelve al acabar el curso">
                            @foreach ($retornables as $a)
                                <option value="{{ $a->id }}" @selected((string) old('articulo_id') === (string) $a->id)>{{ $a->nombre }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="Se lo quedan los alumnos">
                            @foreach ($fungibles as $a)
                                <option value="{{ $a->id }}" @selected((string) old('articulo_id') === (string) $a->id)>{{ $a->nombre }}</option>
                            @endforeach
                        </optgroup>
                        <option value="otro" @selected(old('producto') && ! old('articulo_id'))>Otro: no está en el catálogo</option>
                    </select>
                    <p id="info-articulo" class="mt-2 rounded-lg bg-stone-100 px-3 py-2 text-sm text-slate-700" style="display:none"></p>
                </div>

                <div id="campo-otro" style="display:none">
                    <x-formulario.entrada name="producto" label="¿Qué necesitas? *" maxlength="45" placeholder="Descríbelo: logística lo identificará" :value="old('producto')" />
                </div>

                <div class="grid gap-5 sm:grid-cols-3">
                    <x-formulario.entrada name="cantidad" label="Cantidad *" type="number" min="1" max="999" :value="old('cantidad', max(1, $curso->alumnos()->count()))" />
                    <x-formulario.entrada name="observaciones" label="Observaciones" maxlength="150" placeholder="Opcional" contenedor="sm:col-span-2" :value="old('observaciones')" />
                </div>

                <div class="flex justify-end gap-3">
                    <a href="{{ route('curso.visualizar', $curso) }}" class="rounded-lg px-5 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-100">Cancelar</a>
                    <button type="submit" class="rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">Añadir al carrito</button>
                </div>
            </form>
        </section>

        <aside class="flex flex-col gap-6">
            <section class="rounded-xl border border-stone-200 bg-white p-6 text-sm text-slate-600">
                <h2 class="mb-2 text-base font-semibold text-marca-950">Disponibilidad</h2>
                @if ($almacen)
                    <p>Calculada para <strong>{{ $almacen->nombre }}</strong> del {{ $desde->format('d/m/Y') }} al {{ $hasta->format('d/m/Y') }}, contando lo que han pedido otros cursos.</p>
                    <p class="mt-2">El almacén y las fechas se confirman al enviar el carrito.</p>
                @else
                    <p>No hay almacenes activos.</p>
                @endif
            </section>
            <section class="rounded-xl border border-stone-200 bg-white p-6 text-sm">
                <h2 class="mb-2 text-base font-semibold text-marca-950">En el carrito</h2>
                @forelse ($enCarrito as $l)
                    <p class="flex justify-between gap-2 py-0.5"><span>{{ $l->articulo?->nombre ?? $l->producto }}</span><strong>{{ $l->cantidad }}</strong></p>
                @empty
                    <p class="text-slate-500">Todavía nada.</p>
                @endforelse
            </section>
        </aside>
    </div>

    <script>
        (() => {
            const info = @json($info);
            const cantidad = document.getElementById('cantidad');
            const select = document.getElementById('articulo_id');
            const panel = document.getElementById('info-articulo');
            const otro = document.getElementById('campo-otro');

            const mostrar = () => {
                const v = select.value;
                otro.style.display = v === 'otro' ? '' : 'none';
                otro.querySelector('input').disabled = v !== 'otro';
                const a = info[v];
                if (! a) { panel.style.display = 'none'; return; }
                panel.style.display = '';
                const pide = parseInt(cantidad.value, 10) || 0;
                const libres = Math.max(0, a.libres);
                const llega = libres >= pide;
                panel.className = 'mt-2 rounded-lg px-3 py-2 text-sm ' + (llega ? 'bg-emerald-50 text-emerald-900' : 'bg-red-50 text-red-800');
                panel.textContent = (a.retornable
                        ? (a.libres < 0
                            ? 'Libres para las fechas del curso: 0 (ya están todos reservados por otros cursos).'
                            : `Libres para las fechas del curso: ${libres}.`)
                        : `En el almacén: ${libres}. Se lo quedan los alumnos.`)
                    + (llega ? '' : ' No llega para lo que pides: puedes pedirlo igual y logística lo gestionará.')
                    + (a.retornable && a.alquiler ? ` Alquiler: ${a.alquiler}.` : '');
            };

            // "Otro" no se envía como artículo
            document.getElementById('form-material').addEventListener('submit', () => {
                if (select.value === 'otro') select.disabled = true;
            });
            select.addEventListener('change', mostrar);
            cantidad.addEventListener('input', mostrar);
            mostrar();
        })();
    </script>
</x-interfaz.layout.app>
