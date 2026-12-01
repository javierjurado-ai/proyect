<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\ComunicacionFundae;
use App\Models\Enums\Tipo;
use Illuminate\Validation\Rule;

class ComunicacionFundaeController extends Controller
{
    // Las comunicaciones van dentro de cada curso: aquí solo se lleva a los cursos con alguna pendiente
    public function index()
    {
        return redirect()->route('curso.crearTablaCurso', ['fundae' => 'pendientes']);
    }

    public function listarComunicacionesFundae()
    {
        return response()->json(ComunicacionFundae::all());
    }
    public function obtenerComunicacionFundaePorID($id)
    {
        $comunicaciones = ComunicacionFundae::findOrFail($id);

        return response()->json($comunicaciones, 200);
    }
    public function agregarComunicacionFundae(Request $request)
    {
        $datos = $request->validate([
            'curso_id' => ['required', 'integer', 'exists:curso,id'],
            'tipo' => ['required', Rule::enum(Tipo::class)],
            'fecha_limite' => ['required', 'date'],
            'fecha_envio' => ['required', 'date'],
        ]);

        return response()->json(ComunicacionFundae::create($datos), 201);
    }

    public function actualizarComunicacionFundae($id, Request $request)
    {
        $comunicacion = ComunicacionFundae::findOrFail($id);

        $datos = $request->validate([
            'curso_id'      => ['required', 'integer', 'exists:curso,id'],
            'tipo'          => ['required', Rule::enum(Tipo::class)],
            'fecha_limite'  => ['required', 'date'],
            'fecha_envio'   => ['required', 'date'],
        ]);

        $comunicacion->update($datos);

        return response()->json($comunicacion, 200);
    }

    public function eliminarComunicacionFundae($id)
    {
        $comunicaciones = ComunicacionFundae::findOrFail($id);

        $comunicaciones->delete();

        return response()->json(['mensaje' => 'comunicacion fundae eliminada'], 200);
    }
}