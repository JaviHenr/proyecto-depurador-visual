<?php

namespace App\Models\Aula;

use Illuminate\Database\Eloquent\Model;

class EvaluacionDocente extends Model
{
    protected $table = 'evaluacion_docente';

    protected $casts = [
        'calificacion' => 'decimal:1',
        'revision' => 'integer',
    ];
}
