<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PiezaIdentificacion extends Model
{
    protected $table = 'pieza_identificaciones';
    protected $guarded = ['id'];
    protected $casts = ['candidatos' => 'array', 'respuesta_json' => 'array', 'confirmada' => 'boolean'];
}
