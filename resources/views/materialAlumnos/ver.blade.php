@php
    $nombreCurso = $curso->formacion?->nombre ?? 'Curso ' . $curso->codigo_accion . '/' . $curso->codigo_grupo;
    $nombreAlumno = fn ($p) => trim($p->primer_apellido . ' ' . $p->segundo_apellido) . ', ' . $p->nombre;
    $total = $alumnos->count();
    $hechos = $alumnos->filter(fn ($a) => $entregas->has($a->persona_id))->count();
    $noLlega = $material->filter(fn ($m) => $m['servido'] < $total);
@endphp

<x-interfaz.layout.app titulo="Entrega a alumnos" :rol="$rol" :usuario="$nombre">

    <a href="{{ route('materialAlumnos.indice') }}" class="mb-4 inline-block text-sm font-semibold text-marca-900 hover:underline">← Recibís</a>

    <x-interfaz.panel.cabecera :titulo="'Material de alumnos · ' . $nombreCurso"
        :subtitulo="'Acción ' . $curso->codigo_accion . ' / Grupo ' . $curso->codigo_grupo . ' · del ' . $curso->fecha_inicio?->format('d/m/Y') . ' al ' . $curso->fecha_fin?->format('d/m/Y')">
        <x-slot:acciones>
            <a href="{{ route('materialAlumnos.imprimir', $curso) }}" target="_blank" rel="noopener"
                class="inline-flex items-center rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">Imprimir hoja de recibí</a>
            @if (in_array($rol, ['ADMINISTRADOR', 'SUPERADMINISTRADOR', 'COORDINADOR'], true))
                <a href="{{ route('curso.visualizar', $curso) }}"
                    class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-5 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-50">
                    Volver al curso
                </a>
            @endif
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    <x-interfaz.panel.avisos />

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-interfaz.panel.metrica titulo="Alumnos con el material" :valor="$hechos . ' de ' . $total" :detalle="$hechos === $total && $total ? 'todos lo tienen' : 'faltan ' . ($total - $hechos)" :tono="$hechos === $total && $total ? 'ok' : 'aviso'" />
        <x-interfaz.panel.metrica titulo="Hojas de recibí firmadas" :valor="$recibis->count()" :detalle="$recibis->isEmpty() ? 'falta subirla' : 'última del ' . $recibis->first()->fecha_firma->format('d/m/Y')" :tono="$recibis->isEmpty() ? 'aviso' : 'ok'" />
        <x-interfaz.panel.metrica titulo="Artículos" :valor="$material->count()" detalle="que se quedan los alumnos" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="flex flex-col gap-6 lg:col-span-2">
            <x-interfaz.panel.tarjeta titulo="Alumnos">
                @if ($alumnos->isEmpty())
                    <p class="text-sm text-slate-500">El curso todavía no tiene alumnos matriculados.</p>
                @else
                    <form method="POST" action="{{ route('materialAlumnos.guardar', $curso) }}" id="form-entregas">
                        @csrf
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                            <label class="inline-flex items-center gap-2 font-semibold text-marca-900">
                                <input type="checkbox" id="marcar-todos"> Marcar todos
                            </label>
                            <span class="text-slate-500">Marca quién ha recibido el material. Desmarcar corrige un error.</span>
                        </div>
                        <x-tabla.tabla :columnas="['', 'Alumno', 'DNI / NIE', 'Empresa', 'Recibido el']">
                            @foreach ($alumnos as $a)
                                @php $p = $a->persona; $e = $entregas->get($a->persona_id); @endphp
                                <tr>
                                    <td class="px-4 py-2"><input type="checkbox" name="recibido[]" value="{{ $p->id }}" @checked($e) aria-label="Recibido por {{ $p->nombre }}"></td>
                                    <td class="px-4 py-2 font-semibold">{{ $nombreAlumno($p) }}</td>
                                    <td class="px-4 py-2 font-mono text-xs">{{ $p->DNI ?? $p->NIE ?? '—' }}</td>
                                    <td class="px-4 py-2 text-slate-600">{{ $a->empresa?->nombre }}</td>
                                    <td class="px-4 py-2">
                                        <input type="date" name="fecha[{{ $p->id }}]" value="{{ $e?->fecha_entrega?->toDateString() ?? today()->toDateString() }}" max="{{ today()->toDateString() }}"
                                            class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
                                    </td>
                                </tr>
                            @endforeach
                        </x-tabla.tabla>
                        <div class="mt-4 flex justify-end">
                            <button type="submit" class="rounded-lg bg-marca-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-marca-900">Guardar entregas</button>
                        </div>
                    </form>
                @endif
            </x-interfaz.panel.tarjeta>
        </div>

        <div class="flex flex-col gap-6">
            <x-interfaz.panel.tarjeta titulo="Material que se quedan">
                @if ($material->isEmpty())
                    <p class="text-sm text-slate-500">Todavía no se ha servido material no retornable para este curso.</p>
                @else
                    <ul class="flex flex-col gap-2 text-sm">
                        @foreach ($material as $m)
                            <li class="flex justify-between gap-3">
                                <span>{{ $m['nombre'] }} @if ($m['codigo'])<span class="font-mono text-xs text-slate-500">{{ $m['codigo'] }}</span>@endif</span>
                                <span class="whitespace-nowrap font-semibold {{ $m['servido'] < $total ? 'text-red-700' : '' }}">{{ $m['servido'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($noLlega->isNotEmpty() && $total)
                        <p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-800">
                            Hay {{ $total }} alumnos y de {{ $noLlega->pluck('nombre')->map(fn ($n) => mb_strtolower($n))->implode(', ') }} se ha servido menos. Pide lo que falta a logística.
                        </p>
                    @endif
                @endif
            </x-interfaz.panel.tarjeta>

            <x-interfaz.panel.tarjeta titulo="Hoja de recibí firmada">
                <p class="mb-3 text-sm text-slate-600">Imprime la hoja, que la firmen los alumnos al recibir el material y súbela escaneada. Es la prueba de entrega para FUNDAE.</p>
                @foreach ($recibis as $r)
                    <div class="mb-2 flex items-center justify-between gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm">
                        <div>
                            <a href="{{ route('materialAlumnos.recibi.ver', $r->id) }}" target="_blank" rel="noopener" class="font-semibold text-marca-900 hover:underline">Firmada el {{ $r->fecha_firma->format('d/m/Y') }}</a>
                            <p class="text-xs text-slate-500">{{ $r->observaciones ? $r->observaciones . ' · ' : '' }}subida por {{ $r->subidoPor?->nombre }}</p>
                        </div>
                        <form method="POST" action="{{ route('materialAlumnos.recibi.borrar', $r->id) }}" onsubmit="return confirm('¿Eliminar esta hoja firmada?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-xs text-red-700 hover:underline">Eliminar</button>
                        </form>
                    </div>
                @endforeach
                <form method="POST" action="{{ route('materialAlumnos.recibi.subir', $curso) }}" enctype="multipart/form-data" class="mt-3 flex flex-col gap-2 text-xs text-slate-600">
                    @csrf
                    <label>Archivo (PDF, JPG o PNG)
                        <input type="file" name="documento" accept=".pdf,.jpg,.jpeg,.png" required
                            class="mt-1 block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-marca-900 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white">
                    </label>
                    <label>Fecha de la firma
                        <input type="date" name="fecha_firma" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                    </label>
                    <label>Observaciones
                        <input type="text" name="observaciones" maxlength="200" placeholder="Opcional: p. ej. alumnos del turno de tarde" class="mt-1 block w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                    </label>
                    <button type="submit" class="mt-1 rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm font-semibold text-marca-900 hover:bg-stone-50">Subir hoja firmada</button>
                </form>
            </x-interfaz.panel.tarjeta>
        </div>
    </div>

    <script>
        (() => {
            const todos = document.getElementById('marcar-todos');
            if (! todos) return;
            const casillas = () => document.querySelectorAll('#form-entregas input[name="recibido[]"]');
            const sincronizar = () => todos.checked = [...casillas()].every((c) => c.checked);
            todos.addEventListener('change', () => casillas().forEach((c) => c.checked = todos.checked));
            casillas().forEach((c) => c.addEventListener('change', sincronizar));
            sincronizar();
        })();
    </script>
</x-interfaz.layout.app>
