<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Persona de contacto en una empresa cliente
class EmpresaContacto extends Model
{
    protected $table = 'empresa_contacto';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = ['empresa_id', 'nombre', 'cargo', 'email', 'telefono', 'principal', 'observaciones'];

    protected $casts = ['principal' => 'boolean'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id', 'id');
    }
}
