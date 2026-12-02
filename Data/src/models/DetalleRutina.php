<?php
declare(strict_types=1);

namespace App\models;

use Illuminate\Database\Eloquent\Model;

class DetalleRutina extends Model
{
    protected $table = 'detalles_rutina';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}