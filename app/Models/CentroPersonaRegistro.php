<?php

namespace App\Models;

use App\Models\Enums\TipoRegistro;
use Illuminate\Database\Eloquent\Model;

class CentroPersonaRegistro extends Model
{
     protected $table = 'centro_persona_registro';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'tiempo',
        'tipo_registro',
        'persona_id',
        'centro_id'

    ];

    protected $casts = [
        'fecha' => 'date',
        'tipo_registro' => TipoRegistro::class,
    ];
}
