<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Hoja de recibí del material firmada por los alumnos (escaneada)
class RecibiMaterial extends Model
{
    protected $table = 'recibi_material';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = ['curso_id', 'documento', 'fecha_firma', 'observaciones', 'subido_por', 'fecha_subida'];

    protected $casts = ['fecha_firma' => 'date', 'fecha_subida' => 'datetime'];

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id', 'id');
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'subido_por', 'id');
    }
}
