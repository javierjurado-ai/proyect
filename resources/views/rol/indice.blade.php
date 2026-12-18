<x-interfaz.layout.app titulo="Roles" :rol="$rol" :usuario="$nombre" :contadores="$contadores ?? []">

    <x-interfaz.panel.cabecera titulo="Roles" :subtitulo="$roles->count() . ' ' . ($roles->count() === 1 ? 'rol' : 'roles')" />

    @if (session('exito'))
        <div class="mb-4 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-900">
            {{ session('exito') }}
        </div>
    @endif

    <form method="POST" action="{{ route('rol.guardar') }}"
        class="mb-6 flex items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">
        @csrf
        <div class="flex-1">
            <label for="nuevo-rol" class="mb-1 block text-xs font-medium text-slate-700">Nuevo rol</label>
            <select id="nuevo-rol" name="rol"
                class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-marca-700">
                <option value="">Selecciona...</option>
                @foreach ($tiposRol as $tipo)
                    <option value="{{ $tipo }}" @selected(old('rol') === $tipo)>{{ $tipo }}</option>
                @endforeach
            </select>
            @error('rol')
                <p class="mt-1 text-xs text-red-700">{{ $message }}</p>
            @enderror
        </div>
        <button type="submit"
            class="rounded-lg bg-marca-800 px-5 py-2 text-sm font-semibold text-white hover:bg-marca-900">
            Añadir
        </button>
    </form>

    <x-interfaz.panel.tarjeta titulo="Listado de roles">
        @include('rol.tabla')
    </x-interfaz.panel.tarjeta>

</x-interfaz.layout.app>