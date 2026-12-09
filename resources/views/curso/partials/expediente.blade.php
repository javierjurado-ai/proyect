{{-- Expediente del grupo: lista de comprobación y documentos guardados --}}
@php
    [$hechos, $total] = $coordinacion['progreso'];
    $iconos = [
        'ok' => ['✓', 'bg-emerald-100 text-emerald-700'],
        'aviso' => ['!', 'bg-amber-100 text-amber-800'],
        'falta' => ['✕', 'bg-red-100 text-red-700'],
        'no_aplica' => ['–', 'bg-stone-100 text-slate-500'],
    ];
    $enlace = fn($p) => match ($p) {
        null => null,
        'material' => route('materialAlumnos.ver', $curso),
        default => route('curso.visualizar', [$curso, 'pestana' => $p]),
    };
    $custodia = $curso->fecha_fin?->copy()->addYears((int) config('fundae.anios_custodia', 4));
    $campo = 'w-full rounded-lg border border-stone-300 px-3 py-2 text-sm';
@endphp

<div class="grid grid-cols-1 gap-6 xl:grid-cols-5">
    <div class="xl:col-span-3">
        <x-interfaz.panel.tarjeta :titulo="'Lista de comprobación (' . $hechos . ' de ' . $total . ')'">
            <div class="mb-4 h-2 overflow-hidden rounded-full bg-stone-200">
                <div class="h-full rounded-full {{ $hechos === $total ? 'bg-emerald-600' : 'bg-marca-700' }}"
                    style="width: {{ $total ? round((100 * $hechos) / $total) : 0 }}%"></div>
            </div>
            <ul class="divide-y divide-stone-100">
                @foreach ($coordinacion['expediente'] as $p)
                    @php
                        [$icono, $color] = $iconos[$p['estado']];
                        $url = $enlace($p['pestana']);
                    @endphp
                    <li class="flex items-start gap-3 py-3">
                        <span
                            class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $color }}">{{ $icono }}</span>
                        <div class="flex-1">
                            <p class="text-sm font-semibold text-slate-900">{{ $p['titulo'] }}</p>
                            <p class="text-xs text-slate-600">{{ $p['detalle'] }}</p>
                        </div>
                        @if ($url && $p['estado'] !== 'ok')
                            <a href="{{ $url }}"
                                class="shrink-0 text-xs font-semibold text-marca-800 hover:underline">Ir</a>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($custodia)
                <p class="mt-3 text-xs text-slate-500">Guarda esta documentación hasta el
                    {{ $custodia->format('d/m/Y') }} (4 años desde que termina el curso).</p>
            @endif
        </x-interfaz.panel.tarjeta>
    </div>

    <div class="xl:col-span-2">
        <x-interfaz.panel.tarjeta titulo="Documentos">
            <ul class="mb-4 divide-y divide-stone-100 text-sm">
                @forelse ($coordinacion['documentos'] as $d)
                    <li class="flex items-center justify-between gap-2 py-2">
                        <span>
                            <a href="{{ route('curso.documento.ver', [$curso, $d]) }}" target="_blank"
                                class="font-semibold text-marca-800 hover:underline">{{ $d->nombre }}</a>
                            <span
                                class="block text-xs text-slate-500">{{ $d->tipoTexto() }}{{ $d->persona ? ' · ' . $d->persona->nombre . ' ' . $d->persona->primer_apellido : '' }}
                                · {{ $d->fecha_subida?->format('d/m/Y') }}</span>
                        </span>
                        @unless ($bloqueado)
                            <form method="POST" action="{{ route('curso.documento.borrar', [$curso, $d]) }}"
                                onsubmit="return confirm('¿Borrar este documento?')">
                                @csrf @method('DELETE')
                                <button class="text-xs font-semibold text-red-700 hover:underline">Borrar</button>
                            </form>
                        @endunless
                    </li>
                @empty
                    <li class="py-2 text-slate-500">Todavía no hay documentos.</li>
                @endforelse
            </ul>
            @unless ($bloqueado)
                <form method="POST" action="{{ route('curso.documento.subir', $curso) }}" enctype="multipart/form-data"
                    class="space-y-2 rounded-lg bg-stone-50 p-3" data-documento>
                    @csrf
                    <select name="tipo" class="{{ $campo }}" data-tipo>
                        @foreach (\App\Models\CursoDocumento::TIPOS as $v => $t)
                            <option value="{{ $v }}">{{ $t }}</option>
                        @endforeach
                    </select>
                    <select name="persona_id" class="{{ $campo }}" data-docente>
                        <option value="">¿De qué docente?</option>
                        @foreach ($coordinacion['docentesCurso'] as $id => $n)
                            <option value="{{ $id }}">{{ $n }}</option>
                        @endforeach
                    </select>
                    <input name="nombre" maxlength="150" placeholder="Nombre (opcional)" class="{{ $campo }}">
                    <input type="file" name="documento" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                        class="block w-full text-sm">
                    <button
                        class="rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">Subir
                        al expediente</button>
                </form>
            @else
                <p class="rounded-lg bg-stone-50 p-3 text-xs text-slate-500">
                    Curso {{ mb_strtolower($curso->estado()->texto()) }}: no se pueden subir ni borrar documentos.
                </p>
            @endunless
        </x-interfaz.panel.tarjeta>
    </div>
</div>

<script>
    document.querySelectorAll('[data-documento]').forEach(f => {
        const tipo = f.querySelector('[data-tipo]'),
            docente = f.querySelector('[data-docente]');
        const pintar = () => docente.style.display = tipo.value === 'CV_DOCENTE' ? '' : 'none';
        tipo.addEventListener('change', pintar);
        pintar();
    });
</script>
