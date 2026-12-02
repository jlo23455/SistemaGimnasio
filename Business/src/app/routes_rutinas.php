<?php
declare(strict_types=1);

use App\middleware\JwtMiddleware;
use App\services\DataService;
use App\services\RutinaService;
use Psr\Http\Message\ResponseInterface as RoutineApiResponse;
use Slim\Routing\RouteCollectorProxy;

function sgRtApi(RoutineApiResponse $response, callable $action): RoutineApiResponse
{
    try { $result=$action(); }
    catch (Throwable $e) {
        error_log($e->getMessage());
        $result=['status'=>503,'body'=>['success'=>false,'message'=>'Servicio no disponible']];
    }
    $response->getBody()->write(json_encode($result['body'],JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type','application/json')->withStatus($result['status']);
}

$routines=new RutinaService(new DataService());
$app->group('/api/rutinas', function (RouteCollectorProxy $group) use ($routines): void {
    $group->get('', fn($request,$response)=>sgRtApi($response,
        fn()=> $routines->listar($request->getAttribute('usuario'),$request->getQueryParams())));
    $group->get('/{id}', fn($request,$response,$args)=>sgRtApi($response,
        fn()=> $routines->obtener($request->getAttribute('usuario'),$args['id'])));
    $group->post('', fn($request,$response)=>sgRtApi($response,
        fn()=> $routines->guardar($request->getAttribute('usuario'),(array)($request->getParsedBody()??[]))));
    $group->put('/{id}', fn($request,$response,$args)=>sgRtApi($response,
        fn()=> $routines->guardar($request->getAttribute('usuario'),(array)($request->getParsedBody()??[]),$args['id'])));
    $group->post('/{id}/activar', fn($request,$response,$args)=>sgRtApi($response,
        fn()=> $routines->activar($request->getAttribute('usuario'),$args['id'])));
    $group->delete('/{id}', fn($request,$response,$args)=>sgRtApi($response,
        fn()=> $routines->desactivar($request->getAttribute('usuario'),$args['id'])));
    $group->get('/{id}/detalles', fn($request,$response,$args)=>sgRtApi($response,
        fn()=> $routines->obtener($request->getAttribute('usuario'),$args['id'],true)));
    $group->post('/{id}/detalles', fn($request,$response,$args)=>sgRtApi($response,
        fn()=> $routines->guardarDetalle($request->getAttribute('usuario'),$args['id'],
            (array)($request->getParsedBody()??[]))));
    $group->put('/{id}/detalles/{detalle}', fn($request,$response,$args)=>sgRtApi($response,
        fn()=> $routines->guardarDetalle($request->getAttribute('usuario'),$args['id'],
            (array)($request->getParsedBody()??[]),$args['detalle'])));
    $group->delete('/{id}/detalles/{detalle}', fn($request,$response,$args)=>sgRtApi($response,
        fn()=> $routines->eliminarDetalle($request->getAttribute('usuario'),$args['id'],$args['detalle'])));
})->add(new JwtMiddleware($authService));
