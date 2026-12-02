<?php
declare(strict_types=1);

use DateTimeImmutable as MembresiaFecha;
use DateTimeZone as MembresiaZona;
use DomainException as MembresiaConflicto;
use Illuminate\Database\QueryException as MembresiaQueryException;
use Psr\Http\Message\ResponseInterface as MembresiaRespuesta;
use Psr\Http\Message\ServerRequestInterface as MembresiaSolicitud;

function sgMemId(mixed $valor, int $min = 1, int $max = 4294967295): int
{
    if ((!is_string($valor) && !is_int($valor)) || !preg_match('/^\d+$/D', (string)$valor)) return 0;
    $numero = filter_var($valor, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min, 'max_range'=>$max]]);
    return $numero === false ? 0 : $numero;
}

function sgMemActor(MembresiaSolicitud $request, array $data): ?array
{
    if (!sgClaveInterna($request)) return null;
    $g = sgMemId($data['gimnasio_id'] ?? null);
    $a = sgMemId($data['actor_id'] ?? null);
    $r = sgMemId($data['rol_id'] ?? null);
    return $g && $a && in_array($r,[1,2,3], true) ? ['g'=>$g,'a'=>$a,'r'=>$r] : null;
}

function sgMemError(MembresiaRespuesta $response, Throwable $e): MembresiaRespuesta
{
    if ($e instanceof MembresiaConflicto) return sgRespuesta($response, [
        'success'=>false,'message'=>$e->getMessage()
    ],409);
    if ($e instanceof MembresiaQueryException) {
        $codigo = (int)($e->errorInfo[1] ?? 0);
        if (in_array($codigo,[1062,1451,1452,3819], true)) return sgRespuesta($response, [
            'success'=>false,'message'=>'Conflicto de integridad'
        ],409);
    }
    error_log($e->getMessage());
    return sgRespuesta($response,['success'=>false,'message'=>'Error interno de Datos'],500);
}

function sgMemFecha(mixed $valor): ?MembresiaFecha
{
    if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor)) return null;
    $obj = MembresiaFecha::createFromFormat('!Y-m-d', $valor, new MembresiaZona('UTC'));
    return $obj && $obj->format('Y-m-d') === $valor ? $obj : null;
}

function sgMemVencimiento(MembresiaFecha $inicio, int $duracion): MembresiaFecha
{
    $base = $inicio->modify('first day of this month')->modify('+' . $duracion . ' months');
    $dia = min((int)$inicio->format('j'), (int)$base->format('t'));
    return $base->setDate((int)$base->format('Y'), (int)$base->format('m'), $dia)->modify('-1 day');
}

function sgMemConsulta($db, array $actor)
{
    $q = $db->table('membresias as m')
        ->join('clientes as c','c.id','=','m.cliente_id')
        ->join('usuarios as u','u.id','=','c.usuario_id')
        ->join('planes as p','p.id','=','m.plan_id')
        ->leftJoin('entrenadores as e','e.id','=','c.entrenador_id')
        ->where('u.gimnasio_id',$actor['g'])
        ->where('p.gimnasio_id',$actor['g'])
        ->select('m.id','m.cliente_id','m.plan_id','m.fecha_inicio','m.fecha_vencimiento',
            'm.estado','m.precio_contratado','m.duracion_contratada_meses','m.fecha_cancelacion',
            'm.motivo_cancelacion','u.gimnasio_id','u.nombre_completo as cliente_nombre',
            'p.nombre as plan_nombre');
    if ($actor['r']===2) $q->where('e.usuario_id',$actor['a'])->where('e.activo',1)->where('u.activo',1);
    if ($actor['r']===3) $q->where('u.id',$actor['a']);
    return $q;
}

function sgPagoConsulta($db, array $actor)
{
    $q = $db->table('pagos as pa')
        ->join('membresias as m','m.id','=','pa.membresia_id')
        ->join('clientes as c','c.id','=','m.cliente_id')
        ->join('usuarios as u','u.id','=','c.usuario_id')
        ->join('planes as p','p.id','=','m.plan_id')
        ->where('u.gimnasio_id',$actor['g'])->where('p.gimnasio_id',$actor['g'])
        ->select('pa.id','pa.membresia_id','pa.monto','pa.fecha_hora','pa.metodo_pago',
            'pa.referencia','m.cliente_id','m.plan_id','u.gimnasio_id',
            'u.nombre_completo as cliente_nombre','p.nombre as plan_nombre');
    if ($actor['r']===3) $q->where('u.id',$actor['a']);
    return $q;
}

function sgMemFiltros($q, array $parametros, bool $pagos): void
{
    foreach (['cliente_id','plan_id'] as $campo) {
        if (isset($parametros[$campo])) $q->where($pagos ? 'm.'.$campo : 'm.'.$campo, sgMemId($parametros[$campo]));
    }
    if ($pagos && isset($parametros['metodo_pago'])) $q->where('pa.metodo_pago', $parametros['metodo_pago']);
    if (!$pagos && isset($parametros['estado'])) $q->where('m.estado', $parametros['estado']);
    if (isset($parametros['desde'])) $q->where($pagos ? 'pa.fecha_hora' : 'm.fecha_inicio', '>=', $parametros['desde'].' 00:00:00');
    if (isset($parametros['hasta'])) $q->where($pagos ? 'pa.fecha_hora' : 'm.fecha_inicio', '<=', $parametros['hasta'].' 23:59:59.999999');
}

$app->get('/internal/membresias', function (MembresiaSolicitud $request, MembresiaRespuesta $response) use ($container): MembresiaRespuesta {
    if (!sgClaveInterna($request)) return sgRespuesta($response,['success'=>false],403);
    $q = $request->getQueryParams();
    $actor = sgMemActor($request,$q);
    $page = sgMemId($q['page'] ?? 1,1,100000);
    $limit = sgMemId($q['limit'] ?? 10,1,100);
    if (!$actor || !$page || !$limit) return sgRespuesta($response,['success'=>false,'message'=>'Parametros invalidos'],400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $consulta = sgMemConsulta($db,$actor);
        sgMemFiltros($consulta,$q,false);
        $total = (clone $consulta)->count();
        $datos = $consulta->orderBy('m.id','desc')->offset(($page-1)*$limit)->limit($limit)->get();
        return sgRespuesta($response,['success'=>true,'data'=>$datos,'pagination'=>['page'=>$page,'limit'=>$limit,'total'=>$total]]);
    } catch (Throwable $e) { return sgMemError($response,$e); }
});

$app->get('/internal/membresias/{id}', function (MembresiaSolicitud $request, MembresiaRespuesta $response, array $args) use ($container): MembresiaRespuesta {
    if (!sgClaveInterna($request)) return sgRespuesta($response,['success'=>false],403);
    $actor = sgMemActor($request,$request->getQueryParams());
    $id = sgMemId($args['id'] ?? null);
    if (!$actor || !$id) return sgRespuesta($response,['success'=>false],400);
    try {
        $db = $container->get('eloquent')->getConnection();
        $fila = sgMemConsulta($db,$actor)->where('m.id',$id)->first();
        return $fila ? sgRespuesta($response,['success'=>true,'data'=>$fila])
            : sgRespuesta($response,['success'=>false,'message'=>'Membresia no encontrada'],404);
    } catch (Throwable $e) { return sgMemError($response,$e); }
});

$app->get('/internal/pagos', function (MembresiaSolicitud $request, MembresiaRespuesta $response) use ($container): MembresiaRespuesta {
    if (!sgClaveInterna($request)) return sgRespuesta($response,['success'=>false],403);
    $q = $request->getQueryParams(); $actor = sgMemActor($request,$q);
    $page = sgMemId($q['page'] ?? 1,1,100000); $limit = sgMemId($q['limit'] ?? 10,1,100);
    if (!$actor || !$page || !$limit || $actor['r']===2) return sgRespuesta($response,['success'=>false],403);
    try {
        $db = $container->get('eloquent')->getConnection();
        $consulta = sgPagoConsulta($db,$actor);
        sgMemFiltros($consulta,$q,true);
        $total = (clone $consulta)->count();
        $datos = $consulta->orderBy('pa.id','desc')->offset(($page-1)*$limit)->limit($limit)->get();
        return sgRespuesta($response,['success'=>true,'data'=>$datos,'pagination'=>['page'=>$page,'limit'=>$limit,'total'=>$total]]);
    } catch (Throwable $e) { return sgMemError($response,$e); }
});

$app->get('/internal/pagos/{id}', function (MembresiaSolicitud $request, MembresiaRespuesta $response, array $args) use ($container): MembresiaRespuesta {
    if (!sgClaveInterna($request)) return sgRespuesta($response,['success'=>false],403);
    $actor = sgMemActor($request,$request->getQueryParams());
    $id = sgMemId($args['id'] ?? null);
    if (!$actor || !$id || $actor['r']===2) return sgRespuesta($response,['success'=>false],403);
    try {
        $db = $container->get('eloquent')->getConnection();
        $fila = sgPagoConsulta($db,$actor)->where('pa.id',$id)->first();
        return $fila ? sgRespuesta($response,['success'=>true,'data'=>$fila])
            : sgRespuesta($response,['success'=>false,'message'=>'Pago no encontrado'],404);
    } catch (Throwable $e) { return sgMemError($response,$e); }
});

$app->post('/internal/membresias', function (MembresiaSolicitud $request, MembresiaRespuesta $response) use ($container): MembresiaRespuesta {
    if (!sgClaveInterna($request)) return sgRespuesta($response,['success'=>false],403);
    $body = $request->getParsedBody();
    if (!is_array($body)) return sgRespuesta($response,['success'=>false],400);
    $actor = sgMemActor($request,$body);
    $clienteId = sgMemId($body['cliente_id'] ?? null);
    $planId = sgMemId($body['plan_id'] ?? null);
    $inicio = sgMemFecha($body['fecha_inicio'] ?? null);
    $fin = sgMemFecha($body['fecha_vencimiento'] ?? null);
    $metodo = $body['metodo_pago'] ?? null;
    $referencia = $body['referencia'] ?? null;
    if (!$actor || $actor['r']!==1) return sgRespuesta($response,['success'=>false],403);
    if (!$clienteId || !$planId || !$inicio || !$fin || $fin <= $inicio ||
        !in_array($metodo,['EFECTIVO','TARJETA','TRANSFERENCIA','SINPE_MOVIL'],true) ||
        ($referencia !== null && (!is_string($referencia) || strlen($referencia)>100))) {
        return sgRespuesta($response,['success'=>false,'message'=>'Datos de membresia invalidos'],400);
    }
    try {
        $db = $container->get('eloquent')->getConnection();
        $id = $db->transaction(function () use ($db,$actor,$clienteId,$planId,$inicio,$fin,$metodo,$referencia) {
            // Bloquear al Cliente serializa contrataciones, cancelaciones y futuras asistencias.
            $cliente = $db->table('clientes as c')->join('usuarios as u','u.id','=','c.usuario_id')
                ->join('gimnasios as g','g.id','=','u.gimnasio_id')
                ->where('c.id',$clienteId)->where('u.gimnasio_id',$actor['g'])
                ->where('c.activo',1)->where('u.activo',1)->where('g.activo',1)
                ->select('c.id','g.zona_horaria')->lockForUpdate()->first();
            if (!$cliente) throw new MembresiaConflicto('Cliente no pertenece al gimnasio o esta inactivo');
            $plan = $db->table('planes')->where('id',$planId)->where('gimnasio_id',$actor['g'])
                ->where('activo',1)->lockForUpdate()->first();
            if (!$plan) throw new MembresiaConflicto('Plan no pertenece al gimnasio o esta inactivo');
            $duracion = (int)$plan->duracion_meses;
            if ($duracion < 1 || $duracion > 65535 || sgMemVencimiento($inicio,$duracion)->format('Y-m-d') !== $fin->format('Y-m-d')) {
                throw new MembresiaConflicto('Vencimiento no coincide con el plan');
            }
            $zona = new MembresiaZona((string)$cliente->zona_horaria);
            $ahora = new MembresiaFecha('now',new MembresiaZona('UTC'));
            $hoy = $ahora->setTimezone($zona)->format('Y-m-d');
            if ($inicio->format('Y-m-d') < $hoy) throw new MembresiaConflicto('No se permiten contrataciones retroactivas');
            // Hasta las canceladas bloquean el tramo anterior a su fecha local de cancelacion.
            $anteriores = $db->table('membresias')->where('cliente_id',$clienteId)->lockForUpdate()->get();
            foreach ($anteriores as $anterior) {
                $desde = (string)$anterior->fecha_inicio;
                $hasta = (string)$anterior->fecha_vencimiento;
                if ($anterior->estado === 'CANCELADA') {
                    if (!$anterior->fecha_cancelacion) throw new MembresiaConflicto('Cancelacion historica sin fecha');
                    $fechaUTC = new MembresiaFecha((string)$anterior->fecha_cancelacion,new MembresiaZona('UTC'));
                    $diaCancelacion = $fechaUTC->setTimezone($zona)->format('Y-m-d');
                    $hasta = min($hasta,$diaCancelacion);
                }
                if ($hasta >= $desde && $inicio->format('Y-m-d') <= $hasta && $fin->format('Y-m-d') >= $desde) {
                    throw new MembresiaConflicto('El Cliente tiene una membresia que se superpone');
                }
            }
            $importe = (string)$plan->precio;
            $id = $db->table('membresias')->insertGetId([
                'cliente_id'=>$clienteId,'plan_id'=>$planId,
                'fecha_inicio'=>$inicio->format('Y-m-d'),'fecha_vencimiento'=>$fin->format('Y-m-d'),
                'estado'=>'ACTIVA','precio_contratado'=>$importe,
                'duracion_contratada_meses'=>$duracion,
                'fecha_cancelacion'=>null,'motivo_cancelacion'=>null
            ]);
            $db->table('pagos')->insert([
                'membresia_id'=>$id,'monto'=>$importe,
                'fecha_hora'=>$ahora->format('Y-m-d H:i:s.u'),
                'metodo_pago'=>$metodo,'referencia'=>$referencia
            ]);
            return $id;
        },3);
        $nueva = sgMemConsulta($db,$actor)->where('m.id',$id)->first();
        $pago = $db->table('pagos')->where('membresia_id',$id)->first();
        return sgRespuesta($response,['success'=>true,'data'=>['membresia'=>$nueva,'pago'=>$pago]],201);
    } catch (Throwable $e) { return sgMemError($response,$e); }
});

$app->post('/internal/membresias/{id}/cancelar', function (MembresiaSolicitud $request, MembresiaRespuesta $response, array $args) use ($container): MembresiaRespuesta {
    if (!sgClaveInterna($request)) return sgRespuesta($response,['success'=>false],403);
    $body = $request->getParsedBody();
    if (!is_array($body)) return sgRespuesta($response,['success'=>false],400);
    $actor = sgMemActor($request,$body);
    $id = sgMemId($args['id'] ?? null);
    $motivo = $body['motivo_cancelacion'] ?? null;
    if (!$actor || $actor['r']!==1) return sgRespuesta($response,['success'=>false],403);
    if (!$id || !is_string($motivo) || trim($motivo)==='' || strlen(trim($motivo)) > 500) {
        return sgRespuesta($response,['success'=>false,'message'=>'ID o motivo invalido'],400);
    }
    try {
        $db = $container->get('eloquent')->getConnection();
        $db->transaction(function () use ($db,$actor,$id,$motivo) {
            // Obtener cliente primero, bloquearlo antes de verificar/cancelar la membresia.
            $referencia = $db->table('membresias as m')->join('clientes as c','c.id','=','m.cliente_id')
                ->join('usuarios as u','u.id','=','c.usuario_id')
                ->where('m.id',$id)->where('u.gimnasio_id',$actor['g'])->select('c.id as cliente_id')->first();
            if (!$referencia) throw new MembresiaConflicto('Membresia no encontrada en gimnasio');
            $db->table('clientes')->where('id',$referencia->cliente_id)->lockForUpdate()->first();
            $m = $db->table('membresias')->where('id',$id)->where('cliente_id',$referencia->cliente_id)
                ->lockForUpdate()->first();
            if (!$m || $m->estado !== 'ACTIVA') throw new MembresiaConflicto('Membresia no cancelable');
            $zonaTxt = $db->table('usuarios as u')->join('clientes as c','c.usuario_id','=','u.id')
                ->join('gimnasios as g','g.id','=','u.gimnasio_id')
                ->where('c.id',$referencia->cliente_id)->value('g.zona_horaria');
            $ahora = new MembresiaFecha('now',new MembresiaZona('UTC'));
            $hoy = $ahora->setTimezone(new MembresiaZona((string)$zonaTxt))->format('Y-m-d');
            if ($hoy > $m->fecha_vencimiento) throw new MembresiaConflicto('Membresia ya vencida');
            $db->table('membresias')->where('id',$id)->update([
                'estado'=>'CANCELADA','fecha_cancelacion'=>$ahora->format('Y-m-d H:i:s.u'),
                'motivo_cancelacion'=>trim($motivo)
            ]);
        },3);
        $fila = sgMemConsulta($db,$actor)->where('m.id',$id)->first();
        return sgRespuesta($response,['success'=>true,'message'=>'Membresia cancelada; el pago permanece registrado','data'=>$fila]);
    } catch (Throwable $e) { return sgMemError($response,$e); }
});
