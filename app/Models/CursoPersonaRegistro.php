<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CursoPersonaRegistro extends Model
{
    protected $table = 'curso_persona_registro';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'tipo_registro',
        'fecha',
        'tiempo',
        'curso_id',
        'persona_id'
    ];

    protected $casts = [
        'fecha' => 'date',
    ];
}
