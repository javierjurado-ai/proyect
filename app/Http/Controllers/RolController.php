<?php

namespace App\Http\Controllers;

use App\Models\Enums\TipoRol;
use App\Models\Permiso;
use App\Models\Persona;
use App\Models\Rol;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class RolController
{
    public function indice()
    {
        ['rol' => $rol, 'nombre' => $nombre] = $this->datosUsuario();

        return view('rol.indice', [
            'roles'       => Rol::whereNotNull('rol')->with('permisos')->orderBy('rol')->get(),
            'tiposRol'    => array_map(fn ($t) => $t->value, TipoRol::cases()),
            'rol'         => $rol,
            'nombre'      => $nombre,
        ]);
    }

    public function guardar(Request $request)
    {
        $datos = $request->validate([
            'rol' => ['required', Rule::enum(TipoRol::class), 'unique:rol,rol'],
        ]);

        Rol::create(['rol' => $datos['rol'], 'rol_empresa' => null]);

        return redirect()->route('rol.indice')->with('exito', 'Rol añadido.');
    }

    public function permisos(Rol $rol)
    {
        ['rol' => $rolUsuario, 'nombre' => $nombre] = $this->datosUsuario();

        return view('rol.permisos', [
            'rolEditar'  => $rol,
            'permisos'   => Permiso::orderBy('permiso')->get(),
            'asignados'  => $rol->permisos()->pluck('permiso.id')->all(),
            'rol'        => $rolUsuario,
            'nombre'     => $nombre,
        ]);
    }

    public function sincronizarPermisos(Request $request, Rol $rol)
    {
        $datos = $request->validate([
            'permisos'   => ['array'],
            'permisos.*' => ['integer', 'exists:permiso,id'],
        ]);

        $rol->permisos()->sync($datos['permisos'] ?? []);

        return redirect()->route('rol.indice')->with('exito', 'Permisos del rol actualizados.');
    }
     private function datosUsuario(): array
    {
        $personaId = Auth::user()->persona_id;

        $rol     = Rol::principal($personaId);
        $persona = Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId);

        $nombre = collect([$persona?->nombre, $persona?->primer_apellido, $persona?->segundo_apellido])
            ->filter()
            ->implode(' ');

        return compact('rol', 'nombre');
    }
}
