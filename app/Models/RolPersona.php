<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RolPersona extends Model
{
    protected $table = 'rol_persona';
    protected $primaryKey = 'id';
    public $timestamps = false;

    // Una empresa puede tener varios roles 
    protected $fillable = [
        'persona_id',
        'rol_id',
        'estado',
    ];

    protected $casts = [
    ];

    public function persona(): BelongsTo
    {   
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }
    public function usuario(): HasOne
{
    return $this->hasOne(Usuario::class, 'persona_id', 'id');
}
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_id', 'id');
    }
    public function rol(): BelongsTo
{
    return $this->belongsTo(Rol::class, 'rol_id', 'id');
}
}
