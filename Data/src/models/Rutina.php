<?php
declare(strict_types=1);

namespace App\models;

use Illuminate\Database\Eloquent\Model;

class Rutina extends Model
{
    protected $table = 'rutinas';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}