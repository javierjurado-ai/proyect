<?php

namespace App\Models;

use App\Models\Enums\TipoRegistro;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmpresaPersonaRegistro extends Model
{
    protected $table = 'empresa_persona_registro';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'tipo_registro',
        'fecha',
        'tiempo',
        'empresa_id',
        'persona_id'
    ];

    protected $casts = [
        'fecha' => 'date',
        'tipo_registro' => TipoRegistro::class,
    ];
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id', 'id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }
}
