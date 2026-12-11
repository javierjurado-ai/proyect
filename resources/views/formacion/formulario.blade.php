@php
    $editando = isset($formacion);
@endphp

<x-interfaz.layout.app :titulo="$editando ? 'Editar formación' : 'Nueva formación'" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera
        :titulo="$editando ? 'Editar formación' : 'Nueva formación'"
        subtitulo="Los campos marcados con * son obligatorios">
        <x-slot:acciones>
            @if (\Illuminate\Support\Facades\Route::has('formacion.indice'))
                <a href="{{ route('formacion.indice') }}"
                   class="inline-flex items-center gap-1 rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">
                    ← Volver a formaciones
                </a>
            @endif
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>


    {{-- Error de API --}}
    @error('api')
        <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $message }}
        </div>
    @enderror

    {{-- Resumen de errores --}}
    @if ($errors->any() && ! $errors->has('api'))
        <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            Revisa los campos marcados en rojo ({{ $errors->count() }} {{ $errors->count() === 1 ? 'error' : 'errores' }}).
        </div>
    @endif

    <section class="rounded-xl border border-stone-200 bg-white p-6 lg:p-8">
        <form id="formacion-form" method="POST"
              action="{{ $editando ? route('formacion.actualizarFormacion', $formacion->id) : route('formacion.crearFormacion') }}">
            @csrf
            @if ($editando)
                @method('PUT')
            @endif

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Datos de la formación</legend>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                    <x-formulario.entrada
                        name="nombre"
                        label="Nombre *"
                        maxlength="100"
                        contenedor="md:col-span-2"
                        :value="$formacion->nombre ?? ''" />

                    <x-formulario.entrada
                        name="codigo_accion"
                        label="Código de Formación"
                        maxlength="45"
                        :value="$formacion->codigo_accion ?? ''" />

                    <x-formulario.entrada
                        name="grupo_accion"
                        label="Grupo de acciones (FUNDAE)"
                        maxlength="6"
                        placeholder="000-00"
                        title="Código de FUNDAE para el fichero de acciones formativas: tres cifras, guion y dos cifras"
                        :value="$formacion->grupo_accion ?? ''" />

                    <x-formulario.selector
                        name="area_profesional_id"
                        label="Área profesional *"
                        placeholder="Busca un área..."
                        contenedor="md:col-span-3"
                        :options="$areas"
                        :value="$formacion->area_profesional_id ?? ''" />
                </div>
            </fieldset>

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Modalidad, nivel y horas</legend>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-4">
                    <x-formulario.seleccion name="modalidad" label="Modalidad *" placeholder="-- Elige --"
                        :options="$modalidades" :value="$formacion->modalidad->value ?? ''" />
                    <x-formulario.seleccion name="nivel" label="Nivel *" placeholder="-- Elige --"
                        :options="$niveles" :value="$formacion->nivel->value ?? 'BASICO'" />
                    <x-formulario.entrada name="horas_presenciales" label="Horas presenciales" type="number" min="0" step="0.5"
                        :value="$formacion->horas_presenciales ?? ''" />
                    <x-formulario.entrada name="horas_teleformacion" label="Horas teleformación" type="number" min="0" step="0.5"
                        :value="$formacion->horas_teleformacion ?? ''" />
                </div>
                <p class="mt-3 text-xs text-slate-500">
                    En FUNDAE la modalidad, el nivel (módulo básico o superior) y las horas son de la acción: todos sus grupos los comparten.
                    Si un grupo va a ser de otra modalidad u otras horas, crea otra acción. Cuando un grupo ya está comunicado a FUNDAE,
                    estos datos y el código no se pueden cambiar.
                </p>
            </fieldset>

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Objetivos y contenidos</legend>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <x-formulario.area name="objetivos" label="Objetivos *" maxlength="500" rows="4"
                        :value="$formacion->objetivos ?? ''" />
                    <x-formulario.area name="contenidos" label="Contenidos *" maxlength="1000" rows="6"
                        :value="$formacion->contenidos ?? ''" />
                </div>
            </fieldset>

            <fieldset class="mb-8">
                <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Estado</legend>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                    <x-formulario.checkbox
                        name="activo"
                        label="Formación activa"
                        :checked="old('activo', $editando ? $formacion->activo : true)" />
                </div>
            </fieldset>

            <div class="flex flex-wrap justify-end gap-3">
                @if (\Illuminate\Support\Facades\Route::has('formacion.indice'))
                    <a href="{{ route('formacion.indice') }}"
                       class="inline-flex items-center justify-center rounded-lg px-5 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-100">
                        Cancelar
                    </a>
                @endif
                <button type="reset"
                        class="inline-flex items-center justify-center rounded-lg border border-stone-300 bg-white px-5 py-2 text-sm font-semibold text-marca-950 hover:bg-stone-50">
                    Limpiar
                </button>
                <button type="submit"
                        class="inline-flex items-center justify-center rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
                    {{ $editando ? 'Actualizar formación' : 'Guardar formación' }}
                </button>
            </div>
        </form>
    </section>

    <script>
        // El mensaje de éxito desaparece al empezar a escribir
        document.getElementById('formacion-form').addEventListener('focusin', () => {
            document.getElementById('success-alert')?.remove();
        }, { once: true });
    </script>

</x-interfaz.layout.app>