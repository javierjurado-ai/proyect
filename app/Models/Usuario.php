<?php

namespace App\Models;

use App\Models\Enums\EstadoUsuario;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class Usuario extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $table = 'usuario';
    protected $primaryKey = 'id';
    public $timestamps = false;

    // La tabla usuario no tiene columna remember_token.
    // Sin esto, Auth::login($usuario, true) ("recordar") lanza error SQL.
    protected $rememberTokenName = false;

    protected $fillable = [
        'usuario',
        'contrasena',
        'persona_id',
        'estado_usuario'
    ];

    protected $hidden = ['contrasena'];

    protected $casts = [
        'contrasena' => 'hashed',
        'estado_usuario' => EstadoUsuario::class,
    ];

    // La columna de la contraseña se llama 'contrasena', no 'password'
    public function getAuthPassword()
    {
        return $this->contrasena;
    }

    // Laravel 11/12 usa este nombre al re-hashear la contraseña en el login
    public function getAuthPasswordName()
    {
        return 'contrasena';
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }
    public static function crearParaPersona(Persona $persona, string $usuario, string $contrasena, string $rol): self
    {
        return DB::transaction(function () use ($persona, $usuario, $contrasena, $rol) {
            $nuevo = static::create([
                'usuario'        => $usuario,
                'contrasena'     => $contrasena, // el cast 'hashed' la cifra
                'persona_id'     => $persona->id,
                'estado_usuario' => EstadoUsuario::Alta,
            ]);

            // El rol entra de alta
            $persona->roles()->syncWithoutDetaching([
                Rol::idDePersona($rol) => ['estado' => \App\Models\Enums\EstadoRol::Alta->value],
            ]);

            return $nuevo;
        });
    }
    
    public function tienePermiso(string $ruta): bool
{
    if ($this->permisosCache === null) {
        $this->esSuper = \App\Models\Rol::dePersona($this->persona_id)
            ->intersect(\App\Models\Rol::SIN_RESTRICCION)
            ->isNotEmpty();

        $this->permisosCache = $this->esSuper ? [] : \Illuminate\Support\Facades\DB::table('rol_persona')
            ->join('rol_permiso', 'rol_permiso.rol_id', '=', 'rol_persona.rol_id')
            ->join('permiso', 'permiso.id', '=', 'rol_permiso.permiso_id')
            ->where('rol_persona.persona_id', $this->persona_id)
            ->pluck('permiso.permiso')
            ->all();
    }

    return $this->esSuper || in_array($ruta, $this->permisosCache, true);
}
}
