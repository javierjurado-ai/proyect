<?php

namespace App\Models\Enums;

// Cómo se cobra el alquiler de un artículo
enum AlquilerPor: string
{
    case Curso = 'CURSO'; // precio fijo por unidad y curso
    case Dia   = 'DIA';   // precio por unidad y día de clase

    public function texto(): string
    {
        return match ($this) {
            self::Curso => 'por curso completo',
            self::Dia   => 'por día de clase',
        };
    }
}
