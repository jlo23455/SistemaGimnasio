<?php
declare(strict_types=1);

$container->set('config_bd', static function (): array {

    $archivo = getenv('DB_PASSWORD_FILE')
        ?: '/run/secrets/db_password';

    if (!is_readable($archivo)) {
        throw new RuntimeException(
            'No se puede leer el secreto de MySQL'
        );
    }

    return [
        'driver' => 'mysql',
        'host' => getenv('DB_HOST') ?: 'db',
        'port' => 3306,
        'database' => getenv('DB_DATABASE')
            ?: 'db_gimnasios',
        'username' => getenv('DB_USERNAME') ?: 'root',
        'password' => rtrim(
            file_get_contents($archivo),
            "\r\n"
        ),
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_0900_ai_ci',
        'prefix' => ''
    ];
});