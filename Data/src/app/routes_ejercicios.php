<?php
declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as ExResponse;
use Psr\Http\Message\ServerRequestInterface as ExRequest;

function sgExQuery($db, array $actor)
{
    $q = $db->table('ejercicios')->where('gimnasio_id', $actor['g'])
        ->select('id','gimnasio_id','nombre','descripcion','grupo_muscular',
            'equipo_requerido','activo');
    if ($actor['r'] === 3) $q->where('activo',1);
    return $q;
}

$app->get('/internal/ejercicios', function (ExRequest $request, ExResponse $response) use ($container): ExResponse {
    $filters = $request->getQueryParams();
    $actor = sgTrActor($request, $filters);
    $pagination = sgTrPage($filters);
    if (!$actor || !$pagination) return sgRespuesta($response, ['success'=>false,'message'=>'Parametros invalidos'], 400);
    [$page,$limit] = $pagination;
    try {
        $db = $container->get('eloquent')->getConnection();
        $q = sgExQuery($db,$actor);
        if (isset($filters['nombre'])) $q->where('nombre','like','%'.trim((string)$filters['nombre']).'%');
        if (isset($filters['grupo_muscular'])) $q->where('grupo_muscular','like','%'.trim((string)$filters['grupo_muscular']).'%');
        if ($actor['r'] !== 3 && isset($filters['activo'])) $q->where('activo',(int)$filters['activo']);
        $total = (clone $q)->count();
        $rows = $q->orderBy('id')->offset(($page-1)*$limit)->limit($limit)->get();
        return sgRespuesta($response, ['success'=>true,'data'=>$rows,
            'pagination'=>['page'=>$page,'limit'=>$limit,'total'=>$total]]);
    } catch (Throwable $e) { return sgTrFail($response, $e); }
});

$app->get('/internal/ejercicios/{id}', function (ExRequest $request, ExResponse $response, array $args) use ($container): ExResponse {
    $actor = sgTrActor($request, $request->getQueryParams());
    $id = sgTrId($args['id'] ?? null);
    if (!$actor || !$id) return sgRespuesta($response, ['success'=>false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $row = sgExQuery($db,$actor)->where('id',$id)->first();
        return $row ? sgRespuesta($response, ['success'=>true,'data'=>$row])
            : sgRespuesta($response, ['success'=>false,'message'=>'Ejercicio no encontrado'],404);
    } catch (Throwable $e) { return sgTrFail($response, $e); }
});

$app->post('/internal/ejercicios', function (ExRequest $request, ExResponse $response) use ($container): ExResponse {
    $input = $request->getParsedBody();
    $actor = is_array($input) ? sgTrActor($request,$input) : null;
    if (!$actor || $actor['r'] === 3) return sgRespuesta($response, ['success'=>false,'message'=>'No autorizado'],403);
    try {
        $db = $container->get('eloquent')->getConnection();
        if ($actor['r'] === 2 && sgTrCurrentTrainerId($db,$actor) === null) {
            return sgRespuesta($response, ['success'=>false,'message'=>'Entrenador inactivo'],403);
        }
        $id = (int)$db->table('ejercicios')->insertGetId([
            'gimnasio_id'=>$actor['g'],'nombre'=>$input['nombre'],'descripcion'=>$input['descripcion'],
            'grupo_muscular'=>$input['grupo_muscular'] ?? null,
            'equipo_requerido'=>$input['equipo_requerido'] ?? null,
            'activo'=>$input['activo'] ?? 1
        ]);
        return sgRespuesta($response, ['success'=>true,'data'=>sgExQuery($db,$actor)->where('id',$id)->first()],201);
    } catch (Throwable $e) { return sgTrFail($response, $e); }
});

$app->put('/internal/ejercicios/{id}', function (ExRequest $request, ExResponse $response, array $args) use ($container): ExResponse {
    $input = $request->getParsedBody();
    $actor = is_array($input) ? sgTrActor($request,$input) : null;
    $id = sgTrId($args['id'] ?? null);
    if (!$actor || $actor['r'] === 3) return sgRespuesta($response, ['success'=>false],403);
    if (!$id) return sgRespuesta($response, ['success'=>false],400);
    try {
        $db = $container->get('eloquent')->getConnection();
        if ($actor['r'] === 2 && sgTrCurrentTrainerId($db,$actor) === null) {
            return sgRespuesta($response, ['success'=>false,'message'=>'Entrenador inactivo'],403);
        }
        $q = $db->table('ejercicios')->where('id',$id)->where('gimnasio_id',$actor['g']);
        if (!$q->exists()) throw new SgTrainingNotFound();
        $changes = [];
        foreach (['nombre','descripcion','grupo_muscular','equipo_requerido','activo'] as $key) {
            if (array_key_exists($key,$input)) $changes[$key] = $input[$key];
        }
        $q->update($changes);
        return sgRespuesta($response, ['success'=>true,'data'=>sgExQuery($db,$actor)->where('id',$id)->first()]);
    } catch (Throwable $e) { return sgTrFail($response, $e); }
});

$app->delete('/internal/ejercicios/{id}', function (ExRequest $request, ExResponse $response, array $args) use ($container): ExResponse {
    $actor = sgTrActor($request,$request->getQueryParams());
    $id = sgTrId($args['id'] ?? null);
    if (!$actor || $actor['r'] === 3) return sgRespuesta($response, ['success'=>false],403);
    if (!$id) return sgRespuesta($response, ['success'=>false],400);
    try {
        $db = $container->get('eloquent')->getConnection();
        if ($actor['r'] === 2 && sgTrCurrentTrainerId($db,$actor) === null) {
            return sgRespuesta($response, ['success'=>false,'message'=>'Entrenador inactivo'],403);
        }
        $q = $db->table('ejercicios')->where('id',$id)->where('gimnasio_id',$actor['g']);
        if (!$q->exists()) throw new SgTrainingNotFound();
        $q->update(['activo'=>0]);
        return sgRespuesta($response, ['success'=>true,'message'=>'Ejercicio desactivado']);
    } catch (Throwable $e) { return sgTrFail($response, $e); }
});
