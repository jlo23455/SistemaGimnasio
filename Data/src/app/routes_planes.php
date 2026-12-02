<?php
declare(strict_types=1);

// Esta API solo recibe solicitudes internas autenticadas de Business.
use Psr\Http\Message\ResponseInterface as PlanResponse;
use Psr\Http\Message\ServerRequestInterface as PlanRequest;
use Illuminate\Database\QueryException;

function sgPlanAutorizado(PlanRequest $request): bool
{
    return sgClaveInterna($request);
}

function sgPlanGimnasio(mixed $valor): int
{
    if ((!is_string($valor) && !is_int($valor)) || !ctype_digit((string)$valor)) {
        return 0;
    }
    $id = (int)$valor;
    return ($id > 0 && $id <= 4294967295) ? $id : 0;
}

function sgPlanFallo(PlanResponse $response, Throwable $error): PlanResponse
{
    if ($error instanceof QueryException && (int)($error->errorInfo[1] ?? 0) === 1062) {
        return sgRespuesta($response, ['success' => false, 'message' => 'Ya existe un plan con ese nombre'], 409);
    }
    error_log($error->getMessage());
    return sgRespuesta($response, ['success' => false, 'message' => 'Error interno de Datos'], 500);
}

$app->get('/internal/planes', function (PlanRequest $request, PlanResponse $response) use ($container): PlanResponse {
    if (!sgPlanAutorizado($request)) return sgRespuesta($response, ['success' => false], 403);
    $q = $request->getQueryParams();
    $gimnasio = sgPlanGimnasio($q['gimnasio_id'] ?? null);
    $pagina = (int)($q['page'] ?? 1);
    $limite = (int)($q['limit'] ?? 10);
    if (!$gimnasio || $pagina < 1 || $limite < 1 || $limite > 100 || $pagina > 100000) {
        return sgRespuesta($response, ['success' => false, 'message' => 'Parametros invalidos'], 400);
    }
    try {
        $db = $container->get('eloquent')->getConnection();
        $consulta = $db->table('planes')->where('gimnasio_id', $gimnasio);
        if (isset($q['nombre']) && is_string($q['nombre']) && trim($q['nombre']) !== '') {
            $consulta->where('nombre', 'like', '%' . trim($q['nombre']) . '%');
        }
        if (isset($q['activo']) && in_array((string)$q['activo'], ['0', '1'], true)) {
            $consulta->where('activo', (int)$q['activo']);
        }
        $total = (clone $consulta)->count();
        $filas = $consulta->orderBy('id')->offset(($pagina - 1) * $limite)->limit($limite)->get();
        return sgRespuesta($response, [
            'success' => true,
            'data' => $filas,
            'pagination' => ['page' => $pagina, 'limit' => $limite, 'total' => $total]
        ]);
    } catch (Throwable $e) { return sgPlanFallo($response, $e); }
});

$app->get('/internal/planes/{id}', function (PlanRequest $request, PlanResponse $response, array $args) use ($container): PlanResponse {
    if (!sgPlanAutorizado($request)) return sgRespuesta($response, ['success' => false], 403);
    $q = $request->getQueryParams();
    $gimnasio = sgPlanGimnasio($q['gimnasio_id'] ?? null);
    $id = sgPlanGimnasio($args['id'] ?? null);
    if (!$gimnasio || !$id) return sgRespuesta($response, ['success' => false], 400);
    try {
        $consulta = $container->get('eloquent')->getConnection()->table('planes')
            ->where('gimnasio_id', $gimnasio)->where('id', $id);
        if (isset($q['activo']) && in_array((string)$q['activo'], ['0', '1'], true)) {
            $consulta->where('activo', (int)$q['activo']);
        }
        $plan = $consulta->first();
        if (!$plan) return sgRespuesta($response, ['success' => false, 'message' => 'Plan no encontrado'], 404);
        return sgRespuesta($response, ['success' => true, 'data' => $plan]);
    } catch (Throwable $e) { return sgPlanFallo($response, $e); }
});

$app->post('/internal/planes', function (PlanRequest $request, PlanResponse $response) use ($container): PlanResponse {
    if (!sgPlanAutorizado($request)) return sgRespuesta($response, ['success' => false], 403);
    $datos = $request->getParsedBody();
    if (!is_array($datos)) return sgRespuesta($response, ['success' => false], 400);
    $gimnasio = sgPlanGimnasio($datos['gimnasio_id'] ?? null);
    if (!$gimnasio) return sgRespuesta($response, ['success' => false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $id = $db->table('planes')->insertGetId([
            'gimnasio_id' => $gimnasio,
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'],
            'precio' => $datos['precio'],
            'duracion_meses' => $datos['duracion_meses'],
            'activo' => $datos['activo'] ?? 1
        ]);
        $plan = $db->table('planes')->where('gimnasio_id', $gimnasio)->where('id', $id)->first();
        return sgRespuesta($response, ['success' => true, 'data' => $plan], 201);
    } catch (Throwable $e) { return sgPlanFallo($response, $e); }
});

$app->put('/internal/planes/{id}', function (PlanRequest $request, PlanResponse $response, array $args) use ($container): PlanResponse {
    if (!sgPlanAutorizado($request)) return sgRespuesta($response, ['success' => false], 403);
    $datos = $request->getParsedBody();
    if (!is_array($datos)) return sgRespuesta($response, ['success' => false], 400);
    $gimnasio = sgPlanGimnasio($datos['gimnasio_id'] ?? null);
    $id = sgPlanGimnasio($args['id'] ?? null);
    if (!$gimnasio || !$id) return sgRespuesta($response, ['success' => false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $consulta = $db->table('planes')->where('gimnasio_id', $gimnasio)->where('id', $id);
        if (!$consulta->exists()) return sgRespuesta($response, ['success' => false, 'message' => 'Plan no encontrado'], 404);
        $actualizar = [
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'],
            'precio' => $datos['precio'],
            'duracion_meses' => $datos['duracion_meses']
        ];
        if (array_key_exists('activo', $datos)) $actualizar['activo'] = $datos['activo'];
        $consulta->update($actualizar);
        return sgRespuesta($response, ['success' => true, 'data' => $db->table('planes')
            ->where('gimnasio_id', $gimnasio)->where('id', $id)->first()]);
    } catch (Throwable $e) { return sgPlanFallo($response, $e); }
});

$app->delete('/internal/planes/{id}', function (PlanRequest $request, PlanResponse $response, array $args) use ($container): PlanResponse {
    if (!sgPlanAutorizado($request)) return sgRespuesta($response, ['success' => false], 403);
    $q = $request->getQueryParams();
    $gimnasio = sgPlanGimnasio($q['gimnasio_id'] ?? null);
    $id = sgPlanGimnasio($args['id'] ?? null);
    if (!$gimnasio || !$id) return sgRespuesta($response, ['success' => false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $consulta = $db->table('planes')->where('gimnasio_id', $gimnasio)->where('id', $id);
        if (!$consulta->exists()) return sgRespuesta($response, ['success' => false, 'message' => 'Plan no encontrado'], 404);
        // Baja logica para conservar membresias historicas.
        $consulta->update(['activo' => 0]);
        return sgRespuesta($response, ['success' => true, 'message' => 'Plan desactivado']);
    } catch (Throwable $e) { return sgPlanFallo($response, $e); }
});
