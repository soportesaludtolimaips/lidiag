<?php

namespace App\Models\Configuracion;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConfigEspecialidad extends Model
{
    use HasFactory;

    protected $table = 'config_especialidades';

    protected $fillable = [
        'especialidad',
        'estado',
    ];

    protected $casts = [
        'estado' => 'boolean',
    ];

    /**
     * Usuarios asociados a esta especialidad.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'especialidad_id');
    }
}
