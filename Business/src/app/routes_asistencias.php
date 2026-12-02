<?php
declare(strict_types=1);

use App\middleware\JwtMiddleware;
use App\services\AsistenciaService;
use App\services\DataService;
use Psr\Http\Message\ResponseInterface as AsisBusinessResponse;
use Slim\Routing\RouteCollectorProxy;

function sgAsisResponder(AsisBusinessResponse $response, callable $accion): AsisBusinessResponse
{
    try {
        $resultado = $accion();
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $resultado = ['status' => 503, 'body' => ['success' => false, 'message' => 'Servicio no disponible']];
    }
    $response->getBody()->write(json_encode($resultado['body'], JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json')->withStatus($resultado['status']);
}

$asistenciaService = new AsistenciaService(new DataService());

$app->group('/api/asistencias', function (RouteCollectorProxy $grupo) use ($asistenciaService): void {
    $grupo->get('', function ($request, $response) use ($asistenciaService) {
        return sgAsisResponder($response, fn() => $asistenciaService->listar(
            $request->getAttribute('usuario'), $request->getQueryParams()
        ));
    });
    $grupo->get('/{id}', function ($request, $response, $args) use ($asistenciaService) {
        return sgAsisResponder($response, fn() => $asistenciaService->obtener(
            $request->getAttribute('usuario'), $args['id']
        ));
    });
    $grupo->post('', function ($request, $response) use ($asistenciaService) {
        return sgAsisResponder($response, fn() => $asistenciaService->registrar(
            $request->getAttribute('usuario'), (array)($request->getParsedBody() ?? [])
        ));
    });
})->add(new JwtMiddleware($authService));
