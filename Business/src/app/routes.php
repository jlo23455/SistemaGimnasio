<?php
declare(strict_types=1);

use GuzzleHttp\Client;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

$app->get('/health', function (
    Request $request,
    Response $response
): Response {

    try {
        $cliente = new Client([
            'base_uri' => rtrim(
                getenv('DATA_URL') ?: 'http://data',
                '/'
            ) . '/',
            'timeout' => 5
        ]);

        $resultado = $cliente->get('health');

        $datos = json_decode(
            (string) $resultado->getBody(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (($datos['estado'] ?? '') !== 'ok') {
            throw new RuntimeException(
                'Data no esta disponible'
            );
        }

        $contenido = [
            'success' => true,
            'service' => 'Business',
            'data' => $datos
        ];

        $codigo = 200;

    } catch (Throwable $e) {
        error_log($e->getMessage());

        $contenido = [
            'success' => false,
            'service' => 'Business',
            'message' => 'Servicio de Datos no disponible'
        ];

        $codigo = 503;
    }

    $response->getBody()->write(
        json_encode($contenido, JSON_UNESCAPED_UNICODE)
    );

    return $response
        ->withHeader('Content-Type', 'application/json')
        ->withStatus($codigo);
});
require __DIR__ . '/routes_auth.php';

require __DIR__ . '/routes_planes.php';

require __DIR__ . '/routes_clientes.php';

require __DIR__ . '/routes_membresias.php';

require __DIR__ . '/routes_asistencias.php';
require __DIR__ . '/routes_entrenadores.php';
require __DIR__ . '/routes_ejercicios.php';
require __DIR__ . '/routes_rutinas.php';
