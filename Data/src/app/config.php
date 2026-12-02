<?php
declare(strict_types=1);

$container->set('config_bd', static function (): array {

    $password = getenv('DB_PASSWORD');

    if ($password === false || $password === '') {
        $archivo = getenv('DB_PASSWORD_FILE')
            ?: '/run/secrets/db_password';

        if (!is_readable($archivo)) {
            throw new RuntimeException(
                'No se puede leer el secreto de MySQL'
            );
        }

        $password = rtrim(
            file_get_contents($archivo),
            "\r\n"
        );
    }

    $opciones = [];
    $ca = getenv('DB_SSL_CA');

    if ($ca !== false && $ca !== '') {
        if (!is_readable($ca)) {
            throw new RuntimeException(
                'No se encuentra el certificado SSL de MySQL'
            );
        }

        $opciones[PDO::MYSQL_ATTR_SSL_CA] = $ca;

        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $opciones[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
    }

    return [
        'driver' => 'mysql',
        'host' => getenv('DB_HOST') ?: 'db',
        'port' => (int) (getenv('DB_PORT') ?: 3306),
        'database' => getenv('DB_DATABASE') ?: 'db_gimnasios',
        'username' => getenv('DB_USERNAME') ?: 'root',
        'password' => $password,
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_0900_ai_ci',
        'prefix' => '',
        'options' => $opciones
    ];
});
