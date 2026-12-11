{{-- Cuentas de cotización de la empresa (FUNDAE 2026: cada participante va con la suya, dada de alta en FUNDAE) --}}
@php
    $cuentas = $empresa->ccc;
    $campo = 'w-full rounded-lg border border-stone-300 px-3 py-2 text-sm';
@endphp

<div class="mt-6">
<x-interfaz.panel.tarjeta titulo="Cuentas de cotización">
    <p class="mb-4 text-sm text-slate-500">
        FUNDAE comprueba en la Seguridad Social que cada participante es trabajador de la empresa: su cuenta de cotización
        tiene que estar aquí y dada de alta en la aplicación de FUNDAE. Si la empresa tiene una sola, se asigna sola a sus alumnos.
    </p>

    @if (session('ok_ccc'))
        <div class="mb-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ session('ok_ccc') }}</div>
    @endif
    @if (session('error_ccc'))
        <div role="alert" class="mb-3 rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800">{{ session('error_ccc') }}</div>
    @endif
    @if ($errors->has('ccc'))
        <div role="alert" class="mb-3 rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800">{{ $errors->first('ccc') }}</div>
    @endif

    @if ($cuentas->isEmpty())
        <p class="mb-4 text-sm text-amber-800">La empresa no tiene cuentas de cotización: sin ellas no se pueden completar los datos de sus alumnos para FUNDAE.</p>
    @else
        <x-tabla.tabla vacio="" :columnas="['Cuenta', 'Provincia', 'Alta en FUNDAE', ['Alumnos', 'right'], '']">
            @foreach ($cuentas as $cc)
                <tr class="hover:bg-stone-50">
                    <td class="px-4 py-3 font-mono text-slate-900">{{ $cc->formateada() }}</td>
                    <td class="px-4 py-3 text-slate-700">{{ $cc->provincia ?: '—' }}</td>
                    <td class="px-4 py-3">
                        @if ($cc->dadaDeAlta())
                            <x-interfaz.panel.etiqueta color="verde">Dada de alta</x-interfaz.panel.etiqueta>
                        @else
                            <x-interfaz.panel.etiqueta color="ambar">Pendiente</x-interfaz.panel.etiqueta>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right text-slate-700">{{ $cc->alumnos_count }}</td>
                    <td class="px-4 py-3 text-right">
                        @if ($puedeEditarCcc)
                            <div class="flex justify-end gap-3">
                                <form method="POST" action="{{ route('empresa.ccc.alta', [$empresa, $cc]) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="alta_fundae" value="{{ $cc->dadaDeAlta() ? 'NO' : 'SI' }}">
                                    <button class="text-xs font-semibold text-marca-800 hover:underline">
                                        {{ $cc->dadaDeAlta() ? 'Marcar pendiente' : 'Marcar dada de alta' }}
                                    </button>
                                </form>
                                @if ($cc->alumnos_count === 0)
                                    <form method="POST" action="{{ route('empresa.ccc.eliminarccc', [$empresa, $cc]) }}"
                                          onsubmit="return confirm('¿Borrar la cuenta {{ $cc->formateada() }}?')">
                                        @csrf @method('DELETE')
                                        <button class="text-xs font-semibold text-red-700 hover:underline">Borrar</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-tabla.tabla>
    @endif

    @if ($puedeEditarCcc)
        <form method="POST" action="{{ route('empresa.ccc.guardarccc', $empresa) }}" class="mt-4 grid grid-cols-1 items-end gap-3 border-t border-stone-200 pt-4 sm:grid-cols-4">
            @csrf
            <label class="text-xs text-slate-600 sm:col-span-2">Código de cuenta de cotización (11 dígitos)
                <input name="ccc" value="{{ old('ccc') }}" required maxlength="20" placeholder="28 1234567 89" inputmode="numeric" class="{{ $campo }} font-mono">
            </label>
            <label class="text-xs text-slate-600">Provincia
                <input name="provincia" value="{{ old('provincia', $empresa->provincia) }}" maxlength="45" class="{{ $campo }}">
            </label>
            <label class="flex items-center gap-2 text-xs text-slate-600">
                <input type="checkbox" name="alta_fundae" value="SI" @checked(old('alta_fundae') === 'SI') class="rounded border-stone-300">
                Ya dada de alta en FUNDAE
            </label>
            <div class="sm:col-span-4">
                <button class="rounded-lg bg-marca-800 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-900">Añadir cuenta</button>
            </div>
        </form>
    @endif
</x-interfaz.panel.tarjeta>
</div>
