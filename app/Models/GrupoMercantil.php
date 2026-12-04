<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;


class GrupoMercantil extends Model
{
    protected $table = 'grupo_mercantil';
    public $timestamps = false;

    protected $fillable = ['nombre'];

    public function empresas(): HasMany
    {
        return $this->hasMany(Empresa::class, 'grupo_mercantil_id', 'id');
    }
}
