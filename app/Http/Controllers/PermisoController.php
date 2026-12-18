<?php

namespace App\Http\Controllers;

use App\Models\Permiso;
use App\Models\Persona;
use App\Models\Rol;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PermisoController
{
    use Concerns\DatosUsuario;
    public function indice()
    {
        ['rol' => $rol, 'nombre' => $nombre] = $this->datosUsuario();

        return view('permiso.indice', [
            'permisos' => Permiso::orderBy('permiso')->get(),
            'rol'      => $rol,
            'nombre'   => $nombre,
        ]);
    }

    public function guardar(Request $request)
    {
        $datos = $request->validate([
            'permiso' => ['required', 'string', 'max:100', 'unique:permiso,permiso'],
        ]);

        Permiso::create($datos);

        return redirect()->route('permiso.indice')->with('exito', 'Permiso añadido.');
    }
    public function actualizar(Request $request, Permiso $permiso)
    {
        $datos = $request->validate([
            'permiso' => ['required', 'string', 'max:100', 'unique:permiso,permiso,' . $permiso->id],
        ]);

        $permiso->update($datos);

        return redirect()->route('permiso.indice')->with('exito', 'Permiso actualizado.');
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
