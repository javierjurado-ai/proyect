@php
    $nombreCompleto = trim($persona->nombre . ' ' . $persona->primer_apellido . ' ' . $persona->segundo_apellido);
    $usuario = $persona->usuario;
    $lopd = strtoupper((string) ($persona->LOPD?->value ?? ($persona->LOPD ?? 'NO')));
    $genero = $persona->genero?->value ?? $persona->genero;

    // Roles de la persona como texto (TipoRol es un enum)
    $roles = $persona->roles
        ->map(fn($r) => $r->rol?->value ?? $r->rol)
        ->filter()
        ->unique()
        ->values();

    // Solo estos roles dan acceso a la aplicación (Rol::ROLES_DE_ACCESO)
    $rolesAcceso = $roles->intersect(\App\Models\Rol::ROLES_DE_ACCESO);
    $rolPrincipal = \App\Models\Rol::principal($persona->id);
@endphp

<x-interfaz.layout.app titulo="Persona {{ $nombreCompleto }}" :rol="$rol" :usuario="$nombre"
    :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="{{ $nombreCompleto }}"
        subtitulo="{{ $persona->DNI ?? ($persona->NIE ?? 'Sin documento') }} · {{ $roles->isNotEmpty() ? $roles->implode(', ') : 'Sin roles' }}">
        <x-slot:acciones>
            <a href="{{ url()->previous() }}"
                class="inline-flex items-center rounded-lg border border-slate-300 px-5 py-2 text-sm font-semibold text-slate-700 hover:bg-stone-50">
                Volver
            </a>
        </x-slot:acciones>
    </x-interfaz.panel.cabecera>

    @if (session('ok'))
        <div class="mb-4 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('ok') }}
        </div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif

    {{-- Datos personales --}}
    <x-interfaz.panel.tarjeta titulo="Datos personales">
        <dl class="grid grid-cols-2 gap-4 text-sm">
            <div>
                <dt class="text-slate-500">Nombre</dt>
                <dd class="font-semibold">{{ $persona->nombre ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Apellidos</dt>
                <dd>{{ trim($persona->primer_apellido . ' ' . $persona->segundo_apellido) ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">DNI</dt>
                <dd class="font-mono">{{ $persona->DNI ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">NIE</dt>
                <dd class="font-mono">{{ $persona->NIE ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Fecha de nacimiento</dt>
                <dd>{{ $persona->fecha_nacimiento?->format('d/m/Y') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Género</dt>
                <dd>{{ $genero ? ucfirst(strtolower((string) $genero)) : '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Nacionalidad</dt>
                <dd>{{ $persona->nacionalidad ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Nº Seguridad Social</dt>
                <dd class="font-mono">{{ $persona->numero_seguridad_social ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Email</dt>
                <dd>{{ $persona->email ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Teléfono</dt>
                <dd>{{ $persona->telefono ?? '—' }}</dd>
            </div>
            <div class="col-span-2">
                <dt class="text-slate-500">Dirección</dt>
                <dd>{{ $persona->direccion ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">LOPD</dt>
                <dd>
                    @if ($lopd === 'SI')
                        <span
                            class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800">Sí</span>
                    @else
                        <span
                            class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">No</span>
                    @endif
                </dd>
            </div>
        </dl>
    </x-interfaz.panel.tarjeta>

    {{-- Roles --}}
    <x-interfaz.panel.tarjeta titulo="Roles">
        @if ($roles->isNotEmpty())
            <div class="flex flex-wrap gap-2">
                @foreach ($roles as $r)
                    <span
                        class="rounded-full px-2.5 py-0.5 text-xs font-semibold
                        {{ in_array($r, \App\Models\Rol::ROLES_DE_ACCESO, true) ? 'bg-teal-100 text-teal-800' : 'bg-slate-200 text-slate-700' }}">
                        {{ ucfirst(strtolower($r)) }}
                    </span>
                @endforeach
            </div>
            <p class="mt-3 text-xs text-slate-500">
                Los roles en verde dan acceso a la aplicación.
            </p>
        @else
            <p class="text-sm text-slate-500">Esta persona no tiene roles asignados.</p>
        @endif
    </x-interfaz.panel.tarjeta>

    {{-- Usuario (solo si existe) --}}
    <x-interfaz.panel.tarjeta titulo="Usuario">
        @if ($usuario)
            <dl class="grid grid-cols-2 gap-4 text-sm">
                <div>
                    <dt class="text-slate-500">Nombre de usuario</dt>
                    <dd class="font-mono font-semibold">{{ $usuario->usuario }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Acceso a la aplicación</dt>
                    <dd>
                        @if ($rolPrincipal)
                            <span
                                class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800">
                                Entra como {{ ucfirst(strtolower($rolPrincipal)) }}
                            </span>
                        @else
                            <span
                                class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                                Sin rol de acceso
                            </span>
                        @endif
                    </dd>
                </div>
                <div class="col-span-2">
                    <dt class="text-slate-500">Roles con acceso</dt>
                    <dd class="mt-1 flex flex-wrap gap-2">
                        @forelse ($rolesAcceso as $r)
                            <span
                                class="rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-semibold text-teal-800">{{ ucfirst(strtolower($r)) }}</span>
                        @empty
                            <span class="text-slate-400">—</span>
                        @endforelse
                    </dd>
                </div>
            </dl>
            @if (!$rolPrincipal)
                <p class="mt-3 text-sm text-amber-700">
                    Tiene usuario, pero ninguno de sus roles permite entrar en la aplicación.
                </p>
            @endif
        @else
            <p class="text-sm text-slate-500">Esta persona no tiene usuario.</p>
        @endif
    </x-interfaz.panel.tarjeta>

    {{-- Participación en cursos --}}
    @if ($persona->cursoAlumno->isNotEmpty())
        <x-interfaz.panel.tarjeta titulo="Cursos como alumno">
            <x-tabla.tabla vacio="" :columnas="['Curso', 'Acción / Grupo', 'Inicio', 'Fin']">
                @foreach ($persona->cursoAlumno as $ca)
                    @php $c = $ca->curso; @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 text-slate-700">
                            @if ($c)
                                <a href="{{ route('curso.visualizar', $c) }}"
                                    class="font-medium text-teal-800 hover:underline">
                                    {{ $c->formacion?->nombre ?? 'Curso' }}
                                </a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-slate-700">
                            {{ $c ? $c->codigo_accion . '/' . $c->codigo_grupo : '—' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                            {{ $c?->fecha_inicio ? \Illuminate\Support\Carbon::parse($c->fecha_inicio)->format('d/m/Y') : '—' }}
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                            {{ $c?->fecha_fin ? \Illuminate\Support\Carbon::parse($c->fecha_fin)->format('d/m/Y') : '—' }}
                        </td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
        </x-interfaz.panel.tarjeta>
    @endif

    @if ($persona->cursoDocentes->isNotEmpty())
        <x-interfaz.panel.tarjeta titulo="Cursos como docente">
            <x-tabla.tabla vacio="" :columnas="['Curso', 'Acción / Grupo', 'Inicio', 'Fin']">
                @foreach ($persona->cursoDocentes as $cd)
                    @php $c = $cd->curso; @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 text-slate-700">
                            @if ($c)
                                <a href="{{ route('curso.visualizar', $c) }}"
                                    class="font-medium text-teal-800 hover:underline">
                                    {{ $c->formacion?->nombre ?? 'Curso' }}
                                </a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-slate-700">
                            {{ $c ? $c->codigo_accion . '/' . $c->codigo_grupo : '—' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                            {{ $c?->fecha_inicio ? \Illuminate\Support\Carbon::parse($c->fecha_inicio)->format('d/m/Y') : '—' }}
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                            {{ $c?->fecha_fin ? \Illuminate\Support\Carbon::parse($c->fecha_fin)->format('d/m/Y') : '—' }}
                        </td>
                    </tr>
                @endforeach
            </x-tabla.tabla>
        </x-interfaz.panel.tarjeta>
    @endif
    @include('administrador.tablaRegistroPersona', ['persona' => $persona])
</x-interfaz.layout.app>