<?php
declare(strict_types=1);

namespace App\services;

use InvalidArgumentException;

final class RutinaService
{
    public function __construct(private DataService $data) {}

    public function listar(array $actor, array $filters): array
    {
        try {
            $page=TrainingInput::positivePagination($filters);
            if (!$page) return TrainingInput::error(400,'Paginacion invalida');
            TrainingInput::fields($filters,['page','limit','cliente_id','entrenador_id','activa'],true);
            $query=TrainingInput::actor($actor)+$page;
            foreach (['cliente_id','entrenador_id'] as $field) {
                if (isset($filters[$field])) $query[$field]=TrainingInput::number($filters[$field],$field,1,4294967295);
            }
            if (isset($filters['activa'])) $query['activa']=TrainingInput::number($filters['activa'],'activa',0,1);
            return $this->data->solicitar('GET','internal/rutinas',['query'=>$query]);
        } catch (InvalidArgumentException $e) { return TrainingInput::error(400,$e->getMessage()); }
    }

    public function obtener(array $actor, mixed $id, bool $detailsOnly=false): array
    {
        $id=TrainingInput::id($id);
        if (!$id) return TrainingInput::error(400,'ID invalido');
        return $this->data->solicitar('GET','internal/rutinas/'.$id.($detailsOnly?'/detalles':''),
            ['query'=>TrainingInput::actor($actor)]);
    }

    public function guardar(array $actor, array $body, mixed $id=null): array
    {
        if (!TrainingInput::canTrain($actor)) return TrainingInput::error(403,'Sin permiso para gestionar rutinas');
        $creating=$id===null;
        if (!$creating && !($id=TrainingInput::id($id))) return TrainingInput::error(400,'ID invalido');
        try {
            TrainingInput::fields($body,$creating
                ? ['cliente_id','nombre','objetivo','observaciones','activa']
                : ['nombre','objetivo','observaciones']);
            $data=[];
            if ($creating) {
                $data['cliente_id']=TrainingInput::number($body['cliente_id'] ?? null,'cliente_id',1,4294967295);
                $data['activa']=TrainingInput::number($body['activa'] ?? 1,'activa',0,1);
            }
            if ($creating || array_key_exists('nombre',$body)) $data['nombre']=TrainingInput::text($body['nombre'] ?? null,'nombre',150);
            foreach (['objetivo'=>500,'observaciones'=>2000] as $field=>$max) {
                if (array_key_exists($field,$body)) $data[$field]=TrainingInput::text($body[$field],$field,$max,true);
            }
            return $this->data->solicitar($creating?'POST':'PUT',
                'internal/rutinas'.($creating?'':'/'.$id),
                ['json'=>TrainingInput::actor($actor)+$data]);
        } catch (InvalidArgumentException $e) { return TrainingInput::error(400,$e->getMessage()); }
    }

    public function activar(array $actor, mixed $id): array
    {
        if (!TrainingInput::canTrain($actor)) return TrainingInput::error(403,'Sin permiso para activar rutinas');
        $id=TrainingInput::id($id);
        if (!$id) return TrainingInput::error(400,'ID invalido');
        return $this->data->solicitar('POST','internal/rutinas/'.$id.'/activar',
            ['json'=>TrainingInput::actor($actor)]);
    }

    public function desactivar(array $actor, mixed $id): array
    {
        if (!TrainingInput::canTrain($actor)) return TrainingInput::error(403,'Sin permiso para desactivar rutinas');
        $id=TrainingInput::id($id);
        if (!$id) return TrainingInput::error(400,'ID invalido');
        return $this->data->solicitar('DELETE','internal/rutinas/'.$id,
            ['query'=>TrainingInput::actor($actor)]);
    }

    private function validarDetalle(array $body, bool $creating): array
    {
        TrainingInput::fields($body,['ejercicio_id','numero_sesion','orden','series',
            'repeticiones','carga_kg','duracion_segundos','descanso_segundos','observaciones']);
        $valid=[];
        foreach (['ejercicio_id'=>4294967295,'numero_sesion'=>65535,'orden'=>65535,
            'series'=>65535,'repeticiones'=>65535,'duracion_segundos'=>4294967295,
            'descanso_segundos'=>4294967295] as $key=>$max) {
            if ($creating && in_array($key,['ejercicio_id','numero_sesion','orden'],true) &&
                !array_key_exists($key,$body)) {
                throw new InvalidArgumentException('Campo obligatorio: '.$key);
            }
            if (array_key_exists($key,$body)) {
                $min=in_array($key,['descanso_segundos','duracion_segundos'],true) ? 0 : 1;
                $nullable=!in_array($key,['ejercicio_id','numero_sesion','orden'],true);
                $valid[$key]=TrainingInput::number($body[$key],$key,$min,$max,$nullable);
            }
        }
        if (array_key_exists('carga_kg',$body)) {
            $valid['carga_kg']=TrainingInput::money($body['carga_kg'],'carga_kg');
        }
        if (array_key_exists('observaciones',$body)) {
            $valid['observaciones']=TrainingInput::text($body['observaciones'],'observaciones',1000,true);
        }
        return $valid;
    }

    public function guardarDetalle(array $actor, mixed $routineId, array $body, mixed $detailId=null): array
    {
        if (!TrainingInput::canTrain($actor)) return TrainingInput::error(403,'Sin permiso para gestionar detalles');
        $routineId=TrainingInput::id($routineId);
        $creating=$detailId===null;
        if (!$routineId || (!$creating && !($detailId=TrainingInput::id($detailId)))) {
            return TrainingInput::error(400,'ID invalido');
        }
        try {
            $data=$this->validarDetalle($body,$creating);
            $route='internal/rutinas/'.$routineId.'/detalles'.($creating?'':'/'.$detailId);
            return $this->data->solicitar($creating?'POST':'PUT',$route,
                ['json'=>TrainingInput::actor($actor)+$data]);
        } catch (InvalidArgumentException $e) { return TrainingInput::error(400,$e->getMessage()); }
    }

    public function eliminarDetalle(array $actor, mixed $routineId, mixed $detailId): array
    {
        if (!TrainingInput::canTrain($actor)) return TrainingInput::error(403,'Sin permiso para eliminar detalles');
        $routineId=TrainingInput::id($routineId); $detailId=TrainingInput::id($detailId);
        if (!$routineId || !$detailId) return TrainingInput::error(400,'ID invalido');
        return $this->data->solicitar('DELETE','internal/rutinas/'.$routineId.'/detalles/'.$detailId,
            ['query'=>TrainingInput::actor($actor)]);
    }
}
