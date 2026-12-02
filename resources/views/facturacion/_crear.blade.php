{{-- Botón "Crear borrador" con selector de serie. Variables: $accion (URL), $series, $texto, $empresaId (opcional) --}}
<form method="POST" action="{{ $accion }}" class="flex flex-wrap items-center justify-end gap-2">
    @csrf
    @isset($empresaId)<input type="hidden" name="empresa_id" value="{{ $empresaId }}">@endisset
    <select name="serie_factura_id" aria-label="Serie" class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs">
        @foreach ($series as $idSerie => $nombreSerie)
            <option value="{{ $idSerie }}">{{ \Illuminate\Support\Str::before($nombreSerie, ' ·') }}</option>
        @endforeach
    </select>
    <button type="submit" class="rounded-lg bg-marca-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-marca-900">{{ $texto ?? 'Crear borrador' }}</button>
</form>
