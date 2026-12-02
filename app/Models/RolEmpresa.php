<?php

namespace App\Models;

use App\Models\Enums\RolEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class EmpresaRol extends Model
{
    protected $table = 'rol_empresa';
    protected $primaryKey = 'id';
    public $timestamps = false;

    // Una empresa puede tener varios roles 
    protected $fillable = [
        'empresa_id',
        'rol_id',
    ];

    protected $casts = [
    ];

    public function empresa(): BelongsTo
    {   
        return $this->belongsTo(Empresa::class, 'empresa_id', 'id');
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
