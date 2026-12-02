<?php
declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as TrainResponse;
use Psr\Http\Message\ServerRequestInterface as TrainRequest;

function sgTrainTrainerQuery($db, array $actor)
{
    $query = $db->table('entrenadores as e')
        ->join('usuarios as u', 'u.id', '=', 'e.usuario_id')
        ->where('u.gimnasio_id', $actor['g'])->where('u.rol_id', 2)
        ->select('e.id','e.usuario_id','u.gimnasio_id','u.username','u.nombre_completo',
            'u.identificacion_personal','u.telefono','u.correo','e.especialidad',
            'e.activo','u.activo as usuario_activo');
    if ($actor['r'] === 2) {
        $query->where('e.usuario_id', $actor['a'])->where('e.activo', 1)->where('u.activo', 1);
    } elseif ($actor['r'] === 3) {
        $query->join('clientes as c', 'c.entrenador_id', '=', 'e.id')
            ->where('c.usuario_id', $actor['a'])
            ->where('c.activo', 1)->where('u.activo', 1)->where('e.activo', 1);
    }
    return $query;
}

$app->get('/internal/entrenadores', function (TrainRequest $request, TrainResponse $response) use ($container): TrainResponse {
    $query = $request->getQueryParams();
    $actor = sgTrActor($request, $query);
    $pagination = sgTrPage($query);
    if (!$actor || !$pagination) return sgRespuesta($response, ['success'=>false,'message'=>'Parametros invalidos'], 400);
    [$page,$limit] = $pagination;
    try {
        $db = $container->get('eloquent')->getConnection();
        $q = sgTrainTrainerQuery($db, $actor);
        if (isset($query['nombre'])) $q->where('u.nombre_completo', 'like', '%' . trim((string)$query['nombre']) . '%');
        if ($actor['r'] === 1 && isset($query['activo'])) $q->where('e.activo', (int)$query['activo']);
        $total = (clone $q)->count();
        $data = $q->orderBy('e.id')->offset(($page-1)*$limit)->limit($limit)->get();
        return sgRespuesta($response, ['success'=>true,'data'=>$data,
            'pagination'=>['page'=>$page,'limit'=>$limit,'total'=>$total]]);
    } catch (Throwable $e) { return sgTrFail($response, $e); }
});

$app->get('/internal/entrenadores/{id}', function (TrainRequest $request, TrainResponse $response, array $args) use ($container): TrainResponse {
    $actor = sgTrActor($request, $request->getQueryParams());
    $id = sgTrId($args['id'] ?? null);
    if (!$actor || !$id) return sgRespuesta($response, ['success'=>false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $row = sgTrainTrainerQuery($db, $actor)->where('e.id', $id)->first();
        return $row ? sgRespuesta($response, ['success'=>true,'data'=>$row])
            : sgRespuesta($response, ['success'=>false,'message'=>'Entrenador no encontrado'], 404);
    } catch (Throwable $e) { return sgTrFail($response, $e); }
});

$app->post('/internal/entrenadores', function (TrainRequest $request, TrainResponse $response) use ($container): TrainResponse {
    $input = $request->getParsedBody();
    $actor = is_array($input) ? sgTrActor($request, $input) : null;
    if (!$actor || $actor['r'] !== 1) return sgRespuesta($response, ['success'=>false,'message'=>'No autorizado'], 403);
    try {
        $db = $container->get('eloquent')->getConnection();
        $id = $db->transaction(function () use ($db, $input, $actor): int {
            $userId = $db->table('usuarios')->insertGetId([
                'gimnasio_id'=>$actor['g'], 'rol_id'=>2,
                'username'=>$input['username'], 'password_hash'=>$input['password_hash'],
                'nombre_completo'=>$input['nombre_completo'],
                'identificacion_personal'=>$input['identificacion_personal'] ?? null,
                'telefono'=>$input['telefono'] ?? null,'correo'=>$input['correo'] ?? null,
                'activo'=>$input['activo'] ?? 1
            ]);
            return (int)$db->table('entrenadores')->insertGetId([
                'usuario_id'=>$userId,'especialidad'=>$input['especialidad'] ?? null,
                'activo'=>$input['activo'] ?? 1
            ]);
        }, 3);
        $row = sgTrainTrainerQuery($db, $actor)->where('e.id', $id)->first();
        return sgRespuesta($response, ['success'=>true,'data'=>$row], 201);
    } catch (Throwable $e) { return sgTrFail($response, $e); }
});

$app->put('/internal/entrenadores/{id}', function (TrainRequest $request, TrainResponse $response, array $args) use ($container): TrainResponse {
    $input = $request->getParsedBody();
    $actor = is_array($input) ? sgTrActor($request, $input) : null;
    $id = sgTrId($args['id'] ?? null);
    if (!$actor || $actor['r'] !== 1) return sgRespuesta($response, ['success'=>false], 403);
    if (!$id) return sgRespuesta($response, ['success'=>false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $db->transaction(function () use ($db, $actor, $input, $id): void {
            $trainer = $db->table('entrenadores as e')->join('usuarios as u','u.id','=','e.usuario_id')
                ->where('e.id',$id)->where('u.gimnasio_id',$actor['g'])
                ->select('e.id','e.usuario_id')->lockForUpdate()->first();
            if (!$trainer) throw new SgTrainingNotFound();
            $users = [];
            foreach (['username','password_hash','nombre_completo','identificacion_personal','telefono','correo','activo'] as $key) {
                if (array_key_exists($key, $input)) $users[$key] = $input[$key];
            }
            $teachers = [];
            foreach (['especialidad','activo'] as $key) {
                if (array_key_exists($key, $input)) $teachers[$key] = $input[$key];
            }
            if (isset($input['activo']) && (int)$input['activo'] === 0 &&
                $db->table('clientes')->where('entrenador_id', $id)->where('activo', 1)->exists()) {
                throw new SgTrainingConflict('Reasigne los clientes activos antes de desactivar al entrenador');
            }
            if ($users) $db->table('usuarios')->where('id', $trainer->usuario_id)->update($users);
            if ($teachers) $db->table('entrenadores')->where('id',$id)->update($teachers);
        }, 3);
        return sgRespuesta($response, ['success'=>true,'data'=>sgTrainTrainerQuery($db,$actor)->where('e.id',$id)->first()]);
    } catch (Throwable $e) { return sgTrFail($response, $e); }
});

$app->delete('/internal/entrenadores/{id}', function (TrainRequest $request, TrainResponse $response, array $args) use ($container): TrainResponse {
    $actor = sgTrActor($request, $request->getQueryParams());
    $id = sgTrId($args['id'] ?? null);
    if (!$actor || $actor['r'] !== 1) return sgRespuesta($response, ['success'=>false], 403);
    if (!$id) return sgRespuesta($response, ['success'=>false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $db->transaction(function () use ($db, $actor, $id): void {
            $trainer = $db->table('entrenadores as e')->join('usuarios as u','u.id','=','e.usuario_id')
                ->where('e.id',$id)->where('u.gimnasio_id',$actor['g'])
                ->select('e.usuario_id')->lockForUpdate()->first();
            if (!$trainer) throw new SgTrainingNotFound();
            if ($db->table('clientes')->where('entrenador_id',$id)->where('activo',1)->exists()) {
                throw new SgTrainingConflict('Reasigne los clientes activos antes de desactivar al entrenador');
            }
            $db->table('entrenadores')->where('id',$id)->update(['activo'=>0]);
            $db->table('usuarios')->where('id',$trainer->usuario_id)->update(['activo'=>0]);
        }, 3);
        return sgRespuesta($response, ['success'=>true,'message'=>'Entrenador desactivado']);
    } catch (Throwable $e) { return sgTrFail($response, $e); }
});
