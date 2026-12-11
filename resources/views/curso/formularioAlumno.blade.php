@php
    // Variables que usa este parcial (vienen del ámbito de la vista que lo incluye):
    // $alumno, $editando, $curso, $cursos, $personas, $empresas,
    // $jornadas, $categoriasProfesionales, $nivelesEstudio, $siNo
    // Se incluye así: @include('alumno.formulario', ['incrustado' => true])
    $incrustado = $incrustado ?? false;
    $editando = $editando ?? false;
    $alumno = $alumno ?? null;
    // Si viene $prefijo (ej. 'alumnos[__ID__]') los campos se llaman alumnos[__ID__][erte], etc.
    $prefijo = $prefijo ?? null;
    $n = fn(string $campo) => $prefijo ? "{$prefijo}[{$campo}]" : $campo;
@endphp

<section class="rounded-xl border border-stone-200 bg-white p-6 lg:p-8">
    @unless ($incrustado)
        <form id="alumno-form" method="POST"
            action="{{ $editando ? route('alumno.update', $alumno->id) : route('alumno.store') }}">
            @csrf
            @if ($editando)
                @method('PUT')
            @endif
        @endunless

        @if ($incrustado && !$prefijo)
            <input type="hidden" name="curso_id" value="{{ $curso->id }}">
        @endif

        <fieldset class="mb-8">
            <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Datos de la matrícula
            </legend>
            <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                @unless ($incrustado)
                    <x-formulario.selector name="curso_id" label="Curso *" placeholder="Busca un curso..." :options="$cursos"
                        contenedor="md:col-span-2" :value="$alumno->curso_id ?? ''" />

                    <x-formulario.selector name="persona_id" label="Persona *" placeholder="Busca una persona..."
                        :options="$personas" contenedor="md:col-span-2" :value="$alumno->persona_id ?? ''" />
                @endunless

                <x-formulario.selector :name="$n('empresa_id')" label="Empresa *" placeholder="Busca una empresa..."
                    :options="$empresas" contenedor="md:col-span-2" :value="$alumno->empresa_id ?? ''" />
            </div>
        </fieldset>

        <fieldset class="mb-8">
            <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Situación laboral</legend>
            <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                <x-formulario.seleccion :name="$n('jornada_laboral')" label="Jornada laboral *" placeholder="-- Selecciona --"
                    :options="$lopd" :value="$alumno->jornada_laboral->value ?? ($alumno->jornada_laboral ?? '')" />
                <x-formulario.seleccion :name="$n('categoria_profesional')" label="Categoría profesional *" 
                :options="$categoriasProfesional" :value="$alumno->categoria_profesional->value ?? ($alumno->categoria_profesional ?? '')" />
                <x-formulario.seleccion :name="$n('erte')" label="ERTE *" 
                :options="$lopd" :value="$alumno->erte->value ?? ($alumno->erte ?? '')" />
                <x-formulario.seleccion :name="$n('fijo_discontinuo')" label="Fijo discontinuo *" 
                :options="$lopd" :value="$alumno->fijo_discontinuo->value ?? ($alumno->fijo_discontinuo ?? '')" />
                <x-formulario.seleccion :name="$n('excedencia')" label="Excedencia *" placeholder=""
                :options="$lopd" :value="$alumno->excedencia ?? 'NO'" />
                <x-formulario.seleccion :name="$n('area_funcional')" label="Área funcional" placeholder="-- Sin indicar --"
                :options="$areasFuncionales ?? \App\Models\Enums\AreaFuncional::opciones()" :value="$alumno->area_funcional->value ?? ''" />
                <x-formulario.entrada :name="$n('horas_en_jornada')" label="Horas dentro de la jornada" type="number" step="0.5" min="0"
                    :max="$horasCurso ?? null" :placeholder="isset($horasCurso) ? 'Vacío: según la jornada (' . (float) $horasCurso . ' h si es Sí)' : ''"
                    :value="$alumno->horas_en_jornada ?? ''" />
                <x-formulario.seleccion :name="$n('grupo_cotizacion')" label="Grupo de cotización" placeholder="-- Sin indicar --"
                :options="\App\Models\CursoAlumno::GRUPOS_COTIZACION" :value="$alumno->grupo_cotizacion ?? ''" />
            </div>
            <p class="mt-2 text-xs text-slate-500">Desde 2026 FUNDAE ya no pide el grupo de cotización (lo toma de la Seguridad Social). La cuenta de cotización se asigna sola si la empresa tiene una; si tiene varias, se elige en la pestaña FUNDAE del curso.</p>
        </fieldset>

        <fieldset class="mb-8">
            <legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-marca-800">Formación y certificados
            </legend>
            <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                <x-formulario.seleccion :name="$n('nivel_estudio')" label="Nivel de estudios *" 
                :options="$nivelesEstudio" :value="$alumno->nivel_estudio->value ?? ($alumno->nivel_estudio ?? '')" />
                <x-formulario.seleccion :name="$n('diploma')" label="Diploma *" 
                :options="$lopd" :value="$alumno->diploma->value ?? ($alumno->diploma ?? '')" />
                <x-formulario.seleccion :name="$n('certificado_discapacidad')" label="Certificado de discapacidad *"
                    :options="$lopd" :value="$alumno->certificado_discapacidad->value ?? ($alumno->certificado_discapacidad ?? '')" />
                <x-formulario.seleccion :name="$n('certificado_afectado_terrorismo')" label="Afectado por terrorismo *"
                    :options="$lopd" :value="$alumno->certificado_afectado_terrorismo->value ?? ($alumno->certificado_afectado_terrorismo ?? '')" />
                <x-formulario.seleccion :name="$n('certificado_afectado_violencia_genero')" label="Afectado por violencia de género *" 
                :options="$lopd" :value="$alumno->certificado_afectado_violencia_genero->value ?? ($alumno->certificado_afectado_violencia_genero ?? '')" />
            </div>
        </fieldset>

        @unless ($incrustado)
            <div class="flex flex-wrap justify-end gap-3">
                @if (\Illuminate\Support\Facades\Route::has('alumno.indice'))
                    <a href="{{ route('alumno.indice') }}"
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
                    {{ $editando ? 'Actualizar alumno' : 'Guardar alumno' }}
                </button>
            </div>
        </form>
    @endunless
</section>