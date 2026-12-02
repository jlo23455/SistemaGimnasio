<?php
declare(strict_types=1);

namespace App\models;

use Illuminate\Database\Eloquent\Model;

class Entrenador extends Model
{
    protected $table = 'entrenadores';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}