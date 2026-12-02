<?php
declare(strict_types=1);

use App\middleware\JwtMiddleware;
use App\services\DataService;
use App\services\EjercicioService;
use Psr\Http\Message\ResponseInterface as ExerciseApiResponse;
use Slim\Routing\RouteCollectorProxy;

function sgExApi(ExerciseApiResponse $response, callable $action): ExerciseApiResponse
{
    try { $result=$action(); }
    catch (Throwable $e) {
        error_log($e->getMessage());
        $result=['status'=>503,'body'=>['success'=>false,'message'=>'Servicio no disponible']];
    }
    $response->getBody()->write(json_encode($result['body'],JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type','application/json')->withStatus($result['status']);
}

$exercises=new EjercicioService(new DataService());
$app->group('/api/ejercicios', function (RouteCollectorProxy $group) use ($exercises): void {
    $group->get('', fn($request,$response)=>sgExApi($response,
        fn()=> $exercises->listar($request->getAttribute('usuario'),$request->getQueryParams())));
    $group->get('/{id}', fn($request,$response,$args)=>sgExApi($response,
        fn()=> $exercises->obtener($request->getAttribute('usuario'),$args['id'])));
    $group->post('', fn($request,$response)=>sgExApi($response,
        fn()=> $exercises->guardar($request->getAttribute('usuario'),(array)($request->getParsedBody()??[]))));
    $group->put('/{id}', fn($request,$response,$args)=>sgExApi($response,
        fn()=> $exercises->guardar($request->getAttribute('usuario'),(array)($request->getParsedBody()??[]),$args['id'])));
    $group->delete('/{id}', fn($request,$response,$args)=>sgExApi($response,
        fn()=> $exercises->eliminar($request->getAttribute('usuario'),$args['id'])));
})->add(new JwtMiddleware($authService));
