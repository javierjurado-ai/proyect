<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Permiso extends Model
{
    protected $table = 'permiso';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'permiso',
        'created_at',
        'updated_at',
        'tipo_peticion'
    ];

    protected $casts = [
    ];
}
