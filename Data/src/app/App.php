<?php
declare(strict_types=1);

use DI\Container;
use Slim\Factory\AppFactory;

require __DIR__ . '/../../vendor/autoload.php';

$container = new Container();

AppFactory::setContainer($container);

$app = AppFactory::create();

$app->addBodyParsingMiddleware();

require __DIR__ . '/config.php';
require __DIR__ . '/eloquent.php';
require __DIR__ . '/routes.php';

$app->addErrorMiddleware(true, true, true);

$app->run();