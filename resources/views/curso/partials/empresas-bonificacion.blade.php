{{-- Límites de FUNDAE y bonificación de una empresa del curso (cálculo de BonificacionService) --}}
@php
    $euros = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $pct = fn ($n) => rtrim(rtrim(number_format((float) $n, 1, ',', ''), '0'), ',') . ' %';
@endphp

@if ($calculo)
    @php
        $hayErrores = (bool) $calculo['errores'];
        $hayAvisos = (bool) $calculo['avisos'];
        $credito = $calculo['credito'];
    @endphp
    <div class="mt-3 rounded-lg border p-3 text-xs {{ $hayErrores ? 'border-red-200 bg-red-50' : ($hayAvisos ? 'border-amber-200 bg-amber-50' : 'border-emerald-200 bg-emerald-50') }}">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <p class="font-semibold uppercase tracking-wide text-slate-600">
                Bonificación FUNDAE · {{ $cerrado ? 'fijada al cerrar' : 'estimada' }}
            </p>
            @if ($hayErrores)
                <x-interfaz.panel.etiqueta color="rojo">Fuera de límites</x-interfaz.panel.etiqueta>
            @elseif ($hayAvisos)
                <x-interfaz.panel.etiqueta color="ambar">Recortada</x-interfaz.panel.etiqueta>
            @else
                <x-interfaz.panel.etiqueta color="verde">Dentro de límites</x-interfaz.panel.etiqueta>
            @endif
        </div>

        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 sm:grid-cols-4">
            <div>
                <dt class="text-slate-500">Coste de la formación</dt>
                <dd class="font-semibold text-slate-900">{{ $euros($calculo['coste']) }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Máx. por módulos ({{ $calculo['alumnos'] }} {{ $calculo['alumnos'] === 1 ? 'alumno' : 'alumnos' }}{{ $cerrado ? ' que finalizan' : '' }})</dt>
                <dd class="font-semibold text-slate-900">{{ $euros($calculo['maximo_modulos']) }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Bonificable</dt>
                <dd class="font-semibold text-emerald-800">{{ $euros($calculo['bonificable']) }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">A cargo de la empresa</dt>
                <dd class="font-semibold text-slate-900">{{ $euros($calculo['a_cargo_empresa']) }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Organización (máx. {{ $pct($calculo['organizacion_max']) }})</dt>
                <dd class="text-slate-900">{{ $euros($calculo['declarable']['organizacion'] + $calculo['exceso']['organizacion']) }}
                    @if ($calculo['exceso']['organizacion'] > 0)<span class="text-red-700">· {{ $euros($calculo['exceso']['organizacion']) }} de más</span>@endif
                </dd>
            </div>
            <div>
                <dt class="text-slate-500">Indirectos (máx. 10 %)</dt>
                <dd class="text-slate-900">{{ $euros($calculo['declarable']['indirectos'] + $calculo['exceso']['indirectos']) }}
                    @if ($calculo['exceso']['indirectos'] > 0)<span class="text-red-700">· {{ $euros($calculo['exceso']['indirectos']) }} de más</span>@endif
                </dd>
            </div>
            <div>
                <dt class="text-slate-500">Cofinanciación{{ $calculo['cofinanciacion'] !== null ? ' (mín. ' . $pct($calculo['cofinanciacion']) . ')' : '' }}</dt>
                <dd class="text-slate-900">{{ $calculo['aportacion_pct'] !== null ? $pct($calculo['aportacion_pct']) . ' aportado' : '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Crédito {{ $calculo['anio'] }} disponible</dt>
                <dd class="text-slate-900">{{ $credito['registrado'] ? $euros(max(0, $credito['disponible'])) : 'Sin registrar' }}</dd>
            </div>
        </dl>

        @if ($hayErrores || $hayAvisos)
            <ul class="mt-2 list-disc space-y-0.5 pl-4 {{ $hayErrores ? 'text-red-800' : 'text-amber-900' }}">
                @foreach ($calculo['errores'] as $texto)<li>{{ $texto }}</li>@endforeach
                @foreach ($calculo['avisos'] as $texto)<li>{{ $texto }}</li>@endforeach
            </ul>
        @endif
    </div>
@endif
