<?php
declare(strict_types=1);

namespace App\services;

use InvalidArgumentException;

final class ClienteService
{
    public function __construct(private DataService $datos) {}

    private function fallo(int $codigo, string $mensaje): array
    {
        return ['status' => $codigo, 'body' => ['success' => false, 'message' => $mensaje]];
    }

    private function entero(mixed $valor, int $min, int $max): ?int
    {
        if (!is_int($valor) && !is_string($valor)) return null;
        if (!preg_match('/^\d+$/D', (string)$valor)) return null;
        $i = filter_var($valor, FILTER_VALIDATE_INT, ['options' => [
            'min_range' => $min, 'max_range' => $max
        ]]);
        return $i === false ? null : $i;
    }

    private function identidad(array $actor): array
    {
        return [
            'gimnasio_id' => (int)$actor['gimnasio_id'],
            'actor_id' => (int)$actor['id'],
            'rol_id' => (int)$actor['rol_id']
        ];
    }

    private function administrador(array $actor): bool
    {
        return (int)$actor['rol_id'] === 1;
    }

    public function listar(array $actor, array $filtros): array
    {
        $pagina = $this->entero($filtros['page'] ?? 1, 1, 100000);
        $limite = $this->entero($filtros['limit'] ?? 10, 1, 100);
        if ($pagina === null || $limite === null) return $this->fallo(400, 'Paginacion invalida');
        $consulta = $this->identidad($actor) + ['page' => $pagina, 'limit' => $limite];
        if (array_key_exists('nombre', $filtros)) {
            if (!is_string($filtros['nombre']) || strlen($filtros['nombre']) > 150) {
                return $this->fallo(400, 'Filtro de nombre invalido');
            }
            $consulta['nombre'] = trim($filtros['nombre']);
        }
        if ($this->administrador($actor) && array_key_exists('activo', $filtros)) {
            $activo = $this->entero($filtros['activo'], 0, 1);
            if ($activo === null) return $this->fallo(400, 'Filtro activo invalido');
            $consulta['activo'] = $activo;
        }
        return $this->datos->solicitar('GET', 'internal/clientes', ['query' => $consulta]);
    }

    public function obtener(array $actor, mixed $id): array
    {
        $id = $this->entero($id, 1, 4294967295);
        if ($id === null) return $this->fallo(400, 'ID invalido');
        return $this->datos->solicitar('GET', 'internal/clientes/' . $id, [
            'query' => $this->identidad($actor)
        ]);
    }

    private function texto(array $datos, string $campo, int $max, bool $requerido): ?string
    {
        $valor = $datos[$campo] ?? null;
        if ($valor === null && !$requerido) return null;
        if (!is_string($valor)) throw new InvalidArgumentException('Campo invalido: ' . $campo);
        $valor = trim($valor);
        if (($requerido && $valor === '') || strlen($valor) > $max) {
            throw new InvalidArgumentException('Campo invalido: ' . $campo);
        }
        return $valor === '' ? null : $valor;
    }

    private function preparar(array $datos, bool $creando): array
    {
        $permitidos = [
            'username', 'password', 'nombre_completo', 'identificacion_personal',
            'telefono', 'correo', 'fecha_nacimiento', 'entrenador_id', 'activo'
        ];
        foreach (array_keys($datos) as $clave) {
            if (!in_array($clave, $permitidos, true)) {
                throw new InvalidArgumentException('Campo no permitido: ' . $clave);
            }
        }
        if (!$creando && !$datos) throw new InvalidArgumentException('No hay cambios para registrar');
        $resultado = [];
        foreach ([
            'username' => 50, 'nombre_completo' => 150,
            'identificacion_personal' => 30, 'telefono' => 25, 'correo' => 254
        ] as $campo => $max) {
            if ($creando || array_key_exists($campo, $datos)) {
                $requerido = in_array($campo, ['username','nombre_completo','identificacion_personal'], true);
                $resultado[$campo] = $this->texto($datos, $campo, $max, $requerido);
                if ($resultado[$campo] === null && $requerido) {
                    throw new InvalidArgumentException('Campo obligatorio: ' . $campo);
                }
            }
        }
        if (isset($resultado['correo']) && !filter_var($resultado['correo'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Correo invalido');
        }
        if ($creando || array_key_exists('password', $datos)) {
            $clave = $datos['password'] ?? null;
            if (!is_string($clave) || strlen($clave) < 8 || strlen($clave) > 72) {
                throw new InvalidArgumentException('La clave requiere entre 8 y 72 bytes');
            }
            $resultado['password_hash'] = password_hash($clave, PASSWORD_BCRYPT);
        }
        if ($creando || array_key_exists('fecha_nacimiento', $datos)) {
            $fecha = $datos['fecha_nacimiento'] ?? null;
            if ($fecha === '') $fecha = null;
            if ($fecha !== null) {
                if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)) {
                    throw new InvalidArgumentException('Fecha invalida: AAAA-MM-DD');
                }
                $obj = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
                if (!$obj || $obj->format('Y-m-d') !== $fecha) {
                    throw new InvalidArgumentException('Fecha de nacimiento invalida');
                }
            }
            $resultado['fecha_nacimiento'] = $fecha;
        }
        if ($creando || array_key_exists('entrenador_id', $datos)) {
            $entrenador = $datos['entrenador_id'] ?? null;
            if ($entrenador === '') $entrenador = null;
            if ($entrenador !== null) {
                $entrenador = $this->entero($entrenador, 1, 4294967295);
                if ($entrenador === null) throw new InvalidArgumentException('Entrenador invalido');
            }
            $resultado['entrenador_id'] = $entrenador;
        }
        if ($creando || array_key_exists('activo', $datos)) {
            $activo = $this->entero($datos['activo'] ?? 1, 0, 1);
            if ($activo === null) throw new InvalidArgumentException('Activo debe ser 0 o 1');
            $resultado['activo'] = $activo;
        }
        return $resultado;
    }

    public function guardar(array $actor, array $datos, mixed $id = null): array
    {
        if (!$this->administrador($actor)) return $this->fallo(403, 'Solo Administrador puede gestionar clientes');
        if ($id !== null && ($id = $this->entero($id, 1, 4294967295)) === null) {
            return $this->fallo(400, 'ID invalido');
        }
        try {
            $datos = $this->preparar($datos, $id === null);
        } catch (InvalidArgumentException $e) {
            return $this->fallo(400, $e->getMessage());
        }
        $datos += $this->identidad($actor);
        return $id === null
            ? $this->datos->solicitar('POST', 'internal/clientes', ['json' => $datos])
            : $this->datos->solicitar('PUT', 'internal/clientes/' . $id, ['json' => $datos]);
    }

    public function eliminar(array $actor, mixed $id): array
    {
        if (!$this->administrador($actor)) return $this->fallo(403, 'Solo Administrador puede desactivar clientes');
        $id = $this->entero($id, 1, 4294967295);
        if ($id === null) return $this->fallo(400, 'ID invalido');
        return $this->datos->solicitar('DELETE', 'internal/clientes/' . $id, [
            'query' => $this->identidad($actor)
        ]);
    }
}
