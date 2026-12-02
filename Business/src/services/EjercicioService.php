<?php
declare(strict_types=1);

namespace App\services;

use InvalidArgumentException;

final class EjercicioService
{
    public function __construct(private DataService $data) {}

    public function listar(array $actor, array $filters): array
    {
        try {
            $page=TrainingInput::positivePagination($filters);
            if (!$page) return TrainingInput::error(400,'Paginacion invalida');
            TrainingInput::fields($filters,['page','limit','nombre','grupo_muscular','activo'],true);
            $query=TrainingInput::actor($actor)+$page;
            foreach (['nombre'=>150,'grupo_muscular'=>100] as $field=>$max) {
                if (isset($filters[$field])) $query[$field]=TrainingInput::text($filters[$field],$field,$max,true) ?? '';
            }
            if (isset($filters['activo']) && TrainingInput::canTrain($actor)) {
                $query['activo']=TrainingInput::number($filters['activo'],'activo',0,1);
            }
            return $this->data->solicitar('GET','internal/ejercicios',['query'=>$query]);
        } catch (InvalidArgumentException $e) { return TrainingInput::error(400,$e->getMessage()); }
    }

    public function obtener(array $actor, mixed $id): array
    {
        $id=TrainingInput::id($id);
        if (!$id) return TrainingInput::error(400,'ID invalido');
        return $this->data->solicitar('GET','internal/ejercicios/'.$id,
            ['query'=>TrainingInput::actor($actor)]);
    }

    public function guardar(array $actor, array $body, mixed $id=null): array
    {
        if (!TrainingInput::canTrain($actor)) return TrainingInput::error(403,'Sin permiso para gestionar ejercicios');
        $creating=$id===null;
        if (!$creating && !($id=TrainingInput::id($id))) return TrainingInput::error(400,'ID invalido');
        try {
            TrainingInput::fields($body,['nombre','descripcion','grupo_muscular','equipo_requerido','activo']);
            $valid=[];
            foreach (['nombre'=>150,'descripcion'=>2000] as $field=>$max) {
                if ($creating || array_key_exists($field,$body)) {
                    $valid[$field]=TrainingInput::text($body[$field] ?? null,$field,$max);
                }
            }
            foreach (['grupo_muscular'=>100,'equipo_requerido'=>150] as $field=>$max) {
                if (array_key_exists($field,$body)) $valid[$field]=TrainingInput::text($body[$field],$field,$max,true);
            }
            if ($creating || array_key_exists('activo',$body)) {
                $valid['activo']=TrainingInput::number($body['activo'] ?? 1,'activo',0,1);
            }
            return $this->data->solicitar($creating?'POST':'PUT',
                'internal/ejercicios'.($creating?'':'/'.$id),
                ['json'=>TrainingInput::actor($actor)+$valid]);
        } catch (InvalidArgumentException $e) { return TrainingInput::error(400,$e->getMessage()); }
    }

    public function eliminar(array $actor, mixed $id): array
    {
        if (!TrainingInput::canTrain($actor)) return TrainingInput::error(403,'Sin permiso para desactivar ejercicios');
        $id=TrainingInput::id($id);
        if (!$id) return TrainingInput::error(400,'ID invalido');
        return $this->data->solicitar('DELETE','internal/ejercicios/'.$id,
            ['query'=>TrainingInput::actor($actor)]);
    }
}
