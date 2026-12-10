{{-- Ficheros XML de este curso para la carga en la aplicación de FUNDAE, y los ya generados --}}
@php
    $xmlSrv = app(\App\Services\Fundae\XmlFundaeService::class);
    $terminado = $curso->fecha_fin && $curso->fecha_fin->lte(today());
    $ficheros = [
        'acciones' => [
            'titulo' => 'Acción formativa',
            'detalle' =>
                'Alta de la acción ' .
                ($curso->formacion?->codigo_accion ?? '') .
                ' en FUNDAE. Solo hace falta una vez por acción, antes del primer grupo.',
            'errores' => $curso->formacion
                ? $xmlSrv->comprobarAccion($curso->formacion)
                : ['El curso no tiene acción formativa.'],
            'activo' => true,
        ],
        'inicio' => [
            'titulo' => 'Inicio del grupo',
            'detalle' => 'Hay que subirlo al menos 2 días naturales antes de que empiece el grupo.',
            'errores' => $xmlSrv->comprobarInicio($curso),
            'activo' => true,
        ],
        'fin' => [
            'titulo' => 'Finalización del grupo',
            'detalle' => 'Participantes que han terminado y costes por empresa. Cuando el grupo esté cerrado.',
            'errores' => $terminado ? $xmlSrv->comprobarFin($curso) : [],
            'activo' => $terminado,
        ],
    ];
    $historial = $xmlSrv->historial($curso);
    $puedeXml = $coordinacion['estado']->value !== 'CANCELADO';
@endphp

<x-interfaz.panel.tarjeta titulo="Ficheros XML para FUNDAE">
    <p class="mb-4 text-sm text-slate-500">
        Se descargan para subirlos en la aplicación de FUNDAE (Lanzadera → importar). Antes se comprueban con el esquema
        oficial
        y se guarda una copia aquí, que es la documentación del grupo.
    </p>

    @if (session('erroresXsd'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-2 text-xs text-red-900">
            <p class="mb-1 font-semibold">Errores del esquema de FUNDAE:</p>
            <ul class="list-disc space-y-0.5 pl-5 font-mono">
                @foreach (session('erroresXsd') as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <ul class="divide-y divide-stone-100 rounded-lg border border-stone-200">
        @foreach ($ficheros as $tipo => $f)
            @php
                $ok = $f['activo'] && empty($f['errores']);
                // Curso finalizado: solo se puede descargar el XML de finalización
                $permitido = $puedeXml && (! $bloqueado || $tipo === 'fin');
            @endphp
            <li class="flex flex-wrap items-start justify-between gap-3 px-4 py-3 text-sm">
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-slate-800">{{ $f['titulo'] }}</p>
                    <p class="text-xs text-slate-500">{{ $f['detalle'] }}</p>
                    @if (!$f['activo'])
                        <p class="mt-1 text-xs text-slate-500">Disponible cuando termine el grupo
                            ({{ $curso->fecha_fin?->format('d/m/Y') }}).</p>
                    @elseif ($f['errores'])
                        <ul class="mt-1 space-y-0.5 text-xs text-amber-800">
                            @foreach ($f['errores'] as $err)
                                <li>· {{ $err }}</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-1 text-xs font-semibold text-emerald-700">Listo</p>
                    @endif
                </div>
                @if ($permitido)
                    <form method="POST" action="{{ route('curso.fundae.xml', [$curso, $tipo]) }}">
                        @csrf
                        <button
                            class="rounded-lg px-3 py-1.5 text-xs font-semibold {{ $ok ? 'bg-marca-800 text-white hover:bg-marca-900' : 'cursor-not-allowed border border-stone-200 bg-stone-50 text-slate-400' }}"
                            @disabled(!$ok)>Descargar XML</button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>

    <h3 class="mb-2 mt-5 text-xs font-semibold uppercase tracking-wide text-slate-500">Ficheros generados</h3>
    @forelse ($historial as $h)
        <div class="flex items-center justify-between gap-3 border-b border-stone-100 py-1.5 text-sm last:border-0">
            <span>
                <span class="font-medium text-slate-700">{{ $h->texto }}</span>
                <span class="text-xs text-slate-500">· {{ $h->fecha->format('d/m/Y H:i') }}</span>
            </span>
            <a href="{{ route('curso.fundae.xml.archivo', [$curso, $h->nombre]) }}"
                class="text-xs font-semibold text-marca-800 hover:underline">Descargar</a>
        </div>
    @empty
        <p class="text-xs text-slate-500">Todavía no se ha generado ninguno.</p>
    @endforelse
</x-interfaz.panel.tarjeta>