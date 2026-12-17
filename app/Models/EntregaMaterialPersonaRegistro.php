<?php

namespace App\Models;

use App\Models\Enums\TipoRegistro;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntregaMaterialPersonaRegistro extends Model
{
    protected $table = 'entrega_material_persona_registro';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'tipo_registro',
        'fecha',
        'tiempo',
        'entrega_material_id',
        'persona_id'
    ];

    protected $casts = [
        'fecha' => 'date',
        'tipo_registro' => TipoRegistro::class,
    ];
    public function formacion(): BelongsTo
    {
        return $this->belongsTo(EntregaMaterial::class, 'entrega_material_id', 'id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }
}
