<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class RolPermiso extends Model
{
    protected $table = 'rol_permiso';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'rol_id',
        'permiso_id',
    ];

    protected $casts = [
    ];
    // Roles de la persona (tabla intermedia rol_persona; estado ALTA/BAJA de cada rol)
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_id', 'id');
    }

    // Coordinador de este comercial (persona_id del comercial → id del coordinador)
    public function permisos(): BelongsToMany
    {
        return $this->BelongsToMany(Permiso::class, 'permiso_id', 'id');
    }
    public function rol(): BelongsTo
    {
        return $this->BelongsTo(Rol::class, 'rol_id', 'id');
    }

    // Coordinador de este comercial (persona_id del comercial → id del coordinador)
    public function permiso(): BelongsTo
    {
        return $this->BelongsTo(Permiso::class, 'permiso_id', 'id');
    }
}
