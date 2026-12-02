<?php
declare(strict_types=1);

use App\middleware\JwtMiddleware;
use App\services\ClienteService;
use App\services\DataService;
use Psr\Http\Message\ResponseInterface as ClienteResponse;
use Slim\Routing\RouteCollectorProxy;

function sgClientesResultado(ClienteResponse $response, callable $accion): ClienteResponse
{
    try {
        $resultado = $accion();
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $resultado = ['status' => 503, 'body' => [
            'success' => false, 'message' => 'Servicio de Datos no disponible'
        ]];
    }
    $response->getBody()->write(json_encode($resultado['body'], JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json')->withStatus($resultado['status']);
}

$servicioClientes = new ClienteService(new DataService());
$app->group('/api/clientes', function (RouteCollectorProxy $grupo) use ($servicioClientes): void {
    $grupo->get('', function ($request, $response) use ($servicioClientes) {
        return sgClientesResultado($response, fn() => $servicioClientes->listar(
            $request->getAttribute('usuario'), $request->getQueryParams()
        ));
    });
    $grupo->get('/{id}', function ($request, $response, $args) use ($servicioClientes) {
        return sgClientesResultado($response, fn() => $servicioClientes->obtener(
            $request->getAttribute('usuario'), $args['id']
        ));
    });
    $grupo->post('', function ($request, $response) use ($servicioClientes) {
        return sgClientesResultado($response, fn() => $servicioClientes->guardar(
            $request->getAttribute('usuario'), (array)($request->getParsedBody() ?? [])
        ));
    });
    $grupo->put('/{id}', function ($request, $response, $args) use ($servicioClientes) {
        return sgClientesResultado($response, fn() => $servicioClientes->guardar(
            $request->getAttribute('usuario'), (array)($request->getParsedBody() ?? []), $args['id']
        ));
    });
    $grupo->delete('/{id}', function ($request, $response, $args) use ($servicioClientes) {
        return sgClientesResultado($response, fn() => $servicioClientes->eliminar(
            $request->getAttribute('usuario'), $args['id']
        ));
    });
})->add(new JwtMiddleware($authService));
