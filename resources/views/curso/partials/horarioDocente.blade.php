{{--
    Horario del docente en el curso y su disponibilidad. Va dentro de un formulario con x-ref="mform";
    el estado está en horarioDocente() (horarioDocenteScript). Lo usan la ventana de tablaDocente y la
    pantalla de modificar un contrato. Opcionales: $ayuda (texto de arriba) y $textoUsar (botón).
    Los campos horario_dias, horario_inicio y horario_fin se guardan en docente_calendario.
--}}
<section class="mb-5 mt-5 rounded-xl border border-marca-100 bg-marca-50 p-6 lg:p-8">
    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Horario y disponibilidad</h3>

    <template x-if="sesionesCurso.length === 0">
        <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Este curso todavía no tiene calendario. Crea las sesiones del curso para poder comprobar choques.
        </p>
    </template>

    {{-- Horario que da en este curso --}}
    <div class="mb-4 rounded-lg border border-stone-200 bg-white p-4">
        <p class="mb-3 text-sm text-slate-700">
            {{ $ayuda ?? 'Horario del curso: se propone el mismo para el docente. Cámbialo solo si da parte de las clases.' }}
        </p>
        <div class="flex flex-wrap items-end gap-5">
            <div>
                <span class="mb-1 block text-sm font-medium text-slate-700">Días de clase *</span>
                <div class="flex gap-1.5">
                    <template x-for="d in diasCurso" :key="d">
                        <button type="button" @click="cambiarDia(d)" :aria-pressed="tieneDia(d)"
                            :aria-label="nombreDia(d)" :title="nombreDia(d)"
                            class="h-10 w-10 rounded-lg border text-sm font-semibold"
                            :class="tieneDia(d)
                                ? 'border-marca-800 bg-marca-800 text-white'
                                : 'border-slate-300 bg-white text-slate-600 hover:bg-stone-50'"
                            x-text="inicial(d)"></button>
                    </template>
                </div>
                <input type="hidden" name="horario_dias" :value="diasTexto">
            </div>
            <div>
                <label for="horario_inicio" class="mb-1 block text-sm font-medium text-slate-700">Desde *</label>
                <input type="time" id="horario_inicio" name="horario_inicio" x-model="horario.ini"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label for="horario_fin" class="mb-1 block text-sm font-medium text-slate-700">Hasta *</label>
                <input type="time" id="horario_fin" name="horario_fin" x-model="horario.fin"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <p class="pb-2 text-sm text-slate-600">Turno: <span class="font-semibold" x-text="turno"></span></p>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-3 text-sm text-slate-700">
            <span class="font-medium" x-text="resumenHoras"></span>
            <button type="button" @click="usarHoras()"
                class="rounded-lg border border-marca-800 px-3 py-1 text-xs font-semibold text-marca-800 hover:bg-marca-50">
                {{ $textoUsar ?? 'Usar como número de horas' }}
            </button>
        </div>
    </div>

    {{-- Aviso de horas libres --}}
    <div class="mb-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
        <span class="font-semibold">Horas libres de <span x-text="pendiente ? pendiente.nombre : ''"></span>
            en <span x-text="horario.dias.map(d => inicial(d)).join(', ') || 'los días elegidos'"></span>:</span>
        <span x-text="libresComunes"></span>
    </div>

    {{-- Semana: ocupado / este curso / choque --}}
    <div class="mb-4 rounded-lg border border-stone-200 bg-white p-4">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-semibold text-slate-700">Su semana durante el curso</p>
            <div class="flex flex-wrap gap-3 text-xs text-slate-600">
                <span class="flex items-center gap-1"><span class="h-3 w-3 rounded border border-stone-300 bg-white"></span>Libre</span>
                <span class="flex items-center gap-1"><span class="h-3 w-3 rounded bg-stone-300"></span>Otro curso</span>
                <span class="flex items-center gap-1"><span class="h-3 w-3 rounded bg-marca-800"></span>Este curso</span>
                <span class="flex items-center gap-1"><span class="h-3 w-3 rounded bg-red-600"></span>Choque</span>
            </div>
        </div>

        <div class="flex gap-1 pl-12">
            <template x-for="d in diasCurso" :key="'cab' + d">
                <div class="flex-1 text-center text-xs font-semibold text-slate-600" x-text="inicial(d)"></div>
            </template>
        </div>
        <div class="mt-1 flex gap-1">
            <div class="relative h-48 w-11 shrink-0 text-[11px] text-slate-500">
                <span class="absolute right-1 -top-1.5">08:00</span>
                <span class="absolute right-1" style="top: calc(28.57% - 6px)">12:00</span>
                <span class="absolute right-1" style="top: calc(57.14% - 6px)">16:00</span>
                <span class="absolute right-1" style="top: calc(85.71% - 6px)">20:00</span>
            </div>
            <template x-for="d in diasCurso" :key="'col' + d">
                <div class="relative h-48 flex-1 overflow-hidden rounded border border-stone-200 bg-white">
                    <template x-for="(b, i) in bloquesDe(d)" :key="d + '-' + i">
                        <div class="absolute inset-x-0.5 overflow-hidden rounded px-1 py-0.5 text-[11px] leading-tight"
                            :class="claseBloque(b)" :style="estiloBloque(b)"
                            :title="b.texto + ' · ' + b.ini + '–' + b.fin" x-text="b.texto"></div>
                    </template>
                </div>
            </template>
        </div>

        <dl class="mt-3 grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
            <template x-for="d in diasCurso" :key="'lib' + d">
                <div class="flex gap-2">
                    <dt class="w-20 shrink-0 font-semibold text-slate-700" x-text="nombreDia(d)"></dt>
                    <dd class="text-slate-600" x-text="libresDe(d)"></dd>
                </div>
            </template>
        </dl>
    </div>

    {{-- Resultado --}}
    <template x-if="choques.length > 0">
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <span class="font-semibold">Choque de horario:</span>
            <span x-text="textoChoques"></span>. No se puede agregar con este horario.
        </div>
    </template>
    <template x-if="choques.length === 0 && ocupadasPendiente.length > 0">
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            <span class="font-semibold">Sin choques.</span>
            Da otros cursos en estas fechas, pero no coinciden en día y hora.
        </div>
    </template>
    <template x-if="choques.length === 0 && ocupadasPendiente.length === 0 && pendiente">
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            <span class="font-semibold">Libre.</span> No da ningún otro curso en estas fechas.
        </div>
    </template>
</section>
