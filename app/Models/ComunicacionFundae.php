<?php

namespace App\Models;

use App\Models\Enums\Tipo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComunicacionFundae extends Model
{
    protected $table = 'comunicacion_fundae';
    public $timestamps = false;
    protected $primaryKey = 'id';
    protected $keyType = 'int';

    // 'referencia' ya no existe en la BD
    protected $fillable = [
        'curso_id',
        'tipo',
        'fecha_limite',
        'fecha_envio',
        'detalle',
        'justificante',
        'persona_id',
    ];

    protected $casts = [
        'tipo'         => Tipo::class,
        'fecha_limite' => 'date',
        'fecha_envio'  => 'date',
    ];

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id', 'id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id');
    }

    public function enviada(): bool
    {
        return $this->fecha_envio !== null;
    }

    // [texto, color] para la etiqueta: enviada, vencida, urgente (3 días o menos) o pendiente
    public function situacion(): array
    {
        if ($this->enviada()) {
            return ['Enviada el ' . $this->fecha_envio->format('d/m/Y'), 'verde'];
        }
        if (! $this->fecha_limite) {
            return ['Pendiente', 'ambar'];
        }
        $dias = (int) today()->diffInDays($this->fecha_limite, false);

        return match (true) {
            $dias < 0  => ['Vencida el ' . $this->fecha_limite->format('d/m/Y'), 'rojo'],
            $dias === 0 => ['Vence hoy', 'rojo'],
            $dias <= 3 => ['Vence en ' . $dias . ($dias === 1 ? ' día' : ' días'), 'ambar'],
            default    => ['Antes del ' . $this->fecha_limite->format('d/m/Y'), 'azul'],
        };
    }

    public function tipoTexto(): string
    {
        return match ($this->tipo?->value) {
            'INICIO'       => 'Inicio del grupo',
            'MODIFICACION' => 'Modificación',
            'FINALIZACION' => 'Finalización',
            'CANCELACION'  => 'Cancelación',
            default        => 'Comunicación',
        };
    }
}