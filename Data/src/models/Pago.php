<?php
declare(strict_types=1);

namespace App\models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
    protected $table = 'pagos';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}