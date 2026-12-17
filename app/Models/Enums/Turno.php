<?php

namespace App\Models\Enums;

enum Turno: string
{
    case Manana = 'MAÑANA';
    case Tarde = 'TARDE';
    case Partido = 'PARTIDO';
    case Mixto = 'MIXTO';     // días concretos con horarios distintos (el horario de cada día está en curso_calendario)
}