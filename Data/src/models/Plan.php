<?php
declare(strict_types=1);

namespace App\models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $table = 'planes';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}