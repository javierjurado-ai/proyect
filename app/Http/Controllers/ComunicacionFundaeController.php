<?php

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;
class ComunicacionFundaeController extends Controller
{
    // Las comunicaciones van dentro de cada curso: aquí solo se lleva a los cursos con alguna pendiente
    public function indice()
    {
        return redirect()->route('curso.crearTablaCurso', ['fundae' => 'pendientes']);
    }

}