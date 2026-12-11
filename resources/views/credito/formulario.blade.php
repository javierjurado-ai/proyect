@php
    $editando = isset($credito);
    $euros = fn($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $volver = route('credito.indice', ['anio' => $editando ? $credito->año : $anioPorDefecto ?? null]);
@endphp

<x-interfaz.layout.app :titulo="$editando ? 'Editar crédito' : 'Registrar crédito'" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera :titulo="$editando ? 'Editar crédito formativo' : 'Registrar crédito formativo'" subtitulo="Los campos marcados con * son obligatorios">
        <x-slot:acciones>
            <a href="{{ $volver }}"
                class="inline-flex items-center gap-1 rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">
                ← Volver a créditos
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            Revisa los campos marcados en rojo ({{ $errors->count() }}
            {{ $errors->count() === 1 ? 'error' : 'errores' }}).
        </div>
    @endif

    {{-- Al editar: lo que dicen los costes de los cursos de ese año --}}
    @if ($editando)
        <div
            class="mb-6 rounded-xl border px-5 py-4 text-sm {{ $fila->enCursos > $fila->total ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-marca-100 bg-marca-50 text-marca-900' }}">
            <p>
                En los cursos de <strong>{{ $credito->año }}</strong> hay <strong>{{ $euros($fila->enCursos) }}</strong>
                imputados a esta empresa ({{ $fila->numCursos }} {{ $fila->numCursos === 1 ? 'curso' : 'cursos' }},
                según sus costes).
                @if ($fila->enCursos > $fila->total)
                    Es más que su crédito total, así que una parte no se podrá bonificar.
                @endif
            </p>
            @if ($fila->enCursos > 0 && $fila->enCursos <= $fila->total && abs($fila->enCursos - $fila->consumido) > 0.005)
                <button type="button" id="usar-cursos" data-importe="{{ number_format($fila->enCursos, 2, '.', '') }}"
                    class="mt-3 inline-flex items-center rounded-lg border border-marca-700 bg-white px-3 py-1.5 text-xs font-semibold text-marca-900 hover:bg-marca-50">
                    Usar {{ $euros($fila->enCursos) }} como consumido
                </button>
            @endif
        </div>
    @endif

    <section class="rounded-xl border border-stone-200 bg-white p-6 lg:p-8">
        <form id="credito-form" method="POST"
            action="{{ $editando ? route('credito.actualizarCredito', $credito->id) : route('credito.guardarCredito') }}">
            @csrf
            @if ($editando)
                @method('PUT')
            @endif

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Crédito FUNDAE
                </legend>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-4">
                    @if ($editando)
                        <div class="md:col-span-3">
                            <label for="empresa_nombre" class="mb-1 block text-sm font-medium text-slate-700">Empresa
                                *</label>
                            <input type="text" id="empresa_nombre"
                                value="{{ $empresas[$credito->empresa_id] ?? '' }}" readonly
                                class="w-full cursor-not-allowed rounded-lg border border-stone-300 bg-stone-100 px-3 py-2 text-sm text-slate-600">
                            <input type="hidden" name="empresa_id" value="{{ $credito->empresa_id }}">
                        </div>
                    @else
                        <x-formulario.seleccion name="empresa_id" label="Empresa *"
                            placeholder="-- Selecciona una empresa --" contenedor="md:col-span-3" :options="$empresas"
                            :value="$empresaPorDefecto ?? ''" />
                    @endif

                    <x-formulario.entrada name="anio" label="Año *" type="number" min="2000" max="2100"
                        step="1" :value="$editando ? $credito->año : $anioPorDefecto" />

                </div>
            </fieldset>

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Cálculo del crédito</legend>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-4">
                    <x-formulario.entrada name="cuota_fp_anterior" label="Cuota de FP del año anterior (€)" type="number" min="0"
                        step="0.01" placeholder="Lo cotizado por formación profesional" contenedor="md:col-span-2"
                        :value="$credito->cuota_fp_anterior ?? ''" data-calculo />
                    <x-formulario.entrada name="plantilla_media" label="Plantilla media" type="number" min="0" step="0.01"
                        placeholder="Vacío: los trabajadores de la empresa" :value="$credito->plantilla_media ?? ''" data-calculo />
                    <x-formulario.entrada name="nuevas_incorporaciones" label="Trabajadores nuevos" type="number" min="0" step="1"
                        placeholder="0" :value="$credito->nuevas_incorporaciones ?? ''" data-calculo />
                    <label class="flex items-center gap-2 text-sm text-slate-700 md:col-span-4">
                        <input type="checkbox" name="nueva_creacion" value="SI" data-calculo
                            @checked(old('nueva_creacion', $credito->nueva_creacion ?? 'NO') === 'SI') class="rounded border-stone-300">
                        Empresa creada este año (el crédito son los trabajadores nuevos × {{ config('fundae.credito.por_incorporacion') }} €)
                    </label>
                </div>
                <p id="credito-calculado" class="mt-3 rounded-lg bg-stone-50 px-3 py-2 text-sm text-slate-700"></p>
                <p id="credito-autorrelleno" class="mt-2 hidden text-xs text-marca-800"></p>
                <p class="mt-2 text-xs text-slate-500">
                    Crédito = cuota de FP del año anterior × 100 % hasta 9 trabajadores, 75 % de 10 a 49, 60 % de 50 a 249 y 50 % desde 250.
                    De 1 a 5 trabajadores, {{ config('fundae.credito.minimo') }} € fijos; nunca menos de {{ config('fundae.credito.minimo') }} €.
                    Los trabajadores nuevos de un centro o empresa de nueva creación suman {{ config('fundae.credito.por_incorporacion') }} € cada uno.
                </p>
            </fieldset>

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Crédito según FUNDAE y consumo</legend>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-4">
                    <x-formulario.entrada name="credito_fundae" label="Crédito según FUNDAE (€)" type="number" min="0"
                        step="0.01" placeholder="Vacío: se usa el calculado" contenedor="md:col-span-2" :value="$credito->credito_fundae ?? ''" />

                    <x-formulario.entrada name="importe_consumido" label="Importe consumido (€)" type="number"
                        min="0" step="0.01" placeholder="0,00" contenedor="md:col-span-2" :value="$credito->importe_consumido ?? ''" />
                </div>
                <p class="mt-3 text-xs text-slate-500">
                    El crédito que manda es el que FUNDAE asigna a la empresa (se consulta en su área privada). Si lo dejas vacío
                    se usa el calculado y la tabla avisa de que está sin confirmar. Si dejas el consumido vacío se guarda como 0.
                </p>
            </fieldset>

            <div class="flex flex-wrap justify-end gap-3">
                <a href="{{ $volver }}"
                    class="inline-flex items-center justify-center rounded-lg px-5 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                    Cancelar
                </a>
                <button type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                    {{ $editando ? 'Actualizar crédito' : 'Guardar crédito' }}
                </button>
            </div>
        </form>
    </section>

    <script>
        // Vista previa del crédito calculado (mismas reglas que CreditoFormativoService::calcularImporte)
        (() => {
            const c = @js(config('fundae.credito'));
            const val = (n) => document.querySelector(`[name="${n}"]`);
            const euros = (n) => n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: 'always' }) + ' €';
            const pintar = () => {
                const cuota = val('cuota_fp_anterior').value === '' ? null : parseFloat(val('cuota_fp_anterior').value);
                const plantillaTxt = val('plantilla_media').value;
                const plantilla = plantillaTxt === '' ? null : Math.round(parseFloat(plantillaTxt));
                const nuevos = parseInt(val('nuevas_incorporaciones').value || '0', 10);
                const extra = nuevos * c.por_incorporacion;
                let texto;
                if (val('nueva_creacion').checked) {
                    texto = `Calculado: ${euros(Math.max(c.minimo, extra))} (${nuevos} trabajadores nuevos × ${c.por_incorporacion} €, mínimo ${c.minimo} €).`;
                } else if (plantilla !== null && plantilla <= c.hasta_fijo) {
                    texto = `Calculado: ${euros(c.minimo + extra)} (de 1 a ${c.hasta_fijo} trabajadores, ${c.minimo} € fijos${extra ? ' + ' + euros(extra) + ' por trabajadores nuevos' : ''}).`;
                } else if (cuota === null) {
                    texto = 'Escribe la cuota de FP del año anterior para calcular el crédito (o el crédito que muestra FUNDAE).';
                } else if (plantilla === null) {
                    texto = 'Se calculará al guardar con el número de trabajadores de la empresa.';
                } else {
                    const tramo = Object.entries(c.porcentajes).find(([hasta]) => plantilla <= Number(hasta));
                    const pct = tramo ? tramo[1] : 0;
                    const base = Math.max(c.minimo, cuota * pct / 100);
                    texto = `Calculado: ${euros(base + extra)} (${euros(cuota)} × ${pct} %${base > cuota * pct / 100 ? ', mínimo ' + c.minimo + ' €' : ''}${extra ? ' + ' + euros(extra) + ' por trabajadores nuevos' : ''}).`;
                }
                document.getElementById('credito-calculado').textContent = texto;
            };
            document.querySelectorAll('[data-calculo]').forEach(e => e.addEventListener('input', pintar));
            pintar();
        })();

        // Datos que ya se conocen: se rellenan al elegir la empresa (y al abrir el formulario).
        // Un campo que se cambia a mano ya no se vuelve a rellenar.
        (() => {
            const auto = @js($autorrelleno ?? []);
            const editando = @js($editando);
            const anio = @js($editando ? (int) $credito->año : ($anioPorDefecto ?? today()->year));
            const campo = (n) => document.querySelector(`[name="${n}"]`);
            const empresa = campo('empresa_id');
            const aviso = document.getElementById('credito-autorrelleno');
            const euros = (n) => n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: 'always' }) + ' €';

            // Lo que escribe la persona manda
            ['plantilla_media', 'nueva_creacion', 'importe_consumido'].forEach(n => {
                const c = campo(n);
                ['input', 'change'].forEach(ev => c?.addEventListener(ev, (e) => { if (e.isTrusted) c.dataset.manual = '1'; }));
            });
            const libre = (c) => c && c.dataset.manual !== '1' && (c.value === '' || c.dataset.auto === '1');
            const poner = (c, valor) => { c.value = valor; c.dataset.auto = '1'; };

            const aplicar = () => {
                const d = auto[empresa?.value];
                const hecho = [];
                if (d) {
                    const plantilla = campo('plantilla_media');
                    if (libre(plantilla) && d.trabajadores !== null) {
                        poner(plantilla, d.trabajadores);
                        hecho.push(`plantilla media ${d.trabajadores} (trabajadores de la empresa)`);
                    }
                    const nueva = campo('nueva_creacion');
                    if (nueva && nueva.dataset.manual !== '1' && d.nueva_creacion && !nueva.checked) {
                        nueva.checked = true;
                        hecho.push(`empresa creada en ${anio}`);
                    }
                    // Al editar, el consumido ya está guardado: se deja (el botón de arriba lo iguala a los cursos)
                    const consumido = campo('importe_consumido');
                    if (!editando && libre(consumido) && d.en_cursos > 0) {
                        poner(consumido, d.en_cursos.toFixed(2));
                        hecho.push(`consumido ${euros(d.en_cursos)} (lo que imputan sus cursos de ${anio})`);
                    }
                }
                aviso.textContent = hecho.length ? `Rellenado con lo que ya se sabe: ${hecho.join(', ')}. Puedes cambiarlo.` : '';
                aviso.classList.toggle('hidden', hecho.length === 0);
                // La vista previa del cálculo escucha 'input'
                campo('cuota_fp_anterior').dispatchEvent(new Event('input'));
            };

            empresa?.addEventListener('change', aplicar);
            aplicar();

            // Al dar de alta, cambiar el año recarga la lista con las empresas que aún no tienen crédito ese año
            if (!editando) {
                campo('anio')?.addEventListener('change', (e) => {
                    const y = parseInt(e.target.value, 10);
                    if (y >= 2000 && y <= 2100 && y !== anio) {
                        const url = new URL(@js(route('credito.formularioCredito')), window.location.origin);
                        url.searchParams.set('anio', y);
                        if (empresa?.value) url.searchParams.set('empresa_id', empresa.value);
                        window.location.href = url.toString();
                    }
                });
            }
        })();

        // Copia lo imputado en cursos al campo "consumido"
        document.getElementById('usar-cursos')?.addEventListener('click', (e) => {
            document.getElementById('importe_consumido').value = e.currentTarget.dataset.importe;
        });
    </script>

</x-interfaz.layout.app>
