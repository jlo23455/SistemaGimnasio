<?php
declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as TrainingResponse;
use Psr\Http\Message\ServerRequestInterface as TrainingRequest;
use Illuminate\Database\QueryException as TrainingQueryException;

final class SgTrainingNotFound extends RuntimeException {}
final class SgTrainingConflict extends DomainException {}

function sgTrId(mixed $value, int $min = 1, int $max = 4294967295): ?int
{
    if (!is_int($value) && !is_string($value)) return null;
    if (!preg_match('/^\d+$/D', (string) $value)) return null;
    $number = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $min, 'max_range' => $max]
    ]);
    return $number === false ? null : $number;
}

function sgTrActor(TrainingRequest $request, array $input): ?array
{
    if (!sgClaveInterna($request)) return null;
    $gym = sgTrId($input['gimnasio_id'] ?? null);
    $user = sgTrId($input['actor_id'] ?? null);
    $role = sgTrId($input['rol_id'] ?? null, 1, 3);
    return $gym && $user && $role ? ['g'=>$gym, 'a'=>$user, 'r'=>$role] : null;
}

function sgTrPage(array $params): ?array
{
    $page = sgTrId($params['page'] ?? 1, 1, 100000);
    $limit = sgTrId($params['limit'] ?? 10, 1, 100);
    return $page && $limit ? [$page, $limit] : null;
}

function sgTrFail(TrainingResponse $response, Throwable $e): TrainingResponse
{
    if ($e instanceof SgTrainingNotFound) {
        return sgRespuesta($response, ['success'=>false,'message'=>'Recurso no encontrado o no autorizado'], 404);
    }
    if ($e instanceof SgTrainingConflict) {
        return sgRespuesta($response, ['success'=>false,'message'=>$e->getMessage()], 409);
    }
    if ($e instanceof TrainingQueryException) {
        $mysql = (int) ($e->errorInfo[1] ?? 0);
        if (in_array($mysql, [1062, 1451, 1452, 3819], true)) {
            return sgRespuesta($response, ['success'=>false,'message'=>'Conflicto de unicidad o integridad'], 409);
        }
    }
    error_log($e->getMessage());
    return sgRespuesta($response, ['success'=>false,'message'=>'Error interno de Datos'], 500);
}

function sgTrTrainer($db, int $gym, int $trainerId, bool $active = true): ?object
{
    $q = $db->table('entrenadores as e')
        ->join('usuarios as u', 'u.id', '=', 'e.usuario_id')
        ->where('e.id', $trainerId)
        ->where('u.gimnasio_id', $gym)
        ->where('u.rol_id', 2)
        ->select('e.id', 'e.usuario_id', 'e.activo', 'u.activo as usuario_activo');
    if ($active) $q->where('e.activo', 1)->where('u.activo', 1);
    return $q->first();
}

function sgTrCurrentTrainerId($db, array $actor): ?int
{
    $row = $db->table('entrenadores as e')
        ->join('usuarios as u', 'u.id', '=', 'e.usuario_id')
        ->where('e.usuario_id', $actor['a'])
        ->where('u.gimnasio_id', $actor['g'])
        ->where('u.rol_id', 2)
        ->where('e.activo', 1)
        ->where('u.activo', 1)
        ->select('e.id')->first();
    return $row ? (int) $row->id : null;
}

function sgTrClient($db, array $actor, int $clientId, bool $mustBeActive = true): ?object
{
    $q = $db->table('clientes as c')
        ->join('usuarios as u', 'u.id', '=', 'c.usuario_id')
        ->where('c.id', $clientId)
        ->where('u.gimnasio_id', $actor['g'])
        ->where('u.rol_id', 3)
        ->select('c.id', 'c.usuario_id', 'c.entrenador_id', 'c.activo', 'u.activo as usuario_activo');
    if ($mustBeActive) $q->where('c.activo', 1)->where('u.activo', 1);
    return $q->first();
}

function sgTrRoutineQuery($db, array $actor)
{
    $q = $db->table('rutinas as r')
        ->join('clientes as c', 'c.id', '=', 'r.cliente_id')
        ->join('usuarios as uc', 'uc.id', '=', 'c.usuario_id')
        ->join('entrenadores as e', 'e.id', '=', 'r.entrenador_id')
        ->join('usuarios as ue', 'ue.id', '=', 'e.usuario_id')
        ->where('uc.gimnasio_id', $actor['g'])
        ->where('ue.gimnasio_id', $actor['g'])
        ->select('r.id','r.cliente_id','r.entrenador_id','r.nombre','r.fecha_creacion',
            'r.activa','r.objetivo','r.observaciones', 'uc.nombre_completo as cliente_nombre',
            'ue.nombre_completo as entrenador_nombre');
    if ($actor['r'] === 2) {
        $q->where('e.usuario_id', $actor['a'])
            ->whereColumn('c.entrenador_id', 'r.entrenador_id')
            ->where('c.activo', 1)->where('uc.activo', 1)->where('e.activo', 1)->where('ue.activo', 1);
    } elseif ($actor['r'] === 3) {
        $q->where('c.usuario_id', $actor['a']);
    }
    return $q;
}

function sgTrRoutineDetails($db, int $routineId, int $gym): array
{
    return $db->table('detalles_rutina as d')
        ->join('ejercicios as x', 'x.id', '=', 'd.ejercicio_id')
        ->where('d.rutina_id', $routineId)
        ->where('x.gimnasio_id', $gym)
        ->select('d.id','d.rutina_id','d.ejercicio_id','x.nombre as ejercicio_nombre',
            'd.numero_sesion','d.orden','d.series','d.repeticiones','d.carga_kg',
            'd.duracion_segundos','d.descanso_segundos','d.observaciones')
        ->orderBy('d.numero_sesion')->orderBy('d.orden')->get()->all();
}
