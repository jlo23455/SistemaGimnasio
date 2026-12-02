<?php
declare(strict_types=1);

use DateTimeImmutable as AsisFecha;
use DateTimeZone as AsisZona;
use Illuminate\Database\QueryException as AsisQueryException;
use Psr\Http\Message\ResponseInterface as AsisResponse;
use Psr\Http\Message\ServerRequestInterface as AsisRequest;

final class SgAsisNoEncontrado extends RuntimeException {}
final class SgAsisConflicto extends RuntimeException {}

function sgAsisId(mixed $value, int $min = 1, int $max = 4294967295): ?int
{
    if (!is_int($value) && !is_string($value)) return null;
    if (!preg_match('/^\d+$/D', (string)$value)) return null;
    $n = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    return $n === false ? null : $n;
}

function sgAsisActor(AsisRequest $request, array $input): ?array
{
    if (!sgClaveInterna($request)) return null;
    $g = sgAsisId($input['gimnasio_id'] ?? null);
    $a = sgAsisId($input['actor_id'] ?? null);
    $r = sgAsisId($input['rol_id'] ?? null, 1, 3);
    return ($g && $a && $r) ? ['g' => $g, 'a' => $a, 'r' => $r] : null;
}

function sgAsisFechaValida(mixed $value): bool
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return false;
    $fecha = AsisFecha::createFromFormat('!Y-m-d', $value, new AsisZona('UTC'));
    return $fecha !== false && $fecha->format('Y-m-d') === $value;
}

function sgAsisQuery($db, array $actor)
{
    $q = $db->table('asistencias as a')
        ->join('clientes as c', 'c.id', '=', 'a.cliente_id')
        ->join('usuarios as u', 'u.id', '=', 'c.usuario_id')
        ->where('u.gimnasio_id', $actor['g'])
        ->select('a.id', 'a.cliente_id', 'a.fecha_entrada_local', 'a.hora_entrada_local',
            'u.nombre_completo as cliente_nombre', 'u.gimnasio_id');

    if ($actor['r'] === 2) {
        $q->join('entrenadores as e', 'e.id', '=', 'c.entrenador_id')
            ->where('e.usuario_id', $actor['a'])
            ->where('e.activo', 1)
            ->where('c.activo', 1)
            ->where('u.activo', 1);
    }
    if ($actor['r'] === 3) {
        $q->where('u.id', $actor['a']);
    }
    return $q;
}

function sgAsisError(AsisResponse $response, Throwable $e): AsisResponse
{
    if ($e instanceof SgAsisNoEncontrado) return sgRespuesta($response, [
        'success' => false, 'message' => 'Cliente no encontrado o no autorizado'
    ], 404);
    if ($e instanceof SgAsisConflicto) return sgRespuesta($response, [
        'success' => false, 'message' => $e->getMessage()
    ], 409);
    if ($e instanceof AsisQueryException && (int)($e->errorInfo[1] ?? 0) === 1062) {
        return sgRespuesta($response, ['success' => false, 'message' => 'Ya existe asistencia hoy'], 409);
    }
    error_log($e->getMessage());
    return sgRespuesta($response, ['success' => false, 'message' => 'Error interno de Datos'], 500);
}

$app->get('/internal/asistencias', function (AsisRequest $request, AsisResponse $response) use ($container): AsisResponse {
    if (!sgClaveInterna($request)) return sgRespuesta($response, ['success' => false], 403);
    $param = $request->getQueryParams();
    $actor = sgAsisActor($request, $param);
    $page = sgAsisId($param['page'] ?? 1, 1, 100000);
    $limit = sgAsisId($param['limit'] ?? 10, 1, 100);
    if (!$actor || !$page || !$limit) return sgRespuesta($response, ['success' => false, 'message' => 'Parametros invalidos'], 400);

    $clienteId = null;
    if (array_key_exists('cliente_id', $param)) {
        $clienteId = sgAsisId($param['cliente_id']);
        if (!$clienteId) return sgRespuesta($response, ['success' => false, 'message' => 'Cliente invalido'], 400);
    }
    foreach (['desde', 'hasta'] as $campo) {
        if (array_key_exists($campo, $param) && !sgAsisFechaValida($param[$campo])) {
            return sgRespuesta($response, ['success' => false, 'message' => 'Fecha invalida'], 400);
        }
    }
    if (isset($param['desde'], $param['hasta']) && $param['desde'] > $param['hasta']) {
        return sgRespuesta($response, ['success' => false, 'message' => 'Rango de fechas invalido'], 400);
    }
    try {
        $db = $container->get('eloquent')->getConnection();
        $q = sgAsisQuery($db, $actor);
        if ($clienteId) $q->where('a.cliente_id', $clienteId);
        if (isset($param['desde'])) $q->where('a.fecha_entrada_local', '>=', $param['desde']);
        if (isset($param['hasta'])) $q->where('a.fecha_entrada_local', '<=', $param['hasta']);
        $total = (clone $q)->count();
        $filas = $q->orderBy('a.fecha_entrada_local', 'desc')->orderBy('a.id', 'desc')
            ->offset(($page - 1) * $limit)->limit($limit)->get();
        return sgRespuesta($response, ['success' => true, 'data' => $filas,
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => $total]]);
    } catch (Throwable $e) { return sgAsisError($response, $e); }
});

$app->get('/internal/asistencias/{id}', function (AsisRequest $request, AsisResponse $response, array $args) use ($container): AsisResponse {
    if (!sgClaveInterna($request)) return sgRespuesta($response, ['success' => false], 403);
    $actor = sgAsisActor($request, $request->getQueryParams());
    $id = sgAsisId($args['id'] ?? null);
    if (!$actor || !$id) return sgRespuesta($response, ['success' => false], 400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $fila = sgAsisQuery($db, $actor)->where('a.id', $id)->first();
        return $fila ? sgRespuesta($response, ['success' => true, 'data' => $fila])
            : sgRespuesta($response, ['success' => false, 'message' => 'Asistencia no encontrada'], 404);
    } catch (Throwable $e) { return sgAsisError($response, $e); }
});

$app->post('/internal/asistencias', function (AsisRequest $request, AsisResponse $response) use ($container): AsisResponse {
    if (!sgClaveInterna($request)) return sgRespuesta($response, ['success' => false], 403);
    $body = $request->getParsedBody();
    if (!is_array($body)) return sgRespuesta($response, ['success' => false], 400);
    $actor = sgAsisActor($request, $body);
    $clienteId = sgAsisId($body['cliente_id'] ?? null);
    if (!$actor || !$clienteId || $actor['r'] === 3) {
        return sgRespuesta($response, ['success' => false, 'message' => 'Solicitud no autorizada'], 403);
    }
    try {
        $db = $container->get('eloquent')->getConnection();
        $nuevoId = $db->transaction(function () use ($db, $actor, $clienteId): int {
            // Mismo bloqueo del Cliente que utilizan las operaciones de membresia/cancelacion.
            $cliente = $db->table('clientes as c')
                ->join('usuarios as u', 'u.id', '=', 'c.usuario_id')
                ->join('gimnasios as g', 'g.id', '=', 'u.gimnasio_id')
                ->where('c.id', $clienteId)
                ->where('u.gimnasio_id', $actor['g'])
                ->select('c.id', 'c.activo as cliente_activo', 'c.entrenador_id',
                    'u.activo as usuario_activo', 'g.activo as gimnasio_activo', 'g.zona_horaria')
                ->lockForUpdate()->first();

            if (!$cliente) throw new SgAsisNoEncontrado();
            if ((int)$cliente->cliente_activo !== 1 || (int)$cliente->usuario_activo !== 1 ||
                (int)$cliente->gimnasio_activo !== 1) {
                throw new SgAsisConflicto('Cliente o gimnasio inactivo');
            }
            if ($actor['r'] === 2) {
                $entrenador = $db->table('entrenadores')->where('id', $cliente->entrenador_id)
                    ->where('usuario_id', $actor['a'])->where('activo', 1)->first();
                if (!$entrenador) throw new SgAsisNoEncontrado();
            }

            $utc = new AsisFecha('now', new AsisZona('UTC'));
            $local = $utc->setTimezone(new AsisZona((string)$cliente->zona_horaria));
            $hoy = $local->format('Y-m-d');

            $membresia = $db->table('membresias as m')
                ->join('planes as p', 'p.id', '=', 'm.plan_id')
                ->where('m.cliente_id', $clienteId)
                ->where('p.gimnasio_id', $actor['g'])
                ->where('m.estado', 'ACTIVA')
                ->where('m.fecha_inicio', '<=', $hoy)
                ->where('m.fecha_vencimiento', '>=', $hoy)
                ->select('m.id')->lockForUpdate()->first();
            if (!$membresia) throw new SgAsisConflicto('No existe membresia vigente y activa');

            $previa = $db->table('asistencias')->where('cliente_id', $clienteId)
                ->where('fecha_entrada_local', $hoy)->first();
            if ($previa) throw new SgAsisConflicto('Ya existe asistencia en este dia local');

            return (int)$db->table('asistencias')->insertGetId([
                'cliente_id' => $clienteId,
                'fecha_entrada_local' => $hoy,
                'hora_entrada_local' => $local->format('H:i:s')
            ]);
        }, 3);

        $fila = sgAsisQuery($db, $actor)->where('a.id', $nuevoId)->first();
        return sgRespuesta($response, ['success' => true, 'data' => $fila], 201);
    } catch (Throwable $e) { return sgAsisError($response, $e); }
});
