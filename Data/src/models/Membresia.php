<?php
declare(strict_types=1);

namespace App\models;

use Illuminate\Database\Eloquent\Model;

class Membresia extends Model
{
    protected $table = 'membresias';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}