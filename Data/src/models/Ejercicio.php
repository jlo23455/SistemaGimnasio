<?php
declare(strict_types=1);

namespace App\models;

use Illuminate\Database\Eloquent\Model;

class Ejercicio extends Model
{
    protected $table = 'ejercicios';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}