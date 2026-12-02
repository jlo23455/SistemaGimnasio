<?php
declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as Capsule;
use Psr\Container\ContainerInterface;

$container->set(
    'eloquent',
    static function (ContainerInterface $c): Capsule {

        $capsule = new Capsule();

        $capsule->addConnection(
            $c->get('config_bd')
        );

        $capsule->setAsGlobal();
        $capsule->bootEloquent();

        return $capsule;
    }
);