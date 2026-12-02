<?php
declare(strict_types=1);

namespace App\models;

use Illuminate\Database\Eloquent\Model;

class Asistencia extends Model
{
    protected $table = 'asistencias';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}