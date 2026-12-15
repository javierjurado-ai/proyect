<?php

namespace App\Models;

use App\Models\Enums\TipoRegistro;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormacionPersonaRegistro extends Model
{
    protected $table = 'formacion_persona_registro';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'tipo_registro',
        'fecha',
        'tiempo',
        'formacion_id',
        'persona_id'
    ];

    protected $casts = [
        'fecha' => 'date',
        'tipo_registro' => TipoRegistro::class,
    ];
    public function formacion(): BelongsTo
    {
        return $this->belongsTo(Formacion::class, 'formacion_id', 'id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }
}
