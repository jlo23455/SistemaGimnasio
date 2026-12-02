<?php
declare(strict_types=1);

use App\middleware\JwtMiddleware;
use App\services\DataService;
use App\services\PlanService;
use Psr\Http\Message\ResponseInterface as PlanResponse;
use Slim\Routing\RouteCollectorProxy;

function sgPlanesResultado(PlanResponse $response, callable $accion): PlanResponse
{
    try {
        $resultado = $accion();
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $resultado = ['status' => 503, 'body' => [
            'success' => false, 'message' => 'Servicio no disponible'
        ]];
    }
    $response->getBody()->write(json_encode($resultado['body'], JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json')->withStatus($resultado['status']);
}

$servicioPlanes = new PlanService(new DataService());
$app->group('/api/planes', function (RouteCollectorProxy $grupo) use ($servicioPlanes): void {
    $grupo->get('', function ($request, $response) use ($servicioPlanes) {
        return sgPlanesResultado($response, fn() => $servicioPlanes->listar(
            $request->getAttribute('usuario'), $request->getQueryParams()
        ));
    });
    $grupo->get('/{id}', function ($request, $response, $args) use ($servicioPlanes) {
        return sgPlanesResultado($response, fn() => $servicioPlanes->obtener(
            $request->getAttribute('usuario'), $args['id']
        ));
    });
    $grupo->post('', function ($request, $response) use ($servicioPlanes) {
        return sgPlanesResultado($response, fn() => $servicioPlanes->guardar(
            $request->getAttribute('usuario'), (array)($request->getParsedBody() ?? [])
        ));
    });
    $grupo->put('/{id}', function ($request, $response, $args) use ($servicioPlanes) {
        return sgPlanesResultado($response, fn() => $servicioPlanes->guardar(
            $request->getAttribute('usuario'), (array)($request->getParsedBody() ?? []), $args['id']
        ));
    });
    $grupo->delete('/{id}', function ($request, $response, $args) use ($servicioPlanes) {
        return sgPlanesResultado($response, fn() => $servicioPlanes->eliminar(
            $request->getAttribute('usuario'), $args['id']
        ));
    });
})->add(new JwtMiddleware($authService));
