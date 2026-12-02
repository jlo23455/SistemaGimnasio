<?php
declare(strict_types=1);

namespace App\models;

use Illuminate\Database\Eloquent\Model;

class Gimnasio extends Model
{
    protected $table = 'gimnasios';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}