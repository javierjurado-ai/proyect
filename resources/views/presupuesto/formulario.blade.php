@php
    $presupuesto = $presupuesto ?? null;
    $editando = (bool) $presupuesto;
    $fecha = fn($f) => $f?->format('Y-m-d') ?? '';
    $num = fn($n) => $n === null ? '' : (float) $n;
@endphp

<x-interfaz.layout.app :titulo="$editando ? 'Editar presupuesto' : 'Nuevo presupuesto'" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera :titulo="$editando ? 'Editar presupuesto ' . $presupuesto->numero : 'Nuevo presupuesto'" subtitulo="Los campos marcados con * son obligatorios">
        <x-slot:acciones>
            <a href="{{ $editando ? route('presupuesto.ver', $presupuesto->id) : route('presupuesto.indice') }}"
                class="inline-flex items-center gap-1 rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">
                ← Volver
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            Revisa los campos marcados en rojo ({{ $errors->count() }}
            {{ $errors->count() === 1 ? 'error' : 'errores' }}).
        </div>
    @endif

    <form id="formPresupuesto" method="POST"
        action="{{ $editando ? route('presupuesto.actualizarPresupuesto', $presupuesto->id) : route('presupuesto.crearPresupuesto') }}"
        class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        @csrf
        @if ($editando)
            @method('PUT')
        @endif

        <div class="space-y-6 xl:col-span-2">
            <section class="rounded-xl border border-stone-200 bg-white p-6">
                <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-marca-800">Cliente</h2>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                    <div class="flex items-end gap-2">
                        <div class="flex-1">
                            <x-formulario.seleccion name="empresa_id" label="Empresa *"
                                placeholder="-- Elige la empresa --" :options="$empresas" :value="$empresaId ?? ''" />
                        </div>
                        <button type="button" id="btnNuevaEmpresa" title="Crear empresa nueva"
                            class="mb-px rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-50">
                            + Nueva
                        </button>
                    </div>
                    {{-- Teléfono de la ficha de la empresa: se rellena solo al elegirla --}}
                    <x-formulario.entrada name="telefono_contacto" label="Teléfono de contacto"
                        placeholder="Sin teléfono" value="" readonly disabled />

                    {{-- Coordinador asociado al comercial: se ve pero no se cambia --}}
                    <div>
                        <x-formulario.entrada name="coordinador_nombre" label="Coordinador que creará el curso"
                            :value="$coordinador?->nombre_completo ?? 'Sin coordinador asignado'" readonly disabled />
                        <input type="hidden" name="coordinador_id" value="{{ $coordinador?->id }}">
                    </div>
                </div>
                <p id="infoEmpresa" class="mt-3 text-xs text-slate-500"></p>
            </section>

            <section class="rounded-xl border border-stone-200 bg-white p-6">
                <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-marca-800">Formación</h2>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                    <x-formulario.seleccion name="formacion_id" label="Formación *"
                        placeholder="-- Elige la formación --" :options="$formaciones" contenedor="md:col-span-3"
                        :value="$presupuesto->formacion_id ?? ''" />
                    <x-formulario.seleccion name="modalidad" label="Modalidad *" :options="$modalidades"
                        :value="$presupuesto?->modalidad?->value ?? 'PRESENCIAL'" />
                    <x-formulario.seleccion name="nivel" label="Nivel *" :options="$niveles"
                        :value="$presupuesto?->nivel?->value ?? 'BASICO'" />
                    <x-formulario.entrada name="numero_alumnos" label="Alumnos *" type="number" min="1"
                        step="1" :value="$presupuesto->numero_alumnos ?? ''" />
                    <x-formulario.entrada name="horas_totales" label="Horas totales *" type="number"
                        min="1" step="0.5" :value="$num($presupuesto?->horas_totales)" />

                    <x-formulario.entrada name="horas_teleformacion" label="De ellas, teleformación" type="number"
                        min="0" step="0.5" contenedor="campo-mixta" :value="$num($presupuesto?->horas_teleformacion)" />
                </div>
            </section>

            <section class="rounded-xl border border-stone-200 bg-white p-6">
                <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-marca-800">Fechas</h2>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-4">
                    <x-formulario.entrada name="fecha_inicio_prevista" label="Inicio previsto" type="date"
                        :value="$fecha($presupuesto?->fecha_inicio_prevista)" />
                    <x-formulario.entrada name="fecha_fin_prevista" label="Fin previsto" type="date"
                        :value="$fecha($presupuesto?->fecha_fin_prevista)" />
                    <x-formulario.entrada name="fecha_bonificado" label="Fecha de bonificación *" type="date"
                        :min="$editando ? null : now()->toDateString()" :value="$fecha($presupuesto?->fecha_bonificado)" />
                    <x-formulario.entrada name="validez_hasta" label="Válido hasta" type="date" :value="$fecha($presupuesto?->validez_hasta) ?: now()->addDays($validezDias)->toDateString()" />
                </div>
            </section>

            <section class="rounded-xl border border-stone-200 bg-white p-6">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-marca-800">Precio</h2>
                    <button type="button" id="btnRepartir"
                        class="rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-50">
                        Repartir el total ({{ 100 - $reparto['indirectos'] - $reparto['organizacion'] }} /
                        {{ $reparto['indirectos'] }} / {{ $reparto['organizacion'] }} %)
                    </button>
                </div>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-4">
                    <x-formulario.entrada name="importe_bonificado" label="Importe total (€) *" type="number"
                        min="0" step="0.01" placeholder="0.00" :value="$num($presupuesto?->importe_bonificado)" />
                    <x-formulario.entrada name="coste_directos" label="Costes directos *" type="number" min="0"
                        step="0.01" :value="$num($presupuesto?->coste_directos)" />
                    <x-formulario.entrada name="coste_indirectos" label="Costes indirectos *" type="number"
                        min="0" step="0.01" :value="$num($presupuesto?->coste_indirectos)" />
                    <x-formulario.entrada name="coste_organizacion" label="Costes de organización *" type="number"
                        min="0" step="0.01" :value="$num($presupuesto?->coste_organizacion)" />
                </div>
                <p class="mt-3 text-xs text-slate-500">La formación bonificada está exenta de IVA. Indirectos como
                    máximo el 10 % y organización según la plantilla del cliente.</p>

                <div class="mt-5">
                    <x-formulario.entrada name="observaciones" label="Observaciones" maxlength="500"
                        :value="$presupuesto->observaciones ?? ''" />
                </div>
            </section>

            <div class="flex flex-wrap items-center justify-between gap-3">
                @if ($editando)
                    <button type="button"
                        onclick="if (confirm('¿Eliminar este presupuesto?')) document.getElementById('delete-form').submit();"
                        class="rounded-lg border border-red-300 px-5 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Eliminar</button>
                @else
                    <span></span>
                @endif
                <button type="submit"
                    class="rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                    {{ $editando ? 'Guardar cambios' : 'Enviar a Coordinador' }}
                </button>
            </div>
        </div>

        {{-- Cálculo en directo --}}
        <aside class="xl:col-span-1">
            <section class="sticky top-4 rounded-xl border border-stone-200 bg-white p-6">
                <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-marca-800">Cálculo FUNDAE</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Módulo</dt>
                        <dd id="cModulo" class="font-semibold">—</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Máximo bonificable</dt>
                        <dd id="cMaximo" class="font-semibold">—</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Crédito disponible</dt>
                        <dd id="cCredito" class="font-semibold">—</dd>
                    </div>
                    <div class="flex justify-between border-t border-stone-100 pt-2">
                        <dt class="text-slate-500">Se bonifica</dt>
                        <dd id="cBonificable" class="font-bold text-emerald-700">—</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Paga la empresa</dt>
                        <dd id="cEmpresa" class="font-bold text-amber-700">—</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Cofinanciación exigida</dt>
                        <dd id="cCofin" class="font-semibold">—</dd>
                    </div>
                </dl>
                <ul id="cAvisos" class="mt-4 space-y-1 text-xs text-red-700"></ul>
            </section>
        </aside>
    </form>
    <dialog id="dlgEmpresa"
        class="m-auto w-full max-w-md rounded-xl border border-stone-200 p-0 shadow-xl backdrop:bg-black/40">
        <div class="p-6">
            <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-marca-800">Nueva empresa</h2>

            <div class="space-y-4">
                <label class="block text-sm font-medium text-slate-700">Nombre *
                    <input id="neNombre" maxlength="150"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
                <label class="block text-sm font-medium text-slate-700">Dirección *
                    <input id="neDireccion" maxlength="200"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
                <label class="block text-sm font-medium text-slate-700">Código postal
                    <input id="neCp" maxlength="5" inputmode="numeric"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
                <label class="block text-sm font-medium text-slate-700">Teléfono
                    <input id="neTelefono" maxlength="20" inputmode="tel"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </label>
            </div>

            <p id="neError" class="mt-3 hidden text-sm text-red-700"></p>

            <div class="mt-6 flex justify-end gap-2">
                <button type="button" id="neCancelar"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-50">Cancelar</button>
                <button type="button" id="neGuardar"
                    class="rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">Crear
                    empresa</button>
            </div>
        </div>
    </dialog>
    @if ($editando)
        <form id="delete-form" action="{{ route('presupuesto.eliminarPresupuesto', $presupuesto->id) }}" method="POST"
            style="display:none">
            @csrf
            @method('DELETE')
        </form>
    @endif

    <script>
        (() => {
            const modulos = @json($modulos);
            const reparto = @json($reparto);
            const empresas = @json($infoEmpresas);
            const datosFormaciones = @json($datosFormaciones ?? []);

            const $ = id => document.getElementById(id);
            const val = id => parseFloat(($(id)?.value || '').replace(',', '.')) || 0;
            const euros = n => n.toLocaleString('es-ES', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
                useGrouping: 'always'
            }) + ' €';

            // Muestra el teléfono guardado en la ficha de la empresa elegida
            function rellenarContactos() {
                const sel = $('empresa_id');
                const emp = empresas[sel.value];
                const telefono = emp ? emp.telefono : sel.selectedOptions[0]?.dataset.telefono;
                $('telefono_contacto').value = telefono || '';
            }

            function calcular() {
                const emp = empresas[$('empresa_id').value];
                const modalidad = $('modalidad').value;
                const nivel = $('nivel').value || 'BASICO';
                const alumnos = val('numero_alumnos');
                const horas = val('horas_totales');
                const tele = modalidad === 'MIXTA' ? Math.min(val('horas_teleformacion'), horas) : 0;
                const total = val('importe_bonificado');
                const avisos = [];

                document.querySelectorAll('.campo-mixta').forEach(e => e.style.display = modalidad === 'MIXTA' ? '' :
                    'none');

                const mPres = modulos.PRESENCIAL[nivel],
                    mTele = modulos.TELEFORMACION[nivel];
                let maximo;
                if (modalidad === 'TELEFORMACION') {
                    maximo = alumnos * horas * mTele;
                    $('cModulo').textContent = euros(mTele) + '/h';
                } else if (modalidad === 'MIXTA') {
                    maximo = alumnos * ((horas - tele) * mPres + tele * mTele);
                    $('cModulo').textContent = euros(mPres) + ' / ' + euros(mTele);
                } else {
                    maximo = alumnos * horas * mPres;
                    $('cModulo').textContent = euros(mPres) + '/h';
                }
                $('cMaximo').textContent = alumnos && horas ? euros(maximo) : '—';

                let tope = maximo;
                if (emp && emp.credito !== null) {
                    $('cCredito').textContent = euros(emp.credito);
                    tope = Math.min(tope, Math.max(emp.credito, 0));
                } else {
                    $('cCredito').textContent = emp ? 'Sin registrar' : '—';
                    if (emp) avisos.push('La empresa no tiene crédito registrado este año.');
                }

                const bonificable = Math.min(total, tope);
                $('cBonificable').textContent = total ? euros(bonificable) : '—';
                $('cEmpresa').textContent = total ? euros(total - bonificable) : '—';

                if (emp && emp.cofinanciacion !== null) {
                    $('cCofin').textContent = emp.cofinanciacion + ' % del coste';
                    const exigida = total * emp.cofinanciacion / 100;
                    if (total && (total - bonificable) < exigida) avisos.push('Con ' + emp.trabajadores +
                        ' trabajadores la empresa debe aportar al menos ' + euros(exigida) + ' (el ' + emp
                        .cofinanciacion + ' %), en dinero o en salarios de los alumnos en horario laboral.');
                } else {
                    $('cCofin').textContent = emp ? 'Sin plantilla' : '—';
                }

                if (total > maximo && alumnos && horas) avisos.push(
                    'El importe supera el máximo por módulos: la diferencia la paga la empresa.');
                if (emp && emp.credito !== null && total > emp.credito) avisos.push(
                    'El crédito disponible no cubre todo el importe.');
                if (total && val('coste_indirectos') > total * 0.10 + 0.005) avisos.push(
                    'Los costes indirectos pasan del 10 %.');
                if (emp && total && val('coste_organizacion') > total * emp.org_max / 100 + 0.005) avisos.push(
                    'Organización por encima del ' + emp.org_max + ' % permitido.');
                const suma = val('coste_directos') + val('coste_indirectos') + val('coste_organizacion');
                if (total && Math.abs(suma - total) > 0.01) avisos.push('El desglose suma ' + euros(suma) +
                    ' y no el total.');
                if (emp && !emp.encomienda) avisos.push('La empresa no tiene contrato de encomienda vigente.');

                $('cAvisos').innerHTML = '';
                avisos.forEach(a => {
                    const li = document.createElement('li');
                    li.textContent = '• ' + a;
                    $('cAvisos').appendChild(li);
                });

                $('infoEmpresa').textContent = emp ?
                    (emp.trabajadores ? emp.trabajadores + ' trabajadores' : 'Plantilla sin indicar') +
                    ' · organización máx. ' + emp.org_max + ' %' :
                    '';
            }

            function repartir() {
                const total = val('importe_bonificado');
                const ind = Math.round(total * reparto.indirectos) / 100;
                const org = Math.round(total * reparto.organizacion) / 100;
                $('coste_indirectos').value = ind.toFixed(2);
                $('coste_organizacion').value = org.toFixed(2);
                $('coste_directos').value = (total - ind - org).toFixed(2);
                calcular();
            }

            $('empresa_id').addEventListener('change', () => {
                rellenarContactos();
                calcular();
            });
            $('formacion_id').addEventListener('change', () => {
                const d = datosFormaciones[$('formacion_id').value];
                if (d) {
                    if (d.modalidad) $('modalidad').value = d.modalidad;
                    if (d.nivel) $('nivel').value = d.nivel;
                    if (d.horas_totales) $('horas_totales').value = d.horas_totales;

                    $('horas_teleformacion').value = d.modalidad === 'TELEFORMACION'
                        ? d.horas_totales
                        : (d.horas_teleformacion || 0);
                }
                calcular();
            });

            $('btnRepartir').addEventListener('click', repartir);
            // Si el desglose está vacío, se reparte solo al escribir el total
            $('importe_bonificado').addEventListener('change', () => {
                if (!val('coste_directos')) repartir();
            });
            $('formPresupuesto').addEventListener('input', calcular);
            $('formPresupuesto').addEventListener('change', calcular);

            rellenarContactos();
            calcular();
        })();
        (() => {
            const $ = id => document.getElementById(id);
            const dlg = $('dlgEmpresa');
            const campos = ['neNombre', 'neDireccion', 'neCp', 'neTelefono'];

            const mostrarError = msg => {
                $('neError').textContent = msg;
                $('neError').classList.toggle('hidden', !msg);
            };

            $('btnNuevaEmpresa').addEventListener('click', () => {
                campos.forEach(c => $(c).value = '');
                mostrarError('');
                dlg.showModal();
                $('neNombre').focus();
            });
            $('neCancelar').addEventListener('click', () => dlg.close());

            // Enter dentro del popup guarda, no envía el formulario del presupuesto
            campos.forEach(c => $(c).addEventListener('keydown', e => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    $('neGuardar').click();
                }
            }));

            $('neGuardar').addEventListener('click', async () => {
                mostrarError('');
                $('neGuardar').disabled = true;
                try {
                    const r = await fetch(@json(route('empresa.crearRapida')), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': @json(csrf_token()),
                        },
                        body: JSON.stringify({
                            nombre: $('neNombre').value.trim(),
                            direccion: $('neDireccion').value.trim(),
                            codigo_postal: $('neCp').value.trim() || null,
                            telefono: $('neTelefono').value.trim() || null,
                        }),
                    });
                    const data = await r.json();

                    if (!r.ok) {
                        const primero = data.errors ? Object.values(data.errors)[0][0] : (data.message ||
                            'No se pudo crear la empresa.');
                        mostrarError(primero);
                        return;
                    }

                    // La añade al desplegable, la selecciona y avisa a la lógica existente (contactos y cálculo)
                    const sel = $('empresa_id');
                    const opcion = new Option(data.nombre, data.id, true, true);
                    opcion.dataset.telefono = data.telefono || '';
                    sel.add(opcion);
                    sel.dispatchEvent(new Event('change', {
                        bubbles: true
                    }));
                    dlg.close();
                    if (data.mensaje) alert(data.mensaje);
                } catch (e) {
                    mostrarError('Error de conexión. Inténtalo de nuevo.');
                } finally {
                    $('neGuardar').disabled = false;
                }
            });
        })();
    </script>

</x-interfaz.layout.app>