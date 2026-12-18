{{--
    Horario del docente FECHA A FECHA y su disponibilidad (pantalla "Agregar docentes").
    Va dentro del formulario con x-ref="mform"; el estado está en docentesCurso() (horarioDocenteScript).
    Envía "sesiones" (JSON con cada fecha y sus tramos) y, como resumen por día de la semana para
    docente_calendario, horario_dias, horario_inicio y horario_fin.
--}}
@php
    $hora = 'w-28 rounded-md border border-slate-300 px-2 py-1 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-stone-100 disabled:text-slate-400';
@endphp
<section class="mb-5 mt-5 rounded-xl border border-marca-100 bg-marca-50 p-6 lg:p-8">
    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Horario y disponibilidad</h3>

    <template x-if="sesionesCurso.length === 0">
        <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Este curso todavía no tiene calendario. Crea las sesiones del curso para poder asignar el horario del docente.
        </p>
    </template>

    {{-- Lo que se envía --}}
    <input type="hidden" name="sesiones" :value="sesionesJson">
    <input type="hidden" name="horario_dias" :value="resumenSemana.dias">
    <input type="hidden" name="horario_inicio" :value="resumenSemana.ini">
    <input type="hidden" name="horario_fin" :value="resumenSemana.fin">

    {{-- Sesiones del curso, fecha a fecha --}}
    <div class="mb-4 rounded-lg border border-stone-200 bg-white p-4" x-show="sesionesCurso.length > 0">
        <p class="mb-3 text-sm text-slate-700">
            Marca las sesiones que da el docente y sus horas. Se propone el horario del curso en todas:
            cámbialo solo si da parte de las clases.
        </p>

        {{-- Atajos --}}
        <div class="mb-3 flex flex-wrap items-end gap-x-6 gap-y-3 text-sm">
            <div>
                <span class="mb-1 block text-xs font-medium text-slate-600">Por día de la semana</span>
                <div class="flex gap-1.5">
                    <template x-for="d in diasConClase" :key="'dia' + d">
                        <button type="button" @click="cambiarDiaFilas(d)" :aria-pressed="estadoDia(d) === 'todo'"
                            :title="nombreDia(d) + ': marcar o desmarcar todas sus sesiones'"
                            class="h-9 w-9 rounded-lg border text-sm font-semibold" :class="claseDia(d)"
                            x-text="inicial(d)"></button>
                    </template>
                </div>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <label class="text-xs font-medium text-slate-600">De
                    <input type="time" x-model="aplicar.ini" class="{{ $hora }} mt-1 block">
                </label>
                <label class="text-xs font-medium text-slate-600">a
                    <input type="time" x-model="aplicar.fin" class="{{ $hora }} mt-1 block">
                </label>
                <button type="button" @click="aplicarHoras()"
                    class="rounded-lg border border-marca-800 px-3 py-1.5 text-xs font-semibold text-marca-800 hover:bg-marca-50">
                    Poner en las marcadas
                </button>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="marcarTodas(true)"
                    class="rounded-lg border border-stone-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-50">Todas</button>
                <button type="button" @click="marcarTodas(false)"
                    class="rounded-lg border border-stone-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-50">Ninguna</button>
                <button type="button" @click="horarioDelCurso()"
                    class="rounded-lg border border-stone-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-stone-50">Horario del curso</button>
            </div>
        </div>

        <div class="max-h-80 overflow-auto rounded-lg border border-stone-200">
            <table class="min-w-full text-sm">
                <thead class="sticky top-0 bg-stone-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-3 py-2"><span class="sr-only">Da esta sesión</span></th>
                        <th class="px-3 py-2">Sesión del curso</th>
                        <th class="px-3 py-2">Horas del docente <span class="normal-case tracking-normal text-slate-400">(2º tramo opcional)</span></th>
                        <th class="px-3 py-2">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    <template x-for="f in filas" :key="f.fecha">
                        <tr :class="{
                                'bg-red-50': f.clase && !fueraDeFechas(f) && (errorFila(f) || choquesFila(f).length),
                                'opacity-50': fueraDeFechas(f),
                            }">
                            <td class="px-3 py-1.5">
                                <input type="checkbox" x-model="f.clase" :disabled="fueraDeFechas(f)"
                                    :aria-label="'Da la sesión del ' + fechaLarga(f)" class="rounded border-slate-300">
                            </td>
                            <td class="whitespace-nowrap px-3 py-1.5">
                                <span class="block font-medium text-slate-800" x-text="fechaLarga(f)"></span>
                                <span class="block text-xs text-slate-500" x-text="textoTramos(f.curso)"></span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-1.5">
                                <div class="flex items-center gap-1">
                                    <input type="time" x-model="f.h1" :disabled="!f.clase || fueraDeFechas(f)" class="{{ $hora }}"
                                        :aria-label="'Desde, ' + fechaLarga(f)"> –
                                    <input type="time" x-model="f.f1" :disabled="!f.clase || fueraDeFechas(f)" class="{{ $hora }}"
                                        :aria-label="'Hasta, ' + fechaLarga(f)">
                                </div>
                                <div class="mt-1 flex items-center gap-1">
                                    <input type="time" x-model="f.h2" :disabled="!f.clase || fueraDeFechas(f)" class="{{ $hora }}"
                                        :aria-label="'Segundo tramo desde, ' + fechaLarga(f)"> –
                                    <input type="time" x-model="f.f2" :disabled="!f.clase || fueraDeFechas(f)" class="{{ $hora }}"
                                        :aria-label="'Segundo tramo hasta, ' + fechaLarga(f)">
                                </div>
                            </td>
                            <td class="min-w-[11rem] px-3 py-1.5 text-xs">
                                <span class="font-semibold" :class="estadoFila(f).clase" x-text="estadoFila(f).texto"></span>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-3 text-sm text-slate-700">
            <span class="font-medium" x-text="resumenHoras"></span>
            <button type="button" @click="usarHoras()"
                class="rounded-lg border border-marca-800 px-3 py-1 text-xs font-semibold text-marca-800 hover:bg-marca-50">
                Usar como número de horas
            </button>
        </div>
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
            <span x-text="textoChoques"></span>. Desmarca esas sesiones o cambia sus horas.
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
