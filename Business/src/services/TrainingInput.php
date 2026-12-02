<?php
declare(strict_types=1);

namespace App\services;

use InvalidArgumentException;

final class TrainingInput
{
    public static function error(int $status, string $message): array
    {
        return ['status'=>$status, 'body'=>['success'=>false, 'message'=>$message]];
    }

    public static function id(mixed $value, int $min=1, int $max=4294967295): ?int
    {
        if (!is_int($value) && !is_string($value)) return null;
        if (!preg_match('/^\d+$/D', (string)$value)) return null;
        $result=filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min,'max_range'=>$max]]);
        return $result === false ? null : $result;
    }

    public static function actor(array $user): array
    {
        return ['gimnasio_id'=>(int)$user['gimnasio_id'],
            'actor_id'=>(int)$user['id'], 'rol_id'=>(int)$user['rol_id']];
    }

    public static function isAdmin(array $actor): bool { return (int)$actor['rol_id'] === 1; }
    public static function canTrain(array $actor): bool { return in_array((int)$actor['rol_id'], [1,2],true); }

    public static function fields(array $input, array $allowed, bool $allowEmpty=false): void
    {
        if (!$allowEmpty && $input===[]) throw new InvalidArgumentException('No hay datos para actualizar');
        foreach (array_keys($input) as $field) {
            if (!in_array($field,$allowed,true)) throw new InvalidArgumentException('Campo no permitido: '.$field);
        }
    }

    public static function text(mixed $value, string $field, int $max, bool $nullable=false): ?string
    {
        if ($nullable && ($value===null || $value==='')) return null;
        if (!is_string($value)) throw new InvalidArgumentException('Campo invalido: '.$field);
        $value=trim($value);
        if ((!$nullable && $value==='') || strlen($value)>$max) {
            throw new InvalidArgumentException('Campo invalido: '.$field);
        }
        return $value === '' ? null : $value;
    }

    public static function number(mixed $value, string $field, int $min, int $max, bool $nullable=false): ?int
    {
        if ($nullable && ($value===null || $value==='')) return null;
        $n=self::id($value,$min,$max);
        if ($n === null) throw new InvalidArgumentException('Numero invalido: '.$field);
        return $n;
    }

    public static function money(mixed $value, string $field, bool $nullable=true): ?string
    {
        if ($nullable && ($value===null || $value==='')) return null;
        if (!is_int($value) && !is_string($value) && !is_float($value)) {
            throw new InvalidArgumentException('Numero invalido: '.$field);
        }
        $value=(string)$value;
        if (!preg_match('/^\d{1,5}(?:\.\d{1,2})?$/D',$value)) {
            throw new InvalidArgumentException('Valor invalido: '.$field);
        }
        return $value;
    }

    public static function positivePagination(array $filters): ?array
    {
        $page=self::id($filters['page'] ?? 1,1,100000);
        $limit=self::id($filters['limit'] ?? 10,1,100);
        return ($page && $limit) ? ['page'=>$page,'limit'=>$limit] : null;
    }
}
