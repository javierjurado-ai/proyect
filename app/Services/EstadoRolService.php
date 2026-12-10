<?php

namespace App\Services;

use App\Models\Enums\EstadoRol;
use App\Models\Enums\TipoRol;
use App\Models\Persona;
use App\Models\Rol;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Alta y baja de alumnos y docentes.
 * La baja no borra nada: la persona conserva el rol y sus cursos, y en rol_persona.estado queda 'BAJA'.
 * Se puede dar de baja en cualquier momento, tenga cursos sin terminar o no;
 * mientras esté de baja no aparece para añadirla a cursos nuevos.
 */
class EstadoRolService
{
    /** Situaciones del filtro de los listados: '' (por defecto) = solo de alta */
    public const SITUACIONES = ['' => 'De alta', 'baja' => 'De baja', 'todos' => 'Todos'];

    /** Estado de ese rol concreto; null si la persona no tiene ese rol. */
    public function estado(Persona $persona, TipoRol $rol): ?EstadoRol
    {
        $fila = DB::table('rol_persona')
            ->where('persona_id', $persona->id)
            ->where('rol_id', Rol::idDePersona($rol))
            ->first(['estado']);

        return $fila ? (EstadoRol::tryFrom((string) $fila->estado) ?? EstadoRol::Alta) : null;
    }

    public function darDeBaja(Persona $persona, TipoRol $rol): void
    {
        $this->cambiar($persona, $rol, EstadoRol::Baja);
    }

    public function darDeAlta(Persona $persona, TipoRol $rol): void
    {
        $this->cambiar($persona, $rol, EstadoRol::Alta);
    }

    /** Subconsulta con los ids de las personas de baja en ese rol (para whereIn / whereNotIn). */
    public function idsDeBaja(TipoRol $rol): QueryBuilder
    {
        return DB::table('rol_persona')
            ->join('rol', 'rol.id', '=', 'rol_persona.rol_id')
            ->where('rol.rol', $rol->value)
            ->where('rol_persona.estado', EstadoRol::Baja->value)
            ->select('rol_persona.persona_id');
    }

    /** Aplica el filtro «Situación» de los listados: '' solo de alta, 'baja' solo de baja, 'todos' sin filtrar. */
    public function filtrarSituacion(Builder $personas, TipoRol $rol, string $situacion): Builder
    {
        return match ($situacion) {
            'baja'  => $personas->whereIn('id', $this->idsDeBaja($rol)),
            'todos' => $personas,
            default => $personas->whereNotIn('id', $this->idsDeBaja($rol)),
        };
    }

    /** Valor del filtro «Situación» que llega en la URL, ya limpio. */
    public function situacionDe(mixed $valor): string
    {
        return array_key_exists((string) $valor, self::SITUACIONES) ? (string) $valor : '';
    }

    /** Lanza un aviso si la persona está de baja en ese rol (para no añadirla a cursos). */
    public function comprobarDeAlta(Persona $persona, TipoRol $rol): void
    {
        if ($this->estado($persona, $rol) === EstadoRol::Baja) {
            throw new \DomainException(trim($persona->nombre . ' ' . $persona->primer_apellido)
                . ' está de baja como ' . mb_strtolower($rol->value) . '. Dale de alta antes de añadirle al curso.');
        }
    }

    /** Solo cambia el estado de un rol que la persona ya tiene (no se lo crea). */
    private function cambiar(Persona $persona, TipoRol $rol, EstadoRol $estado): void
    {
        if ($this->estado($persona, $rol) === null) {
            throw new \DomainException('Esta persona no tiene el rol de ' . mb_strtolower($rol->value) . '.');
        }

        DB::table('rol_persona')
            ->where('persona_id', $persona->id)
            ->where('rol_id', Rol::idDePersona($rol))
            ->update(['estado' => $estado->value]);
    }
}
