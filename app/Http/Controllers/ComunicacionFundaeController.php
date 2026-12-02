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

}