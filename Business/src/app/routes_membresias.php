<?php
declare(strict_types=1);

use App\middleware\JwtMiddleware;
use App\services\DataService;
use App\services\MembresiaService;
use Psr\Http\Message\ResponseInterface as MembresiaResponse;
use Slim\Routing\RouteCollectorProxy;

function sgMembresiasResponder(MembresiaResponse $response, callable $operacion): MembresiaResponse
{
    try {
        $resultado = $operacion();
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $resultado = ['status'=>503,'body'=>['success'=>false,'message'=>'Servicio no disponible']];
    }
    $response->getBody()->write(json_encode($resultado['body'], JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json')->withStatus($resultado['status']);
}

$servicioMembresias = new MembresiaService(new DataService());

$app->group('/api/membresias', function (RouteCollectorProxy $grupo) use ($servicioMembresias): void {
    $grupo->get('', function ($request, $response) use ($servicioMembresias) {
        return sgMembresiasResponder($response, fn() => $servicioMembresias->listar(
            $request->getAttribute('usuario'), $request->getQueryParams()
        ));
    });
    $grupo->get('/{id}', function ($request, $response, $args) use ($servicioMembresias) {
        return sgMembresiasResponder($response, fn() => $servicioMembresias->obtener(
            $request->getAttribute('usuario'), $args['id']
        ));
    });
    $grupo->post('', function ($request, $response) use ($servicioMembresias) {
        return sgMembresiasResponder($response, fn() => $servicioMembresias->contratar(
            $request->getAttribute('usuario'), (array)($request->getParsedBody() ?? [])
        ));
    });
    $grupo->post('/{id}/cancelar', function ($request, $response, $args) use ($servicioMembresias) {
        return sgMembresiasResponder($response, fn() => $servicioMembresias->cancelar(
            $request->getAttribute('usuario'), $args['id'], (array)($request->getParsedBody() ?? [])
        ));
    });
})->add(new JwtMiddleware($authService));

$app->group('/api/pagos', function (RouteCollectorProxy $grupo) use ($servicioMembresias): void {
    $grupo->get('', function ($request, $response) use ($servicioMembresias) {
        return sgMembresiasResponder($response, fn() => $servicioMembresias->listar(
            $request->getAttribute('usuario'), $request->getQueryParams(), true
        ));
    });
    $grupo->get('/{id}', function ($request, $response, $args) use ($servicioMembresias) {
        return sgMembresiasResponder($response, fn() => $servicioMembresias->obtener(
            $request->getAttribute('usuario'), $args['id'], true
        ));
    });
})->add(new JwtMiddleware($authService));
