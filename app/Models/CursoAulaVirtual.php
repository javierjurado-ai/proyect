<?php

namespace App\Models;

use App\Casts\CifradoTolerante;
use App\Models\Enums\LOPD;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CursoAulaVirtual extends Model
{
    protected $table = 'curso_aula_virtual';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'curso_id',
        'medio',
        'conexion',
        'contacto',
        'telefono',
        'bimodal',
        'sin_participantes_en_centro',
        'sin_docentes_en_centro',
        'url_plataforma',
        'usuario_control',
        'clave_control',
    ];

    // La clave de acceso para los controles de FUNDAE nunca se guarda en claro
    protected $hidden = ['clave_control'];
    protected $casts = [
        'bimodal'   => LOPD::class,
        'sin_participantes_en_centro' => LOPD::class,
        'sin_docentes_en_centro' => LOPD::class,
        // Cifrada; si se cifró con otro APP_KEY se lee como null en vez de dar error 500
        'clave_control' => CifradoTolerante::class,
    ];
   
   public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id', 'id');
    }

    // Lo que necesita un control de FUNDAE para entrar: dirección y usuario (la clave puede darse aparte)
    public function accesoCompleto(): bool
    {
        return filled($this->url_plataforma) && filled($this->usuario_control);
    }

    // Hay una clave guardada pero se cifró con otro APP_KEY: hay que volver a escribirla
    public function claveIlegible(): bool
    {
        return CifradoTolerante::ilegible($this, 'clave_control');
    }
}
