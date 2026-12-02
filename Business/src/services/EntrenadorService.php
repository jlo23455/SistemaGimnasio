<?php
declare(strict_types=1);

namespace App\services;

use InvalidArgumentException;

final class EntrenadorService
{
    public function __construct(private DataService $data) {}

    public function listar(array $actor, array $filters): array
    {
        try {
            $page=TrainingInput::positivePagination($filters);
            if (!$page) return TrainingInput::error(400,'Paginacion invalida');
            TrainingInput::fields($filters,['page','limit','nombre','activo'],true);
            $query=TrainingInput::actor($actor)+$page;
            if (isset($filters['nombre'])) $query['nombre']=TrainingInput::text($filters['nombre'],'nombre',150,true) ?? '';
            if (isset($filters['activo']) && TrainingInput::isAdmin($actor)) {
                $query['activo']=TrainingInput::number($filters['activo'],'activo',0,1);
            }
            return $this->data->solicitar('GET','internal/entrenadores',['query'=>$query]);
        } catch (InvalidArgumentException $e) { return TrainingInput::error(400,$e->getMessage()); }
    }

    public function obtener(array $actor, mixed $id): array
    {
        $id=TrainingInput::id($id);
        if (!$id) return TrainingInput::error(400,'ID invalido');
        return $this->data->solicitar('GET','internal/entrenadores/'.$id,
            ['query'=>TrainingInput::actor($actor)]);
    }

    public function guardar(array $actor, array $body, mixed $id=null): array
    {
        if (!TrainingInput::isAdmin($actor)) return TrainingInput::error(403,'Solo Administrador puede gestionar entrenadores');
        $creating=$id===null;
        if (!$creating && !($id=TrainingInput::id($id))) return TrainingInput::error(400,'ID invalido');
        try {
            TrainingInput::fields($body,['username','password','nombre_completo',
                'identificacion_personal','telefono','correo','especialidad','activo']);
            $valid=[];
            foreach (['username'=>50,'nombre_completo'=>150] as $field=>$max) {
                if ($creating || array_key_exists($field,$body)) {
                    $valid[$field]=TrainingInput::text($body[$field] ?? null,$field,$max);
                }
            }
            foreach (['identificacion_personal'=>30,'telefono'=>25,'correo'=>254,'especialidad'=>150] as $field=>$max) {
                if (array_key_exists($field,$body)) {
                    $valid[$field]=TrainingInput::text($body[$field],$field,$max,true);
                }
            }
            if (isset($valid['correo']) && !filter_var($valid['correo'],FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Correo invalido');
            }
            if ($creating || array_key_exists('password',$body)) {
                $password=$body['password'] ?? null;
                if (!is_string($password) || strlen($password)<8 || strlen($password)>72) {
                    throw new InvalidArgumentException('Password requiere entre 8 y 72 bytes');
                }
                $valid['password_hash']=password_hash($password,PASSWORD_BCRYPT);
            }
            if ($creating || array_key_exists('activo',$body)) {
                $valid['activo']=TrainingInput::number($body['activo'] ?? 1,'activo',0,1);
            }
            return $this->data->solicitar($creating?'POST':'PUT',
                'internal/entrenadores'.($creating?'':'/'.$id),
                ['json'=>TrainingInput::actor($actor)+$valid]);
        } catch (InvalidArgumentException $e) { return TrainingInput::error(400,$e->getMessage()); }
    }

    public function eliminar(array $actor, mixed $id): array
    {
        if (!TrainingInput::isAdmin($actor)) return TrainingInput::error(403,'Solo Administrador puede desactivar entrenadores');
        $id=TrainingInput::id($id);
        if (!$id) return TrainingInput::error(400,'ID invalido');
        return $this->data->solicitar('DELETE','internal/entrenadores/'.$id,
            ['query'=>TrainingInput::actor($actor)]);
    }
}
