<?php
declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

$app->get(
    '/health',
    function (Request $request, Response $response)
        use ($container): Response {

        try {

            $bd = $container->get('eloquent');

            $total = $bd->getConnection()
                ->table('gimnasios')
                ->count();

            $datos = [
                'estado' => 'ok',
                'servicio' => 'Data',
                'gimnasios' => (int) $total
            ];

            $codigo = 200;

        } catch (Throwable $e) {

            error_log($e->getMessage());

            $datos = [
                'estado' => 'error',
                'servicio' => 'Data'
            ];

            $codigo = 503;
        }

        $response->getBody()->write(
            json_encode($datos, JSON_UNESCAPED_UNICODE)
        );

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus($codigo);
    }
);
$app->get('/api/roles/read', function ($request, $response) use ($container) {

    try {
        $container->get('eloquent');

        $roles = \App\models\Rol::query()
            ->orderBy('id')
            ->get();

        $datos = [
            'success' => true,
            'data' => $roles
        ];

        $codigo = 200;

    } catch (\Throwable $e) {
        error_log($e->getMessage());

        $datos = [
            'success' => false,
            'message' => 'Error al consultar roles'
        ];

        $codigo = 500;
    }

    $response->getBody()->write(
        json_encode($datos, JSON_UNESCAPED_UNICODE)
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

// Modulos de entrenamiento: los helpers se cargan antes de las rutas.
require __DIR__ . '/training_common.php';
require __DIR__ . '/routes_entrenadores.php';
require __DIR__ . '/routes_ejercicios.php';
require __DIR__ . '/routes_rutinas.php';
