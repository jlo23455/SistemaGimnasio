<?php
declare(strict_types=1);

use App\middleware\JwtMiddleware;
use App\services\DataService;
use App\services\EntrenadorService;
use Psr\Http\Message\ResponseInterface as TrainApiResponse;
use Slim\Routing\RouteCollectorProxy;

function sgTrainApi(TrainApiResponse $response, callable $action): TrainApiResponse
{
    try { $result=$action(); }
    catch (Throwable $e) {
        error_log($e->getMessage());
        $result=['status'=>503,'body'=>['success'=>false,'message'=>'Servicio no disponible']];
    }
    $response->getBody()->write(json_encode($result['body'],JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type','application/json')->withStatus($result['status']);
}

$trainers=new EntrenadorService(new DataService());
$app->group('/api/entrenadores', function (RouteCollectorProxy $group) use ($trainers): void {
    $group->get('', fn($request,$response)=>sgTrainApi($response,
        fn()=> $trainers->listar($request->getAttribute('usuario'),$request->getQueryParams())));
    $group->get('/{id}', fn($request,$response,$args)=>sgTrainApi($response,
        fn()=> $trainers->obtener($request->getAttribute('usuario'),$args['id'])));
    $group->post('', fn($request,$response)=>sgTrainApi($response,
        fn()=> $trainers->guardar($request->getAttribute('usuario'),(array)($request->getParsedBody()??[]))));
    $group->put('/{id}', fn($request,$response,$args)=>sgTrainApi($response,
        fn()=> $trainers->guardar($request->getAttribute('usuario'),(array)($request->getParsedBody()??[]),$args['id'])));
    $group->delete('/{id}', fn($request,$response,$args)=>sgTrainApi($response,
        fn()=> $trainers->eliminar($request->getAttribute('usuario'),$args['id'])));
})->add(new JwtMiddleware($authService));
