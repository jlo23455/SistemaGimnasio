<?php
declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as RtResponse;
use Psr\Http\Message\ServerRequestInterface as RtRequest;

function sgRtMutable($db, array $actor, int $id): object
{
    if ($actor['r'] === 3) throw new SgTrainingNotFound();
    $routine = sgTrRoutineQuery($db, $actor)->where('r.id', $id)->first();
    if (!$routine) throw new SgTrainingNotFound();
    if ($actor['r'] === 2) {
        $trainerId = sgTrCurrentTrainerId($db, $actor);
        if ($trainerId === null || (int)$routine->entrenador_id !== $trainerId) {
            throw new SgTrainingNotFound();
        }
    }
    return $routine;
}

function sgRtFull($db, array $actor, int $id): ?array
{
    $row = sgTrRoutineQuery($db,$actor)->where('r.id',$id)->first();
    if (!$row) return null;
    $result = (array)$row;
    $result['detalles'] = sgTrRoutineDetails($db,$id,$actor['g']);
    return $result;
}

$app->get('/internal/rutinas', function (RtRequest $request, RtResponse $response) use ($container): RtResponse {
    $filters = $request->getQueryParams();
    $actor = sgTrActor($request, $filters);
    $pagination = sgTrPage($filters);
    if (!$actor || !$pagination) return sgRespuesta($response, ['success'=>false,'message'=>'Parametros invalidos'],400);
    [$page,$limit] = $pagination;
    try {
        $db = $container->get('eloquent')->getConnection();
        $q = sgTrRoutineQuery($db,$actor);
        if (isset($filters['cliente_id'])) $q->where('r.cliente_id', (int)$filters['cliente_id']);
        if (isset($filters['entrenador_id'])) $q->where('r.entrenador_id', (int)$filters['entrenador_id']);
        if (isset($filters['activa'])) $q->where('r.activa', (int)$filters['activa']);
        $total = (clone $q)->count();
        $rows = $q->orderBy('r.id','desc')->offset(($page-1)*$limit)->limit($limit)->get();
        return sgRespuesta($response, ['success'=>true,'data'=>$rows,
            'pagination'=>['page'=>$page,'limit'=>$limit,'total'=>$total]]);
    } catch (Throwable $e) { return sgTrFail($response,$e); }
});

$app->get('/internal/rutinas/{id}', function (RtRequest $request, RtResponse $response, array $args) use ($container): RtResponse {
    $actor = sgTrActor($request,$request->getQueryParams());
    $id = sgTrId($args['id'] ?? null);
    if (!$actor || !$id) return sgRespuesta($response, ['success'=>false],400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $full = sgRtFull($db,$actor,$id);
        return $full ? sgRespuesta($response, ['success'=>true,'data'=>$full])
            : sgRespuesta($response, ['success'=>false,'message'=>'Rutina no encontrada'],404);
    } catch (Throwable $e) { return sgTrFail($response,$e); }
});

$app->post('/internal/rutinas', function (RtRequest $request, RtResponse $response) use ($container): RtResponse {
    $input = $request->getParsedBody();
    $actor = is_array($input) ? sgTrActor($request,$input) : null;
    $clientId = sgTrId($input['cliente_id'] ?? null);
    if (!$actor || $actor['r'] === 3) return sgRespuesta($response, ['success'=>false],403);
    if (!$clientId) return sgRespuesta($response, ['success'=>false,'message'=>'cliente_id invalido'],400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $newId = $db->transaction(function () use ($db,$actor,$input,$clientId): int {
            $client = $db->table('clientes as c')->join('usuarios as u','u.id','=','c.usuario_id')
                ->where('c.id',$clientId)->where('u.gimnasio_id',$actor['g'])
                ->where('u.rol_id',3)->where('c.activo',1)->where('u.activo',1)
                ->select('c.id','c.entrenador_id')->lockForUpdate()->first();
            if (!$client) throw new SgTrainingNotFound();
            $assignedTrainer = sgTrId($client->entrenador_id);
            if (!$assignedTrainer || !sgTrTrainer($db,$actor['g'],$assignedTrainer)) {
                throw new SgTrainingConflict('El cliente necesita un entrenador activo asignado');
            }
            if ($actor['r'] === 2 && $assignedTrainer !== sgTrCurrentTrainerId($db,$actor)) {
                throw new SgTrainingNotFound();
            }
            if ((int)$input['activa'] === 1 && $db->table('rutinas')->where('cliente_id',$clientId)->where('activa',1)->exists()) {
                throw new SgTrainingConflict('El cliente ya tiene una rutina activa; desactivela antes');
            }
            return (int)$db->table('rutinas')->insertGetId([
                'cliente_id'=>$clientId,'entrenador_id'=>$assignedTrainer,
                'nombre'=>$input['nombre'], 'fecha_creacion'=>(new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
                'activa'=>$input['activa'],'objetivo'=>$input['objetivo'] ?? null,
                'observaciones'=>$input['observaciones'] ?? null
            ]);
        },3);
        return sgRespuesta($response, ['success'=>true,'data'=>sgRtFull($db,$actor,$newId)],201);
    } catch (Throwable $e) { return sgTrFail($response,$e); }
});

$app->put('/internal/rutinas/{id}', function (RtRequest $request, RtResponse $response, array $args) use ($container): RtResponse {
    $input = $request->getParsedBody();
    $actor = is_array($input) ? sgTrActor($request,$input) : null;
    $id = sgTrId($args['id'] ?? null);
    if (!$actor || $actor['r'] === 3) return sgRespuesta($response, ['success'=>false],403);
    if (!$id) return sgRespuesta($response, ['success'=>false],400);
    try {
        $db = $container->get('eloquent')->getConnection();
        sgRtMutable($db,$actor,$id);
        $change=[];
        foreach (['nombre','objetivo','observaciones'] as $key) if (array_key_exists($key,$input)) $change[$key]=$input[$key];
        $db->table('rutinas')->where('id',$id)->update($change);
        return sgRespuesta($response, ['success'=>true,'data'=>sgRtFull($db,$actor,$id)]);
    } catch (Throwable $e) { return sgTrFail($response,$e); }
});

$app->post('/internal/rutinas/{id}/activar', function (RtRequest $request, RtResponse $response, array $args) use ($container): RtResponse {
    $input = $request->getParsedBody();
    $actor = is_array($input) ? sgTrActor($request,$input) : null;
    $id = sgTrId($args['id'] ?? null);
    if (!$actor || $actor['r'] === 3) return sgRespuesta($response, ['success'=>false],403);
    if (!$id) return sgRespuesta($response, ['success'=>false],400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $db->transaction(function () use ($db,$actor,$id): void {
            $routine = sgRtMutable($db,$actor,$id);
            $client = $db->table('clientes as c')->join('usuarios as u','u.id','=','c.usuario_id')
                ->where('c.id',$routine->cliente_id)->where('u.gimnasio_id',$actor['g'])
                ->select('c.id','c.entrenador_id','c.activo','u.activo as usuario_activo')
                ->lockForUpdate()->first();
            if (!$client || (int)$client->activo !== 1 || (int)$client->usuario_activo !== 1 ||
                (int)$client->entrenador_id !== (int)$routine->entrenador_id ||
                !sgTrTrainer($db,$actor['g'],(int)$routine->entrenador_id)) {
                throw new SgTrainingConflict('Cliente o entrenador no vigente para esta rutina');
            }
            // La columna generada cliente_activo_id impide duplicidades activas.
            $db->table('rutinas')->where('cliente_id',$routine->cliente_id)->where('activa',1)->update(['activa'=>0]);
            $db->table('rutinas')->where('id',$id)->update(['activa'=>1]);
        },3);
        return sgRespuesta($response, ['success'=>true,'data'=>sgRtFull($db,$actor,$id)]);
    } catch (Throwable $e) { return sgTrFail($response,$e); }
});

$app->delete('/internal/rutinas/{id}', function (RtRequest $request, RtResponse $response, array $args) use ($container): RtResponse {
    $actor=sgTrActor($request,$request->getQueryParams());
    $id=sgTrId($args['id'] ?? null);
    if (!$actor || $actor['r'] === 3) return sgRespuesta($response, ['success'=>false],403);
    if (!$id) return sgRespuesta($response, ['success'=>false],400);
    try {
        $db=$container->get('eloquent')->getConnection();
        sgRtMutable($db,$actor,$id);
        $db->table('rutinas')->where('id',$id)->update(['activa'=>0]);
        return sgRespuesta($response, ['success'=>true,'message'=>'Rutina desactivada (historial conservado)']);
    } catch (Throwable $e) { return sgTrFail($response,$e); }
});

$app->get('/internal/rutinas/{id}/detalles', function (RtRequest $request, RtResponse $response, array $args) use ($container): RtResponse {
    $actor=sgTrActor($request,$request->getQueryParams());
    $id=sgTrId($args['id'] ?? null);
    if (!$actor || !$id) return sgRespuesta($response, ['success'=>false],400);
    try {
        $db=$container->get('eloquent')->getConnection();
        if (!sgTrRoutineQuery($db,$actor)->where('r.id',$id)->exists()) throw new SgTrainingNotFound();
        return sgRespuesta($response, ['success'=>true,'data'=>sgTrRoutineDetails($db,$id,$actor['g'])]);
    } catch (Throwable $e) { return sgTrFail($response,$e); }
});

$app->post('/internal/rutinas/{id}/detalles', function (RtRequest $request, RtResponse $response, array $args) use ($container): RtResponse {
    $input=$request->getParsedBody();
    $actor=is_array($input) ? sgTrActor($request,$input) : null;
    $id=sgTrId($args['id'] ?? null);
    if (!$actor || $actor['r']===3) return sgRespuesta($response, ['success'=>false],403);
    if (!$id) return sgRespuesta($response, ['success'=>false],400);
    try {
        $db=$container->get('eloquent')->getConnection();
        sgRtMutable($db,$actor,$id);
        $exercise=$db->table('ejercicios')->where('id',$input['ejercicio_id'])
            ->where('gimnasio_id',$actor['g'])->where('activo',1)->first();
        if (!$exercise) throw new SgTrainingConflict('Ejercicio inexistente, inactivo o de otro gimnasio');
        $row=['rutina_id'=>$id];
        foreach (['ejercicio_id','numero_sesion','orden','series','repeticiones','carga_kg',
            'duracion_segundos','descanso_segundos','observaciones'] as $key) $row[$key]=$input[$key] ?? null;
        $detailId=(int)$db->table('detalles_rutina')->insertGetId($row);
        $detail=$db->table('detalles_rutina')->where('id',$detailId)->first();
        return sgRespuesta($response, ['success'=>true,'data'=>$detail],201);
    } catch (Throwable $e) { return sgTrFail($response,$e); }
});

$app->put('/internal/rutinas/{id}/detalles/{detalle}', function (RtRequest $request, RtResponse $response, array $args) use ($container): RtResponse {
    $input=$request->getParsedBody();
    $actor=is_array($input) ? sgTrActor($request,$input) : null;
    $id=sgTrId($args['id'] ?? null); $detailId=sgTrId($args['detalle'] ?? null);
    if (!$actor || $actor['r']===3) return sgRespuesta($response, ['success'=>false],403);
    if (!$id || !$detailId) return sgRespuesta($response, ['success'=>false],400);
    try {
        $db=$container->get('eloquent')->getConnection();
        sgRtMutable($db,$actor,$id);
        $detail=$db->table('detalles_rutina')->where('id',$detailId)->where('rutina_id',$id)->first();
        if (!$detail) throw new SgTrainingNotFound();
        if (isset($input['ejercicio_id']) && !$db->table('ejercicios')->where('id',$input['ejercicio_id'])
            ->where('gimnasio_id',$actor['g'])->where('activo',1)->exists()) {
            throw new SgTrainingConflict('Ejercicio invalido para este gimnasio');
        }
        $update=[];
        foreach (['ejercicio_id','numero_sesion','orden','series','repeticiones','carga_kg',
            'duracion_segundos','descanso_segundos','observaciones'] as $key)
            if (array_key_exists($key,$input)) $update[$key]=$input[$key];
        $db->table('detalles_rutina')->where('id',$detailId)->where('rutina_id',$id)->update($update);
        return sgRespuesta($response, ['success'=>true,'data'=>$db->table('detalles_rutina')->where('id',$detailId)->first()]);
    } catch (Throwable $e) { return sgTrFail($response,$e); }
});

$app->delete('/internal/rutinas/{id}/detalles/{detalle}', function (RtRequest $request, RtResponse $response, array $args) use ($container): RtResponse {
    $actor=sgTrActor($request,$request->getQueryParams());
    $id=sgTrId($args['id'] ?? null); $detailId=sgTrId($args['detalle'] ?? null);
    if (!$actor || $actor['r']===3) return sgRespuesta($response, ['success'=>false],403);
    if (!$id || !$detailId) return sgRespuesta($response, ['success'=>false],400);
    try {
        $db=$container->get('eloquent')->getConnection();
        sgRtMutable($db,$actor,$id);
        $affected=$db->table('detalles_rutina')->where('id',$detailId)->where('rutina_id',$id)->delete();
        if (!$affected) throw new SgTrainingNotFound();
        return sgRespuesta($response, ['success'=>true,'message'=>'Detalle eliminado']);
    } catch (Throwable $e) { return sgTrFail($response,$e); }
});
