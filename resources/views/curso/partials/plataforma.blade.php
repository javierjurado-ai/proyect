{{-- Acceso a la plataforma de teleformación o al aula virtual, para los controles de FUNDAE --}}
@php
    $aula = $coordinacion['aulaVirtual'] ?? null;
    $editablePlat = ! $curso->estaCerrado() && $coordinacion['estado']->value !== 'CANCELADO';
    $campoPlat = 'w-full rounded-lg border border-stone-300 px-3 py-2 text-sm';
    $necesita = $curso->tieneTeleformacion() || $aula;
@endphp

@if ($necesita)
    <x-interfaz.panel.tarjeta titulo="Acceso a la plataforma" class="mt-6">
        <p class="mb-3 text-xs text-slate-500">
            FUNDAE puede hacer controles mientras dura el curso: necesita entrar en la plataforma
            {{ $curso->tieneTeleformacion() ? 'de teleformación' : 'del aula virtual' }} con un usuario de consulta.
        </p>

        @if ($aula && ! $aula->accesoCompleto())
            <p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">Falta {{ ! filled($aula->url_plataforma) ? 'la dirección' : 'el usuario' }} de acceso para los controles.</p>
        @elseif (! $aula)
            <p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">Todavía no hay datos de acceso.</p>
        @endif

        <form method="POST" action="{{ route('curso.plataforma.guardar', $curso) }}" class="space-y-3">
            @csrf
            <label class="block text-sm">
                <span class="mb-1 block text-xs font-semibold text-slate-600">Plataforma o medio *</span>
                <input name="medio" maxlength="100" required value="{{ old('medio', $aula?->medio) }}" placeholder="Moodle, Zoom, Teams…" class="{{ $campoPlat }}" @disabled(! $editablePlat)>
            </label>
            <label class="block text-sm">
                <span class="mb-1 block text-xs font-semibold text-slate-600">Dirección de acceso *</span>
                <input type="url" name="url_plataforma" maxlength="255" required value="{{ old('url_plataforma', $aula?->url_plataforma) }}" placeholder="https://campus.ejemplo.es" class="{{ $campoPlat }}" @disabled(! $editablePlat)>
            </label>
            <div class="grid grid-cols-2 gap-3">
                <label class="block text-sm">
                    <span class="mb-1 block text-xs font-semibold text-slate-600">Usuario para controles</span>
                    <input name="usuario_control" maxlength="100" autocomplete="off" value="{{ old('usuario_control', $aula?->usuario_control) }}" class="{{ $campoPlat }}" @disabled(! $editablePlat)>
                </label>
                <label class="block text-sm">
                    <span class="mb-1 block text-xs font-semibold text-slate-600">Clave</span>
                    <input type="password" name="clave_control" maxlength="200" autocomplete="new-password"
                           placeholder="{{ $aula?->clave_control ? 'Guardada (en blanco, no cambia)' : '' }}" class="{{ $campoPlat }}" @disabled(! $editablePlat)>
                </label>
            </div>
            @if ($aula?->claveIlegible())
                {{-- Se cifró con otro APP_KEY (otra copia de la BD o clave regenerada): no se puede mostrar --}}
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">
                    La clave guardada no se puede leer (se cifró con otra clave de la aplicación).
                    Escríbela de nuevo para sustituirla.
                </p>
            @endif
            @if ($aula?->clave_control)
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <details>
                        <summary class="cursor-pointer font-semibold text-marca-800">Ver la clave guardada</summary>
                        <code class="mt-1 inline-block rounded bg-stone-100 px-2 py-1 text-sm">{{ $aula->clave_control }}</code>
                    </details>
                    @if ($editablePlat)
                        <label class="flex items-center gap-1 text-slate-600"><input type="checkbox" name="borrar_clave" value="1" class="h-4 w-4"> Borrar la clave</label>
                    @endif
                </div>
            @endif
            <div class="grid grid-cols-2 gap-3">
                <label class="block text-sm">
                    <span class="mb-1 block text-xs font-semibold text-slate-600">Persona de contacto</span>
                    <input name="contacto" maxlength="100" value="{{ old('contacto', $aula?->contacto) }}" class="{{ $campoPlat }}" @disabled(! $editablePlat)>
                </label>
                <label class="block text-sm">
                    <span class="mb-1 block text-xs font-semibold text-slate-600">Teléfono</span>
                    <input name="telefono" maxlength="9" inputmode="numeric" value="{{ old('telefono', $aula?->telefono) }}" class="{{ $campoPlat }}" @disabled(! $editablePlat)>
                </label>
            </div>
            @if ($editablePlat)
                <button class="rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">Guardar acceso</button>
            @endif
        </form>
    </x-interfaz.panel.tarjeta>
@endif
