<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PiezaDestino extends Model
{
    protected $table = 'pieza_destinos';
    protected $guarded = ['id'];
    public function pieza() { return $this->belongsTo(Pieza::class); }
}
