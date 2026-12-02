<?php
declare(strict_types=1);

use Illuminate\Database\QueryException;
use Psr\Http\Message\ResponseInterface as ClienteResponse;
use Psr\Http\Message\ServerRequestInterface as ClienteRequest;

function sgClienteId(mixed $valor): int
{
    if ((!is_int($valor) && !is_string($valor)) || !preg_match('/^\d+$/D', (string)$valor)) return 0;
    $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
    return $id === false ? 0 : $id;
}

function sgClienteAcceso(ClienteRequest $request, array $datos): ?array
{
    if (!sgClaveInterna($request)) return null;
    $g = sgClienteId($datos['gimnasio_id'] ?? null);
    $a = sgClienteId($datos['actor_id'] ?? null);
    $r = sgClienteId($datos['rol_id'] ?? null);
    return $g && $a && in_array($r, [1, 2, 3], true)
        ? ['g' => $g, 'a' => $a, 'r' => $r] : null;
}

function sgClienteFallo(ClienteResponse $response, Throwable $e): ClienteResponse
{
    if ($e instanceof QueryException) {
        $error = (int)($e->errorInfo[1] ?? 0);
        if ($error === 1062) return sgRespuesta($response, [
            'success' => false, 'message' => 'Username o identificacion ya registrado'
        ], 409);
        if (in_array($error, [1451,1452,3819], true)) return sgRespuesta($response, [
            'success' => false, 'message' => 'Conflicto de integridad de datos'
        ], 409);
    }
    error_log($e->getMessage());
    return sgRespuesta($response, ['success' => false, 'message' => 'Error interno de Datos'], 500);
}

function sgClienteConsulta($db, array $actor)
{
    $q = $db->table('clientes as c')
        ->join('usuarios as u', 'u.id', '=', 'c.usuario_id')
        ->leftJoin('entrenadores as e', 'e.id', '=', 'c.entrenador_id')
        ->where('u.gimnasio_id', $actor['g'])
        ->select(
            'c.id', 'c.usuario_id', 'u.gimnasio_id', 'u.username',
            'u.nombre_completo', 'u.identificacion_personal', 'u.telefono', 'u.correo',
            'u.activo as usuario_activo', 'c.entrenador_id', 'c.fecha_nacimiento', 'c.activo'
        );
    if ($actor['r'] === 2) {
        $q->where('e.usuario_id', $actor['a'])->where('e.activo', 1)
            ->where('c.activo', 1)->where('u.activo', 1);
    } elseif ($actor['r'] === 3) {
        $q->where('u.id', $actor['a'])->where('c.activo', 1)->where('u.activo', 1);
    }
    return $q;
}

function sgClienteValidarEntrenador($db, int $gimnasio, mixed $id): bool
{
    if ($id === null) return true;
    $id = sgClienteId($id);
    if (!$id) return false;
    return $db->table('entrenadores as e')
        ->join('usuarios as u', 'u.id', '=', 'e.usuario_id')
        ->where('e.id', $id)->where('e.activo', 1)->where('u.activo', 1)
        ->where('u.rol_id', 2)->where('u.gimnasio_id', $gimnasio)->exists();
}

$app->get('/internal/clientes', function (ClienteRequest $request, ClienteResponse $response) use ($container): ClienteResponse {
    if (!sgClaveInterna($request)) return sgRespuesta($response, ['success'=>false], 403);
    $f = $request->getQueryParams();
    $actor = sgClienteAcceso($request, $f);
    $pagina = sgClienteId($f['page'] ?? 1);
    $limite = sgClienteId($f['limit'] ?? 10);
    if (!$actor || !$pagina || $pagina > 100000 || !$limite || $limite > 100) {
        return sgRespuesta($response, ['success'=>false,'message'=>'Parametros invalidos'], 400);
    }
    try {
        $db = $container->get('eloquent')->getConnection();
        $q = sgClienteConsulta($db, $actor);
        if (isset($f['nombre']) && is_string($f['nombre']) && trim($f['nombre']) !== '') {
            $q->where('u.nombre_completo', 'like', '%' . trim($f['nombre']) . '%');
        }
        if ($actor['r'] === 1 && isset($f['activo']) && in_array((string)$f['activo'], ['0','1'], true)) {
            $q->where('c.activo', (int)$f['activo']);
        }
        $total = (clone $q)->count();
        $filas = $q->orderBy('c.id')->offset(($pagina-1)*$limite)->limit($limite)->get();
        return sgRespuesta($response, ['success'=>true,'data'=>$filas,'pagination'=>[
            'page'=>$pagina,'limit'=>$limite,'total'=>$total
        ]]);
    } catch (Throwable $e) { return sgClienteFallo($response, $e); }
});

$app->get('/internal/clientes/{id}', function (ClienteRequest $request, ClienteResponse $response, array $args) use ($container): ClienteResponse {
    if (!sgClaveInterna($request)) return sgRespuesta($response, ['success'=>false], 403);
    $actor = sgClienteAcceso($request, $request->getQueryParams());
    $id = sgClienteId($args['id'] ?? null);
    if (!$actor || !$id) return sgRespuesta($response, ['success'=>false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $fila = sgClienteConsulta($db, $actor)->where('c.id', $id)->first();
        if (!$fila) return sgRespuesta($response, ['success'=>false,'message'=>'Cliente no encontrado'], 404);
        return sgRespuesta($response, ['success'=>true,'data'=>$fila]);
    } catch (Throwable $e) { return sgClienteFallo($response, $e); }
});

$app->post('/internal/clientes', function (ClienteRequest $request, ClienteResponse $response) use ($container): ClienteResponse {
    if (!sgClaveInterna($request)) return sgRespuesta($response, ['success'=>false], 403);
    $datos = $request->getParsedBody();
    if (!is_array($datos)) return sgRespuesta($response, ['success'=>false], 400);
    $actor = sgClienteAcceso($request, $datos);
    if (!$actor || $actor['r'] !== 1) return sgRespuesta($response, ['success'=>false], 403);
    try {
        $db = $container->get('eloquent')->getConnection();
        if (!sgClienteValidarEntrenador($db, $actor['g'], $datos['entrenador_id'] ?? null)) {
            return sgRespuesta($response, ['success'=>false,'message'=>'Entrenador no pertenece al gimnasio o esta inactivo'], 409);
        }
        $id = $db->transaction(function () use ($db, $datos, $actor) {
            $usuarioId = $db->table('usuarios')->insertGetId([
                'gimnasio_id' => $actor['g'], 'rol_id' => 3,
                'username' => $datos['username'], 'password_hash' => $datos['password_hash'],
                'nombre_completo' => $datos['nombre_completo'],
                'identificacion_personal' => $datos['identificacion_personal'],
                'telefono' => $datos['telefono'] ?? null, 'correo' => $datos['correo'] ?? null,
                'activo' => $datos['activo'] ?? 1
            ]);
            return $db->table('clientes')->insertGetId([
                'usuario_id' => $usuarioId,
                'fecha_nacimiento' => $datos['fecha_nacimiento'] ?? null,
                'entrenador_id' => $datos['entrenador_id'] ?? null,
                'activo' => $datos['activo'] ?? 1
            ]);
        });
        $fila = sgClienteConsulta($db, $actor)->where('c.id', $id)->first();
        return sgRespuesta($response, ['success'=>true,'data'=>$fila], 201);
    } catch (Throwable $e) { return sgClienteFallo($response, $e); }
});

$app->put('/internal/clientes/{id}', function (ClienteRequest $request, ClienteResponse $response, array $args) use ($container): ClienteResponse {
    if (!sgClaveInterna($request)) return sgRespuesta($response, ['success'=>false], 403);
    $datos = $request->getParsedBody();
    if (!is_array($datos)) return sgRespuesta($response, ['success'=>false], 400);
    $actor = sgClienteAcceso($request, $datos);
    $id = sgClienteId($args['id'] ?? null);
    if (!$actor || $actor['r'] !== 1) return sgRespuesta($response, ['success'=>false], 403);
    if (!$id) return sgRespuesta($response, ['success'=>false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $encontrado = $db->transaction(function () use ($db, $datos, $actor, $id) {
            $cliente = $db->table('clientes as c')
                ->join('usuarios as u', 'u.id', '=', 'c.usuario_id')
                ->where('c.id', $id)->where('u.gimnasio_id', $actor['g'])
                ->select('c.id', 'c.usuario_id')->lockForUpdate()->first();
            if (!$cliente) return false;
            if (array_key_exists('entrenador_id', $datos) &&
                !sgClienteValidarEntrenador($db, $actor['g'], $datos['entrenador_id'])) {
                throw new DomainException('Entrenador invalido para este gimnasio');
            }
            $usuarioCambios = [];
            foreach (['username','password_hash','nombre_completo','identificacion_personal','telefono','correo','activo'] as $campo) {
                if (array_key_exists($campo, $datos)) $usuarioCambios[$campo] = $datos[$campo];
            }
            $clienteCambios = [];
            foreach (['fecha_nacimiento','entrenador_id','activo'] as $campo) {
                if (array_key_exists($campo, $datos)) $clienteCambios[$campo] = $datos[$campo];
            }
            if ($usuarioCambios) $db->table('usuarios')->where('id', $cliente->usuario_id)->update($usuarioCambios);
            if ($clienteCambios) $db->table('clientes')->where('id', $id)->update($clienteCambios);
            return true;
        });
        if (!$encontrado) return sgRespuesta($response, ['success'=>false,'message'=>'Cliente no encontrado'], 404);
        $fila = sgClienteConsulta($db, $actor)->where('c.id', $id)->first();
        return sgRespuesta($response, ['success'=>true,'data'=>$fila]);
    } catch (DomainException $e) {
        return sgRespuesta($response, ['success'=>false,'message'=>$e->getMessage()], 409);
    } catch (Throwable $e) { return sgClienteFallo($response, $e); }
});

$app->delete('/internal/clientes/{id}', function (ClienteRequest $request, ClienteResponse $response, array $args) use ($container): ClienteResponse {
    if (!sgClaveInterna($request)) return sgRespuesta($response, ['success'=>false], 403);
    $actor = sgClienteAcceso($request, $request->getQueryParams());
    $id = sgClienteId($args['id'] ?? null);
    if (!$actor || $actor['r'] !== 1) return sgRespuesta($response, ['success'=>false], 403);
    if (!$id) return sgRespuesta($response, ['success'=>false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $encontrado = $db->transaction(function () use ($db, $actor, $id) {
            $cliente = $db->table('clientes as c')
                ->join('usuarios as u', 'u.id', '=', 'c.usuario_id')
                ->where('c.id', $id)->where('u.gimnasio_id', $actor['g'])
                ->select('c.usuario_id')->lockForUpdate()->first();
            if (!$cliente) return false;
            $db->table('clientes')->where('id', $id)->update(['activo'=>0]);
            $db->table('usuarios')->where('id', $cliente->usuario_id)->update(['activo'=>0]);
            return true;
        });
        if (!$encontrado) return sgRespuesta($response, ['success'=>false,'message'=>'Cliente no encontrado'], 404);
        return sgRespuesta($response, ['success'=>true,'message'=>'Cliente desactivado']);
    } catch (Throwable $e) { return sgClienteFallo($response, $e); }
});
